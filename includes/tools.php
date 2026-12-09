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

// Anbindung der Tools (Inhaltstyp und Katalog von DJS-Wallstreet-Pro Post-Types): Inhalt, Titel und
// Adresse eines Tools in der aufgerufenen Sprache, Sprachfelder fuer den Katalog-Index.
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

// Aus der Adresse der Hauptsprache die einer Sprache machen: uebersetzte Kurzadresse, Sprachkuerzel.
function djs_ml_translated_tool_url(string $url, WP_Post $post, string $lang): string {
    $url = djs_ml_url($url, djs_ml_default());
    $tr = djs_ml_translation($post->ID, $lang);
    // Tools mit externer Adresse fuehren in jeder Sprache dorthin.
    if (!$tr || !djs_ml_url_within($url, djs_ml_base(djs_ml_default()))) {
        return $url;
    }
    if ($tr["slug"] !== "" && $post->post_name !== "") {
        $url = (string) preg_replace('~/' . preg_quote($post->post_name, "~") . '(/?)$~', "/" . $tr["slug"] . '$1', $url);
    }
    return djs_ml_url($url, $lang);
}

// Adresse eines Tools in einer Sprache; ohne Uebersetzung die der Hauptsprache.
function djs_ml_tool_url(WP_Post $post, string $lang): string {
    $url = (string) djs_ml_neutral(static fn() => get_permalink($post));
    return $lang === djs_ml_default() ? $url : djs_ml_translated_tool_url($url, $post, $lang);
}

add_filter("post_type_link", function ($url, $post, $leavename = false) {
    if (djs_ml_is_default() || $leavename || !$post instanceof WP_Post || $post->post_type !== djs_ml_tool_type()) {
        return $url;
    }
    return djs_ml_translated_tool_url((string) $url, $post, djs_ml_current());
}, 20, 3);

// Uebersicht und Bereiche gibt es in jeder Sprache.
function djs_ml_tool_overview_link($url) {
    return djs_ml_is_default() || !is_string($url) ? $url : djs_ml_url($url, djs_ml_current());
}
add_filter("post_type_archive_link", static fn($url, $type) => $type === djs_ml_tool_type() ? djs_ml_tool_overview_link($url) : $url, 20, 2);
add_filter("term_link", static fn($url, $term, $taxonomy) => $taxonomy === djs_ml_tool_taxonomy() ? djs_ml_tool_overview_link($url) : $url, 20, 3);

// Uebersetzte Kurzadresse -> Beitrag
add_filter("request", function (array $vars): array {
    $type = djs_ml_tool_type();
    if (djs_ml_is_default() || is_admin() || empty($vars[$type]) || !is_string($vars[$type])) {
        return $vars;
    }
    $post = djs_ml_post_by_slug($vars[$type], djs_ml_current(), $type);
    if ($post) {
        $vars[$type] = $vars["name"] = $post->post_name;
    }
    return $vars;
}, 5);

add_filter("djs_ml_alternates", function (array $alternates, string $request_url): array {
    $type = djs_ml_tool_type();
    if (is_singular($type)) {
        $post = get_queried_object();
        foreach (array_keys(djs_ml_languages()) as $code) {
            if ($code === djs_ml_default() || djs_ml_translation($post->ID, $code)) {
                $alternates[$code] = djs_ml_tool_url($post, $code);
            }
        }
    } elseif (is_post_type_archive($type) || is_tax(djs_ml_tool_taxonomy())) {
        foreach (array_keys(djs_ml_languages()) as $code) {
            $alternates[$code] = djs_ml_url($request_url, $code);
        }
    }
    return $alternates;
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

// Inhalt: vor Bloecken und Kurzcodes, auf dem gespeicherten Text.
add_filter("the_content", function ($content) {
    if (djs_ml_is_default() || !is_string($content) || get_post_type() !== djs_ml_tool_type()) {
        return $content;
    }
    $tr = djs_ml_translation((int) get_the_ID());
    if (!$tr || (!$tr["strings"] && !$tr["code"])) {
        return $content;
    }
    $languages = djs_ml_languages();
    return DJS_ML_Translator::translate($content, $tr["strings"], $languages[djs_ml_default()]["tag"], $languages[djs_ml_current()]["tag"], $tr["code"]);
}, 5);

function djs_ml_tool_title($title, $post = null) {
    $id = $post instanceof WP_Post ? $post->ID : (int) $post;
    if (djs_ml_is_default() || is_admin() || !$id || get_post_type($id) !== djs_ml_tool_type()) {
        return $title;
    }
    $tr = djs_ml_translation($id);
    return $tr ? $tr["title"] : $title;
}
add_filter("the_title", "djs_ml_tool_title", 20, 2);
add_filter("single_post_title", "djs_ml_tool_title", 20, 2);

// Bereiche: Name und Beschreibung in der aufgerufenen Sprache.
add_filter("get_" . djs_ml_tool_taxonomy(), function ($term) {
    if (djs_ml_is_default() || is_admin() || !$term instanceof WP_Term) {
        return $term;
    }
    $tr = djs_ml_term_translation($term->term_id);
    if ($tr) {
        $term->name = $tr["name"];
        $term->description = $tr["desc"] !== "" ? $tr["desc"] : $term->description;
    }
    return $term;
}, 20);

// Sitemap je Sprache: Tools und ihre Bereiche.
add_filter("djs_ml_translated_post_types", static fn($types) => array_merge((array) $types, [djs_ml_tool_type()]));
add_filter("djs_ml_translated_taxonomies", static fn($taxonomies) => array_merge((array) $taxonomies, [djs_ml_tool_taxonomy()]));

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
add_filter("djs_tool_archive_url", "djs_ml_tool_overview_link", 20);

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
