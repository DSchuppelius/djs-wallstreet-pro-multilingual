<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : tools.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Eigenheiten der Tools (Inhaltstyp und Katalog von DJS-Wallstreet-Pro Post-Types): Sprachfelder fuer
// den Katalog-Index, Texte aus den Einstellungen der Toolbox, Einstieg einer Sprache. Inhalt, Titel
// und Adresse regelt content.php wie fuer jeden uebersetzten Typ.
// Der Katalog selbst (Uebersicht, Menue, Suche) liest die Sprachfelder im Post-Types-Plugin.

function djs_ml_tool_type(): string {
    return defined("TOOL_POST_TYPE") ? TOOL_POST_TYPE : "wallstreet_tool";
}

// Option mit den Einstellungen der Toolbox (das Post-Types-Plugin laedt nach diesem).
function djs_ml_tool_options(): string {
    return defined("DJS_TOOL_OPTIONS") ? DJS_TOOL_OPTIONS : "wallstreet_pro_options";
}

function djs_ml_tool_taxonomy(): string {
    return defined("TOOL_TAXONOMY") ? TOOL_TAXONOMY : "wallstreet_tool_area";
}

// Adresse eines Tools in einer Sprache; ohne Uebersetzung die der Hauptsprache.
function djs_ml_tool_url(WP_Post $post, string $lang): string {
    return djs_ml_post_url($post, $lang);
}

// Verweise auf Tools anderer Seiten des Netzwerks fuehren zu deren Sprachfassung (Post-Types ab 1.23.1).
add_filter("djs_ml_foreign_url", static function ($url, $lang) {
    if (!is_string($url) || $lang !== djs_ml_current() || !function_exists("djs_tools_language_url")) {
        return $url;
    }
    $new = djs_tools_language_url($url);
    return $new === $url ? $url : $new . (string) preg_replace('~^[^?#]*~', "", $url);
}, 10, 2);

// Einstieg einer Sprache, solange nur die Tools uebersetzt sind: die Toolbox - sofern dort
// mindestens ein Tool in dieser Sprache steht.
add_filter("djs_ml_language_home", function ($url, $lang) {
    if ($url !== "" || !is_string($lang) || !function_exists("djs_tools_site_index") || !function_exists("djs_tool_archive_url")) {
        return $url;
    }
    foreach (djs_tools_site_index() as $tool) {
        if (isset($tool["i18n"][$lang])) {
            return djs_ml_url((string) djs_ml_neutral(static fn() => djs_tool_archive_url()), $lang);
        }
    }
    return $url;
}, 10, 2);

// Web-App (Post-Types-Plugin ab 1.25.0): Manifest und Ersatzseite ohne Netz in der Sprache der
// Adresse - Name, Startseite (die Toolbox der Sprache) und Texte. Der Service Worker bleibt an der
// Wurzel und gilt fuer alle Sprachen im Verzeichnis; eine Sprach-Subdomain bekommt ihren eigenen.
add_filter("djs_app_language_base", static fn($base) => djs_ml_is_default() ? $base : djs_ml_base(djs_ml_current()) . "/");

// Angaben eines Tools auf der Uebersetzungsseite: Kurztext aus der Zusammenfassung, dazu Menuetitel und Suchbegriffe.
add_filter("djs_ml_post_fields", function (array $fields, $post): array {
    if (!$post instanceof WP_Post || $post->post_type !== djs_ml_tool_type()) {
        return $fields;
    }
    if (function_exists("djs_tool_summary")) {
        $fields["text"][1] = (string) djs_tool_summary($post, 160);
    }
    return array_slice($fields, 0, 2, true)
        + ["menu_title" => [__("Menu title", DJS_ML_PLUGIN), (string) get_post_meta($post->ID, "_djs_tool_menu_title", true), ""]]
        + array_slice($fields, 2, null, true)
        + ["keywords" => [__("Search terms", DJS_ML_PLUGIN), (string) get_post_meta($post->ID, "_djs_tool_keywords", true), ""]];
}, 10, 2);

// ---------- Texte aus den Einstellungen der Toolbox ----------

// Alle Textfelder der Einstellungen (Titel, Einleitungen, Hinweis, Adressen von Lizenz und
// Nutzungshinweisen) - bis auf die Liste der Bereiche mit strengem Hinweis, die Kurzadressen fuehrt.
function djs_ml_tool_setting_texts(): array {
    $texts = [];
    if (function_exists("djs_tool_settings_fields")) {
        foreach (djs_tool_settings_fields() as $section) {
            foreach ($section["fields"] as $key => $field) {
                if (in_array($field[0], ["text", "textarea"], true) && $key !== "tool_notice_strict_areas") {
                    $texts[$key] = [$section["title"] . ": " . $field[1], $field[0]];
                }
            }
        }
    }
    return $texts;
}
djs_ml_register_option_texts(djs_ml_tool_options(), "Toolbox", "djs_ml_tool_setting_texts");

// Die Typen des Post-Types-Plugins (Slider, Leistungen, Team ...): ihre Textfelder. Alles andere
// dort sind Schalter, Symbole und Adressen.
add_filter("djs_ml_meta_keys", static function ($keys, $type) {
    if (!is_string($type) || strpos($type, "wallstreet_") !== 0) {
        return $keys;
    }
    return [
        "slider_title", "slider_description", "slider_button_text",
        "service_description_text", "service_readmore_text",
        "portfolio_client_project_title", "portfolio_project_button_text", "portfolio_project_summary",
        "testimonial_description_text", "designation_meta_save", "description_meta_save",
    ];
}, 5, 2);

// ---------- Katalog-Index (Post-Types-Plugin) ----------

// Der Index gilt fuer alle Sprachen und wird in der Hauptsprache gebaut - auch wenn der Aufruf,
// der ihn ausloest, eine andere Sprache traegt.
add_action("djs_tools_index_before_build", static function (): void {
    djs_ml_state(["neutral" => djs_ml_state()["neutral"] + 1]);
});
add_action("djs_tools_index_after_build", static function (): void {
    djs_ml_state(["neutral" => max(0, djs_ml_state()["neutral"] - 1)]);
});

// Sprachfelder eines Tools: [sprache => [title, menu_title, text, keywords, url]]
add_filter("djs_tools_index_i18n", function ($i18n, $post) {
    $i18n = (array) $i18n;
    if (!$post instanceof WP_Post) {
        return $i18n;
    }
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        $tr = djs_ml_translation($post->ID, $code);
        if ($tr) {
            $i18n[$code] = [
                "title" => $tr["title"], "menu_title" => $tr["menu_title"], "text" => $tr["text"], "keywords" => $tr["keywords"],
                "url" => djs_ml_tool_url($post, $code),
            ];
        }
    }
    return $i18n;
}, 10, 2);

// Sprachfelder eines Bereichs: [sprache => [name, desc]]
add_filter("djs_tools_area_i18n", function ($i18n, $term) {
    $i18n = (array) $i18n;
    if (!$term instanceof WP_Term) {
        return $i18n;
    }
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        $tr = djs_ml_term_translation($term->term_id, $code);
        if ($tr) {
            $i18n[$code] = $tr;
        }
    }
    return $i18n;
}, 10, 2);

// Sprache, in der der Katalog seine Eintraege zeigt ("" = wie gespeichert).
add_filter("djs_tools_language", static fn($lang) => djs_ml_is_default() ? $lang : djs_ml_current());

// Sprachfelder der Seite: Adressen und Titel von Toolbox und Databox je Sprache. Andere Seiten des Netzwerks
// lesen daraus den Weg zur gemeinsamen Toolbox in der aufgerufenen Sprache.
add_filter("djs_tools_site_i18n", function ($i18n, $record) {
    $i18n = (array) $i18n;
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        $texts = djs_ml_option_translations($code, djs_ml_tool_options());
        // Titel von Toolbox und Databox, soweit uebersetzt - in der Reihenfolge von "titles" im Eintrag der Seite.
        $kinds = array_keys((array) ($record["titles"] ?? []));
        $titles = [];
        foreach (["tool_archive_title", "tool_data_title"] as $n => $field) {
            if (isset($kinds[$n]) && ($texts[$field] ?? "") !== "") {
                $titles[$kinds[$n]] = (string) $texts[$field];
            }
        }
        $i18n[$code] = [
            "archives" => array_map(static fn($url) => djs_ml_url((string) $url, $code), (array) ($record["archives"] ?? [])),
            "titles" => $titles,
        ];
    }
    return $i18n;
}, 10, 2);

// Toolbox und Databox dieser Seite in der aufgerufenen Sprache.
add_filter("djs_tool_archive_url", static fn($url) => djs_ml_is_translated_type(djs_ml_tool_type()) ? djs_ml_list_link($url) : $url, 20);

// Aendert sich eine Uebersetzung, gehoert sie in den Index.
function djs_ml_tools_index_outdated(): void {
    if (function_exists("djs_tools_schedule_rebuild")) {
        djs_tools_schedule_rebuild();
    }
}
add_action("djs_ml_translation_saved", static function (int $post_id): void {
    if (get_post_type($post_id) === djs_ml_tool_type()) {
        djs_ml_tools_index_outdated();
    }
});
add_action("djs_ml_term_translation_saved", "djs_ml_tools_index_outdated");
add_action("djs_ml_option_texts_saved", "djs_ml_tools_index_outdated");

// Andere Sprachen oder eine andere Adressform: Die Adressen im Index stimmen nicht mehr. Er wird
// beim naechsten Aufruf neu gebaut (nicht in diesem - hier gelten noch die alten Einstellungen).
function djs_ml_tools_index_drop(): void {
    if (function_exists("djs_tools_index_key")) {
        delete_site_option(djs_tools_index_key());
        if (defined("DJS_TOOLS_NETWORK_CACHE")) {
            delete_site_transient(DJS_TOOLS_NETWORK_CACHE);
        }
    }
}
add_action("update_option_" . DJS_ML_OPTION, "djs_ml_tools_index_drop");
add_action("add_option_" . DJS_ML_OPTION, "djs_ml_tools_index_drop");

// Einstellungen des Netzwerks geaendert: der Index jeder Seite.
function djs_ml_tools_index_drop_all(): void {
    if (!function_exists("djs_tools_index_key")) {
        return;
    }
    foreach (get_sites(["fields" => "ids", "number" => 0]) as $blog_id) {
        delete_site_option(djs_tools_index_key((int) $blog_id));
    }
    if (defined("DJS_TOOLS_NETWORK_CACHE")) {
        delete_site_transient(DJS_TOOLS_NETWORK_CACHE);
    }
}
add_action("djs_ml_network_settings_saved", "djs_ml_tools_index_drop_all");

// ---------- Optik-Baustein der Baurechner ----------

// djs-bk.js (Post-Types ab 1.23.2) erkennt an deutschen Mustern, welche Zeile Kachel, Haken oder Tacho
// wird und welche Karte zu welchem Reiter gehoert. Die Muster stehen als regulaere Ausdruecke im
// Inhalt und bleiben, wie sie sind - der Baustein bekommt dafuer zu jeder Uebersetzung den Quelltext.
function djs_ml_source_map(array $strings): array {
    $map = [];
    foreach ($strings as $source => $text) {
        $source = trim((string) $source);
        $text = trim((string) $text);
        // Beschriftungen sind kurz; Absaetze und Saetze mit Auszeichnung braucht der Baustein nicht.
        if ($text !== "" && $text !== $source && mb_strlen($text) > 1 && mb_strlen($text) <= 120 && !preg_match('~</?\d+>~', $source)) {
            $map[$text][] = $source;
        }
    }
    return $map;
}

add_action("wp_enqueue_scripts", static function (): void {
    $post = get_queried_object();
    if (djs_ml_is_default() || !is_singular() || !$post instanceof WP_Post || !wp_script_is("djs-bk") || !str_contains($post->post_content, "djsBK")) {
        return;
    }
    $map = djs_ml_source_map((array) (djs_ml_translation($post->ID)["strings"] ?? []));
    if ($map) {
        wp_add_inline_script("djs-bk", "window.djsBKSource=" . wp_json_encode($map, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) . ";", "before");
    }
}, 30);
