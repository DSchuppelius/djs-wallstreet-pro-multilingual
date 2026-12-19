<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : translations.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Ablage der Uebersetzungen. Ein Beitrag behaelt seinen Inhalt in der Hauptsprache; je weitere
// Sprache traegt er ein Meta-Feld _djs_ml_<sprache>:
//   title, slug, menu_title, text, keywords   Angaben fuer Titel, Adresse, Listen und Suche
//   strings   Woerterbuch [Quelltext => Uebersetzung] fuer den Inhalt
//   manual    von Hand geaenderte Eintraege [Quelltext => true] - maschinelle Laeufe lassen sie stehen
//   code      Sonderersetzungen im Script [Quellcode => Ersatz]
// Die uebersetzte Kurzadresse liegt zusaetzlich einzeln in _djs_ml_slug_<sprache>, das Kennzeichen
// "Uebersetzung gilt" in _djs_ml_on_<sprache> - beides, damit es sich abfragen laesst.

function djs_ml_translation_defaults(): array {
    return ["title" => "", "slug" => "", "menu_title" => "", "text" => "", "keywords" => "", "strings" => [], "manual" => [], "code" => []];
}

// Emojis und andere Zeichen jenseits der Grundebene als &#x1f609; ablegen: Aeltere Tabellen (utf8mb3)
// nehmen sie nicht auf, und WordPress verwirft dann ohne Meldung den ganzen Wert - also alle Texte.
function djs_ml_pack($value) {
    return djs_ml_map_strings($value, static fn(string $text): string => !preg_match('~[\xF0-\xF4]~', $text) ? $text
        : preg_replace_callback('~[\x{10000}-\x{10FFFF}]~u', static fn(array $m): string => sprintf("&#x%x;", mb_ord($m[0], "UTF-8")), $text) ?? $text);
}

function djs_ml_unpack($value) {
    return djs_ml_map_strings($value, static fn(string $text): string => strpos($text, "&#x") === false ? $text
        : preg_replace_callback('~&#x([1-9a-f][0-9a-f]{4}|10[0-9a-f]{4});~', static fn(array $m): string => (string) mb_chr(hexdec($m[1]), "UTF-8"), $text) ?? $text);
}

// Eine Funktion auf alle Zeichenketten eines Werts anwenden, Schluessel eingeschlossen.
function djs_ml_map_strings($value, callable $callback) {
    if (!is_array($value)) {
        return is_string($value) ? $callback($value) : $value;
    }
    $out = [];
    foreach ($value as $key => $item) {
        $out[is_string($key) ? $callback($key) : $key] = djs_ml_map_strings($item, $callback);
    }
    return $out;
}

// Gespeicherte Angaben, auch unfertige (fuer die Pflege im Backend).
function djs_ml_translation_raw(int $post_id, string $lang): array {
    $data = get_post_meta($post_id, DJS_ML_META_PREFIX . $lang, true);
    $data = is_array($data) ? $data : [];
    if (!empty($data["packed"])) {
        $data = djs_ml_unpack($data);
    }
    unset($data["packed"]);
    return $data + djs_ml_translation_defaults();
}

// Stand einer Uebersetzung: [uebersetzte Texte, Texte gesamt, hat sie einen Titel?]
// Das Zerlegen grosser Inhalte kostet Zeit - das Ergebnis liegt am Beitrag, bis sich Inhalt oder
// Woerterbuch aendern.
function djs_ml_coverage(WP_Post $post, string $lang): array {
    $raw = djs_ml_translation_raw($post->ID, $lang);
    // Die Ziffer steigt, wenn sich aendert, was als Text zaehlt - dann gilt kein gespeicherter Stand mehr.
    $key = md5("5\n" . djs_ml_post_text_key($post) . "\n" . implode("\n", array_keys((array) $raw["strings"])));
    $stat = get_post_meta($post->ID, "_djs_ml_stat_" . $lang, true);
    if (!is_array($stat) || ($stat["key"] ?? "") !== $key) {
        $all = djs_ml_post_candidates($post);
        $done = 0;
        $total = 0;
        foreach ($all as $source => $info) {
            $text = (string) ($raw["strings"][$source] ?? "");
            $total += $text !== "" || empty($info["optional"]) ? 1 : 0;
            $done += $text !== "" && DJS_ML_Translator::placeholders_match((string) $source, $text) ? 1 : 0;
        }
        $stat = ["key" => $key, "done" => $done, "total" => $total];
        update_post_meta($post->ID, "_djs_ml_stat_" . $lang, $stat);
    }
    return [(int) $stat["done"], (int) $stat["total"], $raw["title"] !== ""];
}

// Kennzeichen "Uebersetzung gilt" neu bestimmen (_djs_ml_on_<sprache>): Sie braucht einen Titel
// und - bei Typen mit "nur vollstaendig" - jeden Text des Inhalts.
function djs_ml_refresh_state(int $post_id, string $lang): bool {
    $post = get_post($post_id);
    $on = false;
    if ($post) {
        [$done, $total, $titled] = djs_ml_coverage($post, $lang);
        $on = $titled && (!djs_ml_complete_only($post->post_type) || $done >= $total);
    }
    update_post_meta($post_id, "_djs_ml_on_" . $lang, $on ? "1" : "0");
    return $on;
}

// Aendert sich der Inhalt, kann eine vollstaendige Uebersetzung unvollstaendig werden.
add_action("save_post", static function (int $post_id, WP_Post $post): void {
    if (wp_is_post_revision($post_id) || !djs_ml_is_translated_type($post->post_type)) {
        return;
    }
    foreach (array_keys(djs_ml_extra_languages()) as $lang) {
        if (metadata_exists("post", $post_id, DJS_ML_META_PREFIX . $lang)) {
            djs_ml_refresh_state($post_id, $lang);
        }
    }
}, 20, 2);

// Uebersetzung eines Beitrags oder null. Sie gilt, sobald sie einen Titel hat - und vollstaendig
// ist, wo die Einstellungen das verlangen.
function djs_ml_translation(int $post_id, ?string $lang = null): ?array {
    $lang = $lang ?? djs_ml_current();
    if ($lang === djs_ml_default() || !isset(djs_ml_languages()[$lang])) {
        return null;
    }
    $on = get_post_meta($post_id, "_djs_ml_on_" . $lang, true);
    if ($on === "") {
        // Uebersetzungen aus der Zeit vor dem Kennzeichen
        $on = metadata_exists("post", $post_id, DJS_ML_META_PREFIX . $lang) && djs_ml_refresh_state($post_id, $lang) ? "1" : "0";
    }
    return $on === "1" ? djs_ml_translation_raw($post_id, $lang) : null;
}

function djs_ml_save_translation(int $post_id, string $lang, array $data): void {
    $data = array_intersect_key($data, djs_ml_translation_defaults()) + djs_ml_translation_defaults();
    foreach (["title", "menu_title", "text", "keywords"] as $key) {
        $data[$key] = trim((string) $data[$key]);
    }
    $data["slug"] = sanitize_title((string) $data["slug"]);
    $text = static fn($value, $key) => is_string($value) && $value !== "" && (string) $key !== "";
    $data["strings"] = array_filter((array) $data["strings"], $text, ARRAY_FILTER_USE_BOTH);
    $data["code"] = array_filter((array) $data["code"], $text, ARRAY_FILTER_USE_BOTH);
    // "@title" usw. merken von Hand gesetzte Angaben, alles andere gehoert zu einem Eintrag des Woerterbuchs.
    $data["manual"] = array_filter((array) $data["manual"], static fn($on, $key) => $on && (isset($data["strings"][$key]) || str_starts_with((string) $key, "@")), ARRAY_FILTER_USE_BOTH);

    $packed = djs_ml_pack($data);
    update_post_meta($post_id, DJS_ML_META_PREFIX . $lang, wp_slash($packed === $data ? $data : $packed + ["packed" => true]));
    update_post_meta($post_id, "_djs_ml_slug_" . $lang, $data["slug"]);
    // Kennzeichen "gilt" einzeln, damit Abfragen danach filtern koennen (Listen, Sitemap).
    djs_ml_refresh_state($post_id, $lang);
    do_action("djs_ml_translation_saved", $post_id, $lang, $data);
}

// Maschinell erzeugte Uebersetzung einlesen: von Hand gepflegte Eintraege und Angaben gewinnen.
function djs_ml_import_translation(int $post_id, string $lang, array $data): void {
    $have = djs_ml_translation_raw($post_id, $lang);
    $manual = (array) $have["manual"];
    $data["strings"] = array_intersect_key((array) $have["strings"], $manual) + (array) ($data["strings"] ?? []);
    $data["manual"] = $manual;
    foreach (["title", "slug", "menu_title", "text", "keywords"] as $key) {
        if (!empty($manual["@" . $key]) || !isset($data[$key]) || $data[$key] === "") {
            $data[$key] = $have[$key];
        }
    }
    // Sonderersetzungen der Datei ergaenzen die vorhandenen. Ein leerer Ersatz verdeckt den vorhandenen
    // und faellt beim Speichern weg - so nimmt eine Datei eine Ersetzung heraus.
    $data["code"] = (array) ($data["code"] ?? []) + (array) $have["code"];
    djs_ml_save_translation($post_id, $lang, $data);
}

// Beitrag zu einer uebersetzten Kurzadresse.
function djs_ml_post_by_slug(string $slug, string $lang, string $post_type): ?WP_Post {
    $ids = get_posts([
        "post_type" => $post_type, "post_status" => "publish", "posts_per_page" => 1, "fields" => "ids", "no_found_rows" => true, "djs_ml_all" => true,
        "meta_key" => "_djs_ml_slug_" . $lang, "meta_value" => sanitize_title($slug),
    ]);
    return $ids ? get_post($ids[0]) : null;
}

// Uebersetzung eines Begriffs (Bereich): ["name" => "", "desc" => ""] oder null.
function djs_ml_term_translation(int $term_id, ?string $lang = null): ?array {
    $lang = $lang ?? djs_ml_current();
    if ($lang === djs_ml_default()) {
        return null;
    }
    $data = djs_ml_unpack(get_term_meta($term_id, DJS_ML_META_PREFIX . $lang, true));
    return is_array($data) && !empty($data["name"]) ? ["name" => (string) $data["name"], "desc" => (string) ($data["desc"] ?? "")] : null;
}

function djs_ml_save_term_translation(int $term_id, string $lang, array $data): void {
    $data = ["name" => trim((string) ($data["name"] ?? "")), "desc" => trim((string) ($data["desc"] ?? ""))];
    if ($data["name"] === "") {
        delete_term_meta($term_id, DJS_ML_META_PREFIX . $lang);
    } else {
        update_term_meta($term_id, DJS_ML_META_PREFIX . $lang, wp_slash(djs_ml_pack($data)));
    }
    do_action("djs_ml_term_translation_saved", $term_id, $lang, $data);
}

// Aendern sich die Einstellungen (Typen, "nur vollstaendig") - auch die des Netzwerks -, stimmen die
// Kennzeichen nicht mehr. Jede Seite gleicht sie beim naechsten Aufruf im Backend ab.
add_action("admin_init", static function (): void {
    $settings = djs_ml_settings();
    $key = md5((string) wp_json_encode([$settings["types"], $settings["complete"], $settings["languages"], "4"]));
    if (get_option("djs_ml_state_key") === $key) {
        return;
    }
    update_option("djs_ml_state_key", $key, false);
    foreach (array_keys(djs_ml_extra_languages()) as $lang) {
        $ids = get_posts(["post_type" => "any", "post_status" => "any", "posts_per_page" => -1, "fields" => "ids", "no_found_rows" => true, "djs_ml_all" => true,
            "meta_query" => [["key" => DJS_ML_META_PREFIX . $lang, "compare" => "EXISTS"]]]);
        foreach ($ids as $post_id) {
            djs_ml_refresh_state((int) $post_id, $lang);
        }
    }
});
