<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : solutions.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Eigenheiten von "Fehler und Loesungen" (Inhaltstyp von DJS-Wallstreet-Pro Post-Types ab 1.28.1): seine
// Felder im Woerterbuch, Sprachfelder fuer Uebersicht und Suche und die Uebersetzung eines Beitrags, der
// dorthin uebernommen wird. Was er mit den Ratgebern gemeinsam hat, steht in catalogs.php.

// ---------- Felder ----------

// Textfelder, die zum Woerterbuch gehoeren
const DJS_ML_SOLUTION_FIELDS = ["message", "service", "fix", "cause", "note"];

function djs_ml_solution_meta_keys(): array {
    return array_map(static fn(string $field): string => "solution_" . $field, DJS_ML_SOLUTION_FIELDS);
}
add_filter("djs_ml_meta_keys", static fn($keys, $type) => $type === djs_ml_solution_type() ? djs_ml_solution_meta_keys() : $keys, 6, 2);
// Reiner Text: "<deb@sury.org>" in einer Meldung ist keine Auszeichnung, das Theme maskiert bei der Ausgabe.
add_filter("djs_ml_plain_meta_keys", static fn($keys, $type) => $type === djs_ml_solution_type() ? djs_ml_solution_meta_keys() : $keys, 5, 2);
// Programm oder Dienst ist meist ein Name ("Dovecot"), der in jeder Sprache gleich ist.
add_filter("djs_ml_optional_meta_keys", static fn($keys, $type) => $type === djs_ml_solution_type() ? ["solution_service"] : $keys, 5, 2);

// ---------- Uebersicht ----------

// Weitere Sprachfelder eines Eintrags: Meldung, Dienst, kurze Loesung, Ursache. Ohne Uebersetzung eines
// Felds steht dort der Text der Hauptsprache (djs_solutions_localized).
add_filter("djs_network_index_i18n", static function ($i18n, $post, $name) {
    if ($name !== "solutions" || !is_array($i18n) || !$post instanceof WP_Post) {
        return $i18n;
    }
    $source = djs_ml_meta_texts($post);
    foreach ($i18n as $code => $fields) {
        $tr = djs_ml_translation($post->ID, (string) $code);
        if (!$tr) {
            continue;
        }
        foreach (["message", "service", "fix", "cause"] as $field) {
            $fields[$field] = (string) ($tr["strings"][$source["solution_" . $field] ?? ""] ?? "");
        }
        // Kurztext wie in der Hauptsprache: die kurze Loesung, sonst der aus catalogs.php
        if (isset($source["solution_fix"])) {
            $fields["text"] = trim((string) preg_replace('/\s+/u', " ", str_replace("`", "", $fields["fix"])));
        }
        $i18n[$code] = $fields;
    }
    return $i18n;
}, 20, 3);

// ---------- Beitraege uebernehmen ----------

// Beim Uebernehmen wandern beschriftete Absaetze ("Meldung: ...") in die Felder. Im Woerterbuch stehen sie
// mit ihrer Beschriftung; die Felder brauchen eigene Eintraege, sonst waere der Eintrag nur noch zum Teil
// uebersetzt. Die alten Eintraege bleiben: Wer den Beitrag zurueckstellt, hat seine Uebersetzung wieder.

// Ein Absatz hat seine Beschriftung verloren: sein neuer Eintrag im Woerterbuch [quelltext => uebersetzung].
//   "<1>Loesung:</1> Dienst <2>neu starten</2>." wird "Dienst <1>neu starten</1>."
// Leer, wenn der neue Text so nicht entsteht oder die Uebersetzung keine Beschriftung erkennen laesst.
function djs_ml_relabelled_string(string $before, string $after, array $strings): array {
    $sources = static fn(string $html): array => array_map("strval", array_keys(DJS_ML_Translator::candidates($html)));
    $strip = static function (string $text): string {
        $short = (string) preg_replace('~^<1>[^<:]{1,60}(?::\s*</1>|</1>\s*:)\s*~u', "", $text, 1, $marked);
        if (!$marked) {
            return (string) preg_replace('~^[^<:]{1,60}:\s*~u', "", $text);
        }
        return (string) preg_replace_callback('~<(/?)(\d+)>~', static fn(array $m): string => "<" . $m[1] . ((int) $m[2] - 1) . ">", $short);
    };
    $new = array_diff($sources($after), $sources($before));
    foreach (array_diff($sources($before), $sources($after)) as $old) {
        $source = $strip($old);
        $text = (string) ($strings[$old] ?? "");
        if ($source !== $old && in_array($source, $new, true) && $text !== "" && $strip($text) !== $text) {
            return [$source => $strip($text)];
        }
    }
    return [];
}

// Die Eintraege, die ein uebernommener Beitrag zusaetzlich braucht. $content: der Inhalt vor dem Uebernehmen,
// $fields: die Felder danach [message => text ...], $tags: [tag der hauptsprache, tag der sprache].
function djs_ml_solution_strings(string $content, array $fields, array $strings, array $tags): array {
    if (!class_exists("DJS_Solution_Text") || !method_exists("DJS_Solution_Text", "translated")) {
        return [];
    }
    $found = DJS_Solution_Text::translated($content, static function (string $paragraph) use ($strings, $tags): ?string {
        foreach (array_keys(DJS_ML_Translator::candidates($paragraph)) as $source) {
            if (($strings[$source] ?? "") === "") {
                return null;
            }
        }
        return DJS_ML_Translator::translate($paragraph, $strings, $tags[0], $tags[1]);
    });
    $new = [];
    foreach ($found["fields"] as $field => $text) {
        $source = trim((string) ($fields[$field] ?? ""));
        if ($source !== "" && $text !== "") {
            $new[$source] = $text;
        }
    }
    foreach ($found["relabelled"] as [$before, $after]) {
        $new += djs_ml_relabelled_string($before, $after, $strings);
    }
    return $new;
}

add_action("djs_solution_migrated", static function (int $post_id): void {
    $post = get_post($post_id);
    $content = (string) get_post_meta($post_id, "_djs_solution_old_content", true);
    if (!$post instanceof WP_Post || $content === "") {
        return;
    }
    $fields = [];
    foreach (djs_ml_meta_texts($post) as $key => $text) {
        $fields[substr($key, strlen("solution_"))] = $text;
    }
    $languages = djs_ml_languages();
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        if (!metadata_exists("post", $post_id, DJS_ML_META_PREFIX . $code)) {
            continue;
        }
        $data = djs_ml_translation_raw($post_id, $code);
        // Was schon im Woerterbuch steht, gewinnt: Es kann von Hand gepflegt sein.
        $data["strings"] += djs_ml_solution_strings($content, $fields, $data["strings"], [$languages[djs_ml_default()]["tag"], $languages[$code]["tag"]]);
        // Speichert auch den Stand neu - er gilt je Inhaltstyp und haengt am Inhalt.
        djs_ml_save_translation($post_id, $code, $data);
    }
});
