<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : exchange.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Austausch der Uebersetzungen als JSON: alles Uebersetzbare einer Seite in eine Datei ausgeben,
// eine uebersetzte Datei einlesen. Fuer maschinelle Uebersetzung und fuer Uebersetzer ohne Zugang
// zum Backend. Backend (Toolbox > Uebersetzungen) und Kommandozeile (bin/) nutzen dieselben Funktionen.
//
// Ausgabe:
//   "@meta"   Seite, Sprache, Zeitpunkt
//   "@texts"  Texte aus Einstellungen  { option: { feld: { "source": "", "tr": "" } } }
//   "@areas"  Bereiche                 { kurzadresse: { "source": { "name", "desc" }, "tr": { "name", "desc" } } }
//   je Tool   { kurzadresse: { "id", "source": { title, menu_title, text, keywords }, "tr": { title, slug, ... },
//                              "strings": { quelltext: { "tr": "", "where": [], "check": bool, "context": "", "manual": bool } } } }
// Eingabe (die Ausgabe laesst sich ausgefuellt wieder einlesen, die kurze Form ebenso):
//   "@texts"  { option: { feld: text } }  oder wie ausgegeben
//   "@areas"  { kurzadresse: { "name", "desc" } }  oder wie ausgegeben
//   je Tool   { kurzadresse: { title, slug, menu_title, text, keywords, "strings": { quelltext: uebersetzung }, "code": {} } }
//             oder wie ausgegeben ("tr" traegt die Angaben, "strings" die Eintraege mit "tr")
// Von Hand gepflegte Eintraege und Angaben bleiben; Texte aus Einstellungen und Namen von Bereichen
// werden nur gefuellt, wo noch nichts steht.

// $open_only: nur Tools mit offenen Texten und darin nur die offenen Eintraege.
function djs_ml_export(string $lang, bool $open_only = false, string $slug = ""): array {
    $out = ["@meta" => ["site" => home_url("/"), "from" => djs_ml_default(), "lang" => $lang, "exported" => gmdate("c"), "open_only" => $open_only]];

    foreach (djs_ml_option_texts() as $option => $group) {
        $source = get_option($option, []);
        $have = djs_ml_option_translations($lang, $option);
        foreach (array_keys((array) call_user_func($group["fields"])) as $key) {
            $text = is_array($source) ? trim((string) ($source[$key] ?? "")) : "";
            $tr = (string) ($have[$key] ?? "");
            if ($slug === "" && $text !== "" && !($open_only && $tr !== "")) {
                $out["@texts"][$option][$key] = ["source" => $text, "tr" => $tr];
            }
        }
    }

    $terms = $slug === "" ? get_terms(["taxonomy" => djs_ml_tool_taxonomy(), "hide_empty" => false]) : [];
    foreach (is_array($terms) ? $terms : [] as $term) {
        $tr = djs_ml_term_translation($term->term_id, $lang) ?? ["name" => "", "desc" => ""];
        if (!($open_only && $tr["name"] !== "")) {
            $out["@areas"][$term->slug] = ["source" => ["name" => $term->name, "desc" => $term->description], "tr" => $tr];
        }
    }

    $tools = get_posts(["post_type" => djs_ml_tool_type(), "post_status" => "publish", "posts_per_page" => -1, "name" => $slug, "orderby" => "name", "order" => "ASC"]);
    foreach ($tools as $post) {
        $raw = djs_ml_translation_raw($post->ID, $lang);
        $strings = [];
        foreach (DJS_ML_Translator::candidates($post->post_content) as $source => $info) {
            $source = (string) $source;
            $tr = (string) ($raw["strings"][$source] ?? "");
            if ($open_only && $tr !== "" && DJS_ML_Translator::placeholders_match($source, $tr)) {
                continue;
            }
            $strings[$source] = ["tr" => $tr, "where" => $info["where"], "check" => $info["check"], "context" => $info["context"], "manual" => !empty($raw["manual"][$source])];
        }
        if ($open_only && !$strings && $raw["title"] !== "") {
            continue;
        }
        $out[$post->post_name] = [
            "id" => $post->ID,
            "source" => [
                "title" => $post->post_title,
                "menu_title" => (string) get_post_meta($post->ID, "_djs_tool_menu_title", true),
                "text" => function_exists("djs_tool_summary") ? (string) djs_tool_summary($post, 160) : "",
                "keywords" => (string) get_post_meta($post->ID, "_djs_tool_keywords", true),
            ],
            "tr" => array_intersect_key($raw, array_flip(["title", "slug", "menu_title", "text", "keywords"])) + ["code" => (object) $raw["code"]],
            "strings" => (object) $strings,
        ];
    }
    return $out;
}

// Liest eine Datei ein. Ergebnis: ["tools" => n, "strings" => n, "areas" => n, "texts" => n, "missing" => [kurzadressen], "broken" => n]
function djs_ml_import(string $lang, array $data): array {
    $result = ["tools" => 0, "strings" => 0, "areas" => 0, "texts" => 0, "missing" => [], "broken" => 0];
    $value = static fn($entry): string => trim((string) (is_array($entry) ? ($entry["tr"] ?? "") : $entry));

    if (isset($data["@texts"]) && is_array($data["@texts"])) {
        $texts = djs_ml_option_translations($lang);
        foreach ($data["@texts"] as $option => $fields) {
            foreach ((array) $fields as $key => $entry) {
                if ($value($entry) !== "" && ($texts[$option][$key] ?? "") === "") {
                    $texts[$option][$key] = $value($entry);
                    $result["texts"]++;
                }
            }
        }
        if ($result["texts"]) {
            djs_ml_save_option_translations($lang, $texts);
        }
    }
    foreach ((array) ($data["@areas"] ?? []) as $slug => $entry) {
        $names = is_array($entry) && isset($entry["tr"]) ? (array) $entry["tr"] : (array) $entry;
        $term = get_term_by("slug", (string) $slug, djs_ml_tool_taxonomy());
        if ($term && trim((string) ($names["name"] ?? "")) !== "" && !djs_ml_term_translation($term->term_id, $lang)) {
            djs_ml_save_term_translation($term->term_id, $lang, ["name" => sanitize_text_field((string) $names["name"]), "desc" => sanitize_textarea_field((string) ($names["desc"] ?? ""))]);
            $result["areas"]++;
        }
    }
    foreach ($data as $slug => $entry) {
        if (str_starts_with((string) $slug, "@") || !is_array($entry)) {
            continue;
        }
        $post = get_page_by_path((string) $slug, OBJECT, djs_ml_tool_type());
        if (!$post) {
            $result["missing"][] = (string) $slug;
            continue;
        }
        $fields = isset($entry["tr"]) && is_array($entry["tr"]) ? $entry["tr"] : $entry;
        $tr = ["strings" => [], "code" => array_filter((array) ($fields["code"] ?? []), "is_string")];
        foreach (["title", "slug", "menu_title", "text", "keywords"] as $key) {
            $tr[$key] = sanitize_text_field((string) ($fields[$key] ?? ""));
        }
        foreach ((array) ($entry["strings"] ?? []) as $source => $text) {
            $text = is_array($text) ? (string) ($text["tr"] ?? "") : (string) $text;
            if ($text === "") {
                continue;
            }
            if (!DJS_ML_Translator::placeholders_match((string) $source, $text)) {
                $result["broken"]++;
                continue;
            }
            $tr["strings"][(string) $source] = $text;
        }
        $result["strings"] += count($tr["strings"]);
        // Eintraege, die die Datei nicht nennt, bleiben stehen (Dateien mit nur den offenen Texten).
        $tr["strings"] += (array) djs_ml_translation_raw($post->ID, $lang)["strings"];
        djs_ml_import_translation($post->ID, $lang, $tr);
        $result["tools"]++;
    }
    return $result;
}
