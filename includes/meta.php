<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : meta.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Felder eines Beitrags neben dem Inhalt (Untertitel eines Sliders, Text einer Leistung, Position
// eines Teammitglieds ...): Ihre Texte gehoeren zum Woerterbuch des Beitrags wie die Texte des
// Inhalts - sie zaehlen beim Stand mit, stehen auf der Uebersetzungsseite und im Export.
// Beim Lesen eines Felds in einer weiteren Sprache kommt die Uebersetzung; Adressen dieser
// Website fuehren in die Sprachfassung.

// Felder, deren Wert reiner Text ist (Filter djs_ml_plain_meta_keys): Ein "<" darin beginnt keine
// Auszeichnung, und wer das Feld ausgibt, maskiert es. Alle anderen Felder duerfen HTML enthalten.
function djs_ml_is_plain_meta(string $key, string $type): bool {
    return in_array($key, (array) apply_filters("djs_ml_plain_meta_keys", [], $type), true);
}

// Felder, die nur fuer andere Inhaltstypen angemeldet sind (register_post_meta): Wechselt ein Beitrag den
// Typ, bleiben sie gespeichert, gehoeren aber nicht zu seinen Texten.
function djs_ml_foreign_meta_keys(string $type): array {
    static $foreign = [];
    if (!isset($foreign[$type])) {
        $others = [];
        foreach (get_post_types() as $other) {
            $others += $other === $type ? [] : get_registered_meta_keys("post", $other);
        }
        $foreign[$type] = array_diff_key($others, get_registered_meta_keys("post", $type), get_registered_meta_keys("post"));
    }
    return $foreign[$type];
}

// Die Textfelder eines Beitrags: [feld => text]. Ohne Vorgabe eines Typs (Filter djs_ml_meta_keys)
// alle oeffentlichen Felder, deren Wert Sprache ist.
function djs_ml_meta_texts(WP_Post $post): array {
    $keys = apply_filters("djs_ml_meta_keys", null, $post->post_type);
    $foreign = is_array($keys) ? [] : djs_ml_foreign_meta_keys($post->post_type);
    $texts = [];
    foreach ((array) get_post_meta($post->ID) as $key => $values) {
        $key = (string) $key;
        if ($key === "" || $key[0] === "_" || (is_array($keys) && !in_array($key, $keys, true)) || isset($foreign[$key]) || !is_array($values) || count($values) !== 1) {
            continue;
        }
        $value = maybe_unserialize($values[0]);
        if (is_string($value) && (is_array($keys) ? trim($value) !== "" : djs_ml_is_prose($value))) {
            $texts[$key] = trim($value);
        }
    }
    return $texts;
}

// ---------- Angaben in Kurzcodes ----------

// Kurzcodes tragen sichtbaren Text in ihren Angaben ([djs_chart title="Bremsweg"]). Welche Angaben
// Text sind, sagt ihr Name.
function djs_ml_shortcode_attributes(): array {
    return (array) apply_filters("djs_ml_shortcode_attributes", ["title", "subtitle", "heading", "label", "caption", "description", "alt", "placeholder", "button_text", "x-title", "y-title", "labels", "series"]);
}

function djs_ml_shortcode_pattern(): string {
    return '~(?<![\\w-])(' . implode("|", array_map("preg_quote", djs_ml_shortcode_attributes())) . ')(\\s*=\\s*)(["\'])(.*?)\\3~is';
}

// Die Texte aus den Kurzcodes eines Inhalts.
function djs_ml_shortcode_texts(string $content): array {
    $texts = [];
    if (strpos($content, "[") === false || !preg_match_all('~\\[(?!/)[a-zA-Z][\\w-]*\\s[^\\[\\]]*\\]~', $content, $tags)) {
        return $texts;
    }
    foreach ($tags[0] as $tag) {
        if (preg_match_all(djs_ml_shortcode_pattern(), $tag, $matches)) {
            foreach ($matches[4] as $value) {
                $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, "UTF-8"));
                // Ein Wort mit drei Buchstaben muss es sein - Einheiten (mm, km/h) sind kein Text.
                if (djs_ml_is_prose($value) && preg_match('~\p{L}{3}~u', $value)) {
                    $texts[$value] = true;
                }
            }
        }
    }
    return array_keys($texts);
}

// Die Angaben der Kurzcodes uebersetzen - vor dem Ausfuehren der Kurzcodes.
function djs_ml_translate_shortcodes(string $content, array $strings): string {
    if (!$strings || strpos($content, "[") === false) {
        return $content;
    }
    return (string) preg_replace_callback('~\\[(?!/)[a-zA-Z][\\w-]*\\s[^\\[\\]]*\\]~', static function (array $tag) use ($strings): string {
        return (string) preg_replace_callback(djs_ml_shortcode_pattern(), static function (array $m) use ($strings): string {
            $value = trim(html_entity_decode($m[4], ENT_QUOTES | ENT_HTML5, "UTF-8"));
            $text = (string) ($strings[$value] ?? "");
            // Eckige Klammern und das Anfuehrungszeichen der Angabe wuerden den Kurzcode zerbrechen.
            if ($text === "" || strpbrk($text, "[]") !== false) {
                return $m[0];
            }
            return $m[1] . $m[2] . $m[3] . str_replace($m[3], $m[3] === '"' ? "&quot;" : "&#039;", $text) . $m[3];
        }, $tag[0]);
    }, $content);
}

// Alt-Text des Beitragsbilds
function djs_ml_thumbnail_alt(WP_Post $post): string {
    $id = (int) get_post_thumbnail_id($post);
    $alt = $id ? get_post_meta($id, "_wp_attachment_image_alt", true) : "";
    return is_string($alt) ? trim($alt) : "";
}

// Alle uebersetzbaren Texte eines Beitrags: Inhalt, Kurzcodes, Felder und Beitragsbild.
// Form wie DJS_ML_Translator::candidates(); "optional" => true: darf in der Hauptsprache bleiben, ohne dass
// die Uebersetzung als unvollstaendig gilt (Felder aus dem Filter djs_ml_optional_meta_keys, meist Namen).
function djs_ml_post_candidates(WP_Post $post): array {
    $found = DJS_ML_Translator::candidates($post->post_content);
    $extra = array_fill_keys(djs_ml_shortcode_texts($post->post_content), "shortcode");
    $alt = djs_ml_thumbnail_alt($post);
    if (djs_ml_is_prose($alt)) {
        $extra[$alt] ??= "image";
    }
    foreach ($extra as $text => $where) {
        $text = (string) $text;
        $found[$text] ??= ["where" => [], "check" => false, "context" => ""];
        if (!in_array($where, $found[$text]["where"], true)) {
            $found[$text]["where"][] = $where;
        }
    }
    $free = (array) apply_filters("djs_ml_optional_meta_keys", [], $post->post_type);
    foreach (djs_ml_meta_texts($post) as $key => $value) {
        $optional = in_array($key, $free, true);
        $plain = djs_ml_is_plain_meta((string) $key, $post->post_type);
        $where = $plain ? "plain" : "meta";
        $parts = !$plain && strpos($value, "<") !== false ? DJS_ML_Translator::candidates($value) : [$value => ["where" => [], "check" => false, "context" => ""]];
        foreach ($parts as $text => $info) {
            $text = (string) $text;
            $found[$text] ??= ["where" => [], "check" => false, "context" => "", "optional" => $optional];
            if (!$optional) {
                unset($found[$text]["optional"]);
            }
            if (!in_array($where, $found[$text]["where"], true)) {
                $found[$text]["where"][] = $where;
            }
            if ($found[$text]["context"] === "") {
                $found[$text]["context"] = $key;
            }
        }
    }
    return $found;
}

// Kennung fuer den Zwischenspeicher des Stands: aendert sich mit Inhalt und Feldern.
function djs_ml_post_text_key(WP_Post $post): string {
    return md5($post->post_content . "\n" . implode("\n", djs_ml_meta_texts($post)) . "\n" . djs_ml_thumbnail_alt($post));
}

add_filter("get_post_metadata", function ($check, $post_id, $key, $single) {
    static $busy = false;
    if ($check !== null || $busy || !is_string($key) || $key === "" || $key[0] === "_" || djs_ml_is_default() || (is_admin() && !wp_doing_ajax())) {
        return $check;
    }
    $post_id = (int) $post_id;
    if (!djs_ml_is_translated_type((string) get_post_type($post_id))) {
        return $check;
    }
    $busy = true;
    $raw = get_metadata_raw("post", $post_id, $key, (bool) $single);
    $busy = false;
    $values = $single ? [$raw] : (array) $raw;
    if ($raw === null || $raw === "" || !array_filter($values, "is_string")) {
        return $check;
    }
    $lang = djs_ml_current();
    $tr = djs_ml_translation($post_id, $lang);
    $languages = djs_ml_languages();
    $changed = false;
    foreach ($values as $i => $value) {
        if (!is_string($value) || trim($value) === "") {
            continue;
        }
        $new = $value;
        if (preg_match('~^(https?://|/)\S*$~', trim($value))) {
            $new = djs_ml_internal_url(trim($value), $lang);
        } elseif ($tr && $tr["strings"]) {
            $new = strpos($value, "<") !== false && !djs_ml_is_plain_meta($key, (string) get_post_type($post_id))
                ? DJS_ML_Translator::translate($value, $tr["strings"], $languages[djs_ml_default()]["tag"], $languages[$lang]["tag"])
                : (string) ($tr["strings"][trim($value)] ?? $value);
        }
        if ($new !== $value) {
            $values[$i] = $new;
            $changed = true;
        }
    }
    // Als Liste zurueck: Fuer ein einzelnes Feld nimmt WordPress den ersten Eintrag.
    return $changed ? $values : $check;
}, 20, 4);

// ---------- Alt-Text von Bildern ----------

// Bilder aus der Mediathek (Beitragsbild, Galerien): Der Alt-Text kommt aus dem Woerterbuch des
// Beitrags, zu dem das Bild gerade gezeigt wird, sonst aus dem Woerterbuch der Menues und Widgets.
add_filter("wp_get_attachment_image_attributes", function ($attr, $attachment = null) {
    if (!is_array($attr) || empty($attr["alt"]) || !is_string($attr["alt"]) || djs_ml_is_default() || (is_admin() && !wp_doing_ajax())) {
        return $attr;
    }
    $alt = trim($attr["alt"]);
    $post = get_post();
    $tr = $post instanceof WP_Post && djs_ml_is_translated_type($post->post_type) ? djs_ml_translation($post->ID) : null;
    $text = (string) ($tr["strings"][$alt] ?? "");
    $attr["alt"] = $text !== "" ? $text : (string) djs_ml_frame_text($alt);
    return $attr;
}, 20, 2);
