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
// Felder im Woerterbuch, Sprachfelder fuer Uebersicht und Suche, Texte aus den Einstellungen - und die
// Uebersetzung eines Beitrags, der dorthin uebernommen wird.

function djs_ml_solution_type(): string {
    return defined("SOLUTION_POST_TYPE") ? SOLUTION_POST_TYPE : "wallstreet_solution";
}

// ---------- Felder ----------

// Textfelder, die zum Woerterbuch gehoeren. Suchbegriffe stehen wie bei den Tools bei den Angaben: Sie sind
// in jeder Sprache andere und zaehlen nicht zu den Texten, die eine Uebersetzung braucht.
const DJS_ML_SOLUTION_FIELDS = ["message", "service", "fix", "cause", "note"];

function djs_ml_solution_meta_keys(): array {
    return array_map(static fn(string $field): string => "solution_" . $field, DJS_ML_SOLUTION_FIELDS);
}
add_filter("djs_ml_meta_keys", static fn($keys, $type) => $type === djs_ml_solution_type() ? djs_ml_solution_meta_keys() : $keys, 6, 2);
// Reiner Text: "<deb@sury.org>" in einer Meldung ist keine Auszeichnung, das Theme maskiert bei der Ausgabe.
add_filter("djs_ml_plain_meta_keys", static fn($keys, $type) => $type === djs_ml_solution_type() ? djs_ml_solution_meta_keys() : $keys, 5, 2);
// Programm oder Dienst ist meist ein Name ("Dovecot"), der in jeder Sprache gleich ist.
add_filter("djs_ml_optional_meta_keys", static fn($keys, $type) => $type === djs_ml_solution_type() ? ["solution_service"] : $keys, 5, 2);

add_filter("djs_ml_post_fields", static function (array $fields, $post): array {
    if (!$post instanceof WP_Post || $post->post_type !== djs_ml_solution_type()) {
        return $fields;
    }
    if ($fields["text"][1] === "" && function_exists("djs_solutions_public_fields")) {
        $fields["text"][1] = (string) djs_solutions_public_fields($post)["text"];
    }
    return $fields + ["keywords" => [__("Search terms", DJS_ML_PLUGIN), (string) get_post_meta($post->ID, "solution_keywords", true), ""]];
}, 10, 2);

// ---------- Uebersicht ----------

// Uebersicht dieser Seite in der aufgerufenen Sprache
add_filter("djs_solution_archive_url", static fn($url) => djs_ml_is_translated_type(djs_ml_solution_type()) ? djs_ml_list_link($url) : $url, 20);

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
        // Kurztext wie in der Hauptsprache: die kurze Loesung, sonst Zusammenfassung oder Anfang des Inhalts
        if (isset($source["solution_fix"])) {
            $fields["text"] = trim((string) preg_replace('/\s+/u', " ", str_replace("`", "", $fields["fix"])));
        } elseif ($fields["text"] === "" && function_exists("djs_tool_summary")) {
            $copy = clone $post;
            $copy->post_excerpt = "";
            $copy->post_content = djs_ml_translate_content((string) $post->post_content, $tr, (string) $code);
            // djs_tool_summary merkt sich sein Ergebnis je Beitrag und Aenderungszeit
            $copy->post_modified_gmt .= " " . $code;
            $fields["text"] = (string) djs_tool_summary($copy, 200);
        }
        $i18n[$code] = $fields;
    }
    return $i18n;
}, 20, 3);

add_filter("djs_network_index_site_i18n", static function ($i18n, $site, $name) {
    if ($name !== "solutions" || !is_array($i18n)) {
        return $i18n;
    }
    foreach (array_keys($i18n) as $code) {
        $i18n[$code]["title"] = (string) (djs_ml_option_translations((string) $code, djs_ml_tool_options())["solution_archive_title"] ?? "");
    }
    return $i18n;
}, 20, 3);

// Texte aus Fehler und Loesungen > Einstellungen
function djs_ml_solution_setting_texts(): array {
    $texts = [];
    foreach (function_exists("djs_solution_settings_fields") ? djs_solution_settings_fields() : [] as $section) {
        foreach ($section["fields"] as $key => $field) {
            if (in_array($field[0], ["text", "textarea"], true)) {
                $texts[$key] = [$section["title"] . ": " . $field[1], $field[0]];
            }
        }
    }
    return $texts;
}
// Erst zu init: Die Ueberschrift des Kastens wird uebersetzt. Die Option selbst hat schon tools.php angemeldet.
add_action("init", static function (): void {
    djs_ml_register_option_texts(djs_ml_tool_options(), __("Errors & Solutions", DJS_ML_PLUGIN), "djs_ml_solution_setting_texts");
});

// ---------- Alte Adressen ----------

// Die alte Adresse eines uebernommenen Beitrags (oder Tools) ist in der Hauptsprache gemerkt. Traegt die
// Uebersetzung einen eigenen Kurznamen, fuehrt auch er dorthin.
add_filter("djs_tool_redirect_path", static function ($path) {
    if (djs_ml_is_default() || !is_string($path) || $path === "") {
        return $path;
    }
    $slug = (string) substr((string) strrchr("/" . $path, "/"), 1);
    foreach ([djs_ml_solution_type(), djs_ml_tool_type()] as $type) {
        $post = djs_ml_is_translated_type($type) ? djs_ml_post_by_slug($slug, djs_ml_current(), $type) : null;
        if ($post && $post->post_name !== $slug) {
            return substr($path, 0, strlen($path) - strlen($slug)) . $post->post_name;
        }
    }
    return $path;
});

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

add_action("djs_solution_reverted", static function (int $post_id): void {
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        if (metadata_exists("post", $post_id, DJS_ML_META_PREFIX . $code)) {
            djs_ml_refresh_state($post_id, $code);
        }
    }
});

// Beitraege sind uebersetzt, "Fehler und Loesungen" nicht: Ein uebernommener Beitrag verschwaende aus den
// weiteren Sprachen, bis jemand die Einstellung findet.
add_action("admin_notices", static function (): void {
    $page = sanitize_key($_GET["page"] ?? "");
    if (!defined("DJS_SOLUTION_MIGRATION_PAGE") || !in_array($page, [DJS_SOLUTION_MIGRATION_PAGE, defined("DJS_SOLUTION_SETTINGS_PAGE") ? DJS_SOLUTION_SETTINGS_PAGE : ""], true)
        || !current_user_can("manage_options") || !djs_ml_extra_languages() || !djs_ml_is_translated_type("post") || djs_ml_is_translated_type(djs_ml_solution_type())) {
        return;
    }
    $network = djs_ml_settings_source() === "network";
    $url = $network ? network_admin_url("settings.php?page=djs-ml-network") : admin_url("options-general.php?page=" . DJS_ML_SETTINGS_PAGE);
    printf('<div class="notice notice-warning"><p>%s %s</p></div>',
        esc_html__("This site translates posts, but not yet Errors & Solutions: A post taken over now is no longer available in the further languages. Tick the content type in the language settings first; the translations of the posts are kept.", DJS_ML_PLUGIN),
        !$network || current_user_can("manage_network_options") ? sprintf('<a href="%s">%s</a>', esc_url($url), esc_html__("Open the language settings", DJS_ML_PLUGIN)) : "");
});
