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
//   "@strings" Menues, Widgets, Formulare, Autoren { text: { "where": "", "tr": "" } }
//   "@terms"  Begriffe                 { taxonomie: { kurzadresse: { "source": { "name", "desc" }, "tr": { "name", "desc" } } } }
//   je Beitrag { schluessel (Tool: kurzadresse, sonst "typ/pfad"): { "id", "source": { title, menu_title, text, keywords }, "tr": { title, slug, ... },
//                              "strings": { quelltext: { "tr": "", "where": [], "check": bool, "context": "", "manual": bool } } } }
//             Eintraege mit "check" (das Script vergleicht sie) tragen dazu "hint" ("keep" | "match" | "free")
//             und "related" (Stellen bzw. Texte, siehe DJS_ML_Translator::check_hints)
//             "code_unused" (nur wenn es welche gibt): Quellcode von Sonderersetzungen, der in keinem Script
//             mehr steht - anpassen oder herausnehmen
// Eingabe (die Ausgabe laesst sich ausgefuellt wieder einlesen, die kurze Form ebenso):
//   "@texts"  { option: { feld: text } }  oder wie ausgegeben
//   "@terms"  { taxonomie: { kurzadresse: { "name", "desc" } } }  oder wie ausgegeben ("@areas": Bereiche der Toolbox)
//   je Beitrag { schluessel: { title, slug, menu_title, text, keywords, "strings": { quelltext: uebersetzung }, "code": {} } }
//             oder wie ausgegeben ("tr" traegt die Angaben, "strings" die Eintraege mit "tr")
//             "code" ergaenzt die vorhandenen Sonderersetzungen; ein leerer Ersatz ("quellcode": "") nimmt eine heraus.
// Von Hand gepflegte Eintraege und Angaben bleiben; Texte aus Einstellungen und Namen von Bereichen
// werden nur gefuellt, wo noch nichts steht.
// Rechte (access.php): Ohne unfiltered_html bleiben Sonderersetzungen der Datei und Texte von Feldern, die
// der Nutzer nicht aendern darf, aussen vor ("denied" im Ergebnis); Uebersetzungen an Stellen, die der
// Uebersetzer nicht maskiert, laufen durch den HTML-Filter. Die Kommandozeile darf alles.

// $open_only: nur Tools mit offenen Texten und darin nur die offenen Eintraege.
function djs_ml_export(string $lang, bool $open_only = false, string $slug = ""): array {
    djs_ml_learn_customizer_fields();
    $out = ["@meta" => ["site" => home_url("/"), "from" => djs_ml_default(), "lang" => $lang, "exported" => gmdate("c"), "open_only" => $open_only]];

    foreach (djs_ml_option_texts() as $group) {
        $option = $group["option"];
        $have = djs_ml_option_translations($lang, $option);
        foreach (array_keys(djs_ml_option_group_fields($group)) as $key) {
            $text = djs_ml_option_source($option, (string) $key);
            $tr = (string) ($have[$key] ?? "");
            if ($slug === "" && $text !== "" && !($open_only && $tr !== "")) {
                $out["@texts"][$option][$key] = ["source" => $text, "tr" => $tr];
            }
        }
    }

    // Menues, Widgets, Formulare, Autoren
    $strings = djs_ml_frame_strings($lang);
    foreach ($slug === "" ? djs_ml_frame_sources() : [] as $group) {
        foreach ($group["texts"] as $text => $where) {
            $tr = (string) ($strings[$text] ?? "");
            if (!($open_only && $tr !== "")) {
                $out["@strings"][(string) $text] = ["where" => $where, "tr" => $tr];
            }
        }
    }

    foreach ($slug === "" ? djs_ml_taxonomies() : [] as $taxonomy) {
        $terms = get_terms(["taxonomy" => $taxonomy, "hide_empty" => false]);
        foreach (is_array($terms) ? $terms : [] as $term) {
            $tr = djs_ml_term_translation($term->term_id, $lang) ?? ["name" => "", "desc" => ""];
            if (!($open_only && $tr["name"] !== "")) {
                $out["@terms"][$taxonomy][$term->slug] = ["source" => ["name" => $term->name, "desc" => $term->description], "tr" => $tr];
            }
        }
    }

    $posts = get_posts(["post_type" => djs_ml_post_types() ?: ["djs-ml-none"], "post_status" => "publish", "posts_per_page" => -1, "orderby" => ["post_type" => "ASC", "name" => "ASC"], "djs_ml_all" => true]);
    foreach ($posts as $post) {
        $key = djs_ml_exchange_key($post);
        if ($slug !== "" && $slug !== $key && $slug !== $post->post_name) {
            continue;
        }
        $raw = djs_ml_translation_raw($post->ID, $lang);
        $strings = [];
        $candidates = djs_ml_post_candidates($post);
        $hints = DJS_ML_Translator::check_hints((string) $post->post_content, $candidates);
        foreach ($candidates as $source => $info) {
            $source = (string) $source;
            $tr = (string) ($raw["strings"][$source] ?? "");
            if ($open_only && $tr !== "" && DJS_ML_Translator::placeholders_match($source, $tr)) {
                continue;
            }
            $strings[$source] = ["tr" => $tr, "where" => $info["where"], "check" => $info["check"], "context" => $info["context"], "manual" => !empty($raw["manual"][$source])];
            if (isset($hints[$source])) {
                $strings[$source] += $hints[$source];
            }
        }
        $unused = DJS_ML_Translator::unused_code((string) $post->post_content, (array) $raw["code"]);
        if ($open_only && !$strings && !$unused && $raw["title"] !== "") {
            continue;
        }
        $fields = djs_ml_exchange_fields($post);
        $out[$key] = [
            "id" => $post->ID,
            "type" => $post->post_type,
            "source" => array_map(static fn($field) => (string) $field[1], $fields),
            "tr" => array_intersect_key($raw, $fields) + ["code" => (object) $raw["code"]],
            "strings" => (object) $strings,
        ];
        if ($unused) {
            $out[$key]["code_unused"] = $unused;
        }
    }
    return $out;
}

// Schluessel eines Beitrags in der Datei: Tools mit ihrer Kurzadresse (wie seit 0.1.0), alle anderen
// Typen als "typ/pfad" - Seiten mit dem Pfad ueber ihre Eltern.
function djs_ml_exchange_key(WP_Post $post): string {
    return $post->post_type === djs_ml_tool_type() ? $post->post_name : $post->post_type . "/" . ($post->post_type === "page" ? get_page_uri($post) : $post->post_name);
}

function djs_ml_exchange_post(string $key): ?WP_Post {
    [$type, $path] = strpos($key, "/") === false ? [djs_ml_tool_type(), $key] : explode("/", $key, 2);
    $post = djs_ml_is_translated_type($type) ? get_page_by_path($path, OBJECT, $type) : null;
    return $post instanceof WP_Post ? $post : null;
}

// Felder wie auf der Uebersetzungsseite; ausserhalb des Backends fehlt deren Datei.
function djs_ml_exchange_fields(WP_Post $post): array {
    if (function_exists("djs_ml_post_fields")) {
        return djs_ml_post_fields($post);
    }
    return (array) apply_filters("djs_ml_post_fields", ["title" => ["", $post->post_title, ""], "slug" => ["", $post->post_name, ""], "text" => ["", $post->post_excerpt, ""]], $post);
}

// Liest eine Datei ein. Ergebnis: ["tools" => n, "strings" => n, "areas" => n, "texts" => n, "missing" => [kurzadressen], "broken" => n,
// "denied" => n (Eintraege, die der Nutzer nicht aendern darf)]
function djs_ml_import(string $lang, array $data): array {
    djs_ml_learn_customizer_fields();
    $result = ["tools" => 0, "strings" => 0, "areas" => 0, "texts" => 0, "missing" => [], "broken" => 0, "denied" => 0];
    $trusted = djs_ml_user_trusted();
    $value = static fn($entry): string => trim((string) (is_array($entry) ? ($entry["tr"] ?? "") : $entry));

    if (isset($data["@texts"]) && is_array($data["@texts"])) {
        $texts = djs_ml_option_translations($lang);
        foreach ($data["@texts"] as $option => $fields) {
            foreach ((array) $fields as $key => $entry) {
                if ($value($entry) !== "" && ($texts[$option][$key] ?? "") === "") {
                    $field = djs_ml_option_field((string) $option, (string) $key);
                    if ($field !== null && !djs_ml_may_edit_field($field)) {
                        $result["denied"]++;
                        continue;
                    }
                    $texts[$option][$key] = $value($entry);
                    $result["texts"]++;
                }
            }
        }
        if ($result["texts"]) {
            djs_ml_save_option_translations($lang, $texts);
        }
    }
    if (isset($data["@strings"]) && is_array($data["@strings"])) {
        $strings = djs_ml_frame_strings($lang);
        $added = 0;
        foreach ($data["@strings"] as $source => $entry) {
            $source = (string) $source;
            if ($value($entry) === "" || ($strings[$source] ?? "") !== "") {
                continue;
            }
            if (!DJS_ML_Translator::placeholders_match($source, $value($entry))) {
                $result["broken"]++;
                continue;
            }
            $strings[$source] = $value($entry);
            $added++;
        }
        if ($added) {
            djs_ml_save_frame_strings($lang, $strings);
            $result["texts"] += $added;
        }
    }
    // "@areas" ist die Form bis 0.3.0: die Bereiche der Toolbox
    $groups = (array) ($data["@terms"] ?? []) + (isset($data["@areas"]) ? [djs_ml_tool_taxonomy() => (array) $data["@areas"]] : []);
    foreach ($groups as $taxonomy => $entries) {
        foreach (in_array($taxonomy, djs_ml_taxonomies(), true) ? (array) $entries : [] as $slug => $entry) {
            $names = is_array($entry) && isset($entry["tr"]) ? (array) $entry["tr"] : (array) $entry;
            $term = get_term_by("slug", (string) $slug, (string) $taxonomy);
            if ($term && trim((string) ($names["name"] ?? "")) !== "" && !djs_ml_term_translation($term->term_id, $lang)) {
                djs_ml_save_term_translation($term->term_id, $lang, ["name" => sanitize_text_field((string) $names["name"]), "desc" => sanitize_textarea_field((string) ($names["desc"] ?? ""))]);
                $result["areas"]++;
            }
        }
    }
    foreach ($data as $slug => $entry) {
        if (str_starts_with((string) $slug, "@") || !is_array($entry)) {
            continue;
        }
        $post = djs_ml_exchange_post((string) $slug);
        if (!$post) {
            $result["missing"][] = (string) $slug;
            continue;
        }
        $fields = isset($entry["tr"]) && is_array($entry["tr"]) ? $entry["tr"] : $entry;
        $tr = ["strings" => [], "code" => array_filter((array) ($fields["code"] ?? []), "is_string")];
        if (!$trusted && $tr["code"]) {
            $result["denied"] += count($tr["code"]);
            $tr["code"] = [];
        }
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
        if (!$trusted && $tr["strings"]) {
            $tr["strings"] = djs_ml_untrusted_strings($tr["strings"], (array) djs_ml_translation_raw($post->ID, $lang)["strings"], djs_ml_post_candidates($post));
        }
        $result["strings"] += count($tr["strings"]);
        // Eintraege, die die Datei nicht nennt, bleiben stehen (Dateien mit nur den offenen Texten).
        $tr["strings"] += (array) djs_ml_translation_raw($post->ID, $lang)["strings"];
        djs_ml_import_translation($post->ID, $lang, $tr);
        $result["tools"]++;
    }
    return $result;
}
