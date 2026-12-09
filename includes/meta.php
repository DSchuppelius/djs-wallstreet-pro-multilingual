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

// Die Textfelder eines Beitrags: [feld => text]. Ohne Vorgabe eines Typs (Filter djs_ml_meta_keys)
// alle oeffentlichen Felder, deren Wert Sprache ist.
function djs_ml_meta_texts(WP_Post $post): array {
    $keys = apply_filters("djs_ml_meta_keys", null, $post->post_type);
    $texts = [];
    foreach ((array) get_post_meta($post->ID) as $key => $values) {
        $key = (string) $key;
        if ($key === "" || $key[0] === "_" || (is_array($keys) && !in_array($key, $keys, true)) || !is_array($values) || count($values) !== 1) {
            continue;
        }
        $value = maybe_unserialize($values[0]);
        if (is_string($value) && (is_array($keys) ? trim($value) !== "" : djs_ml_is_prose($value))) {
            $texts[$key] = trim($value);
        }
    }
    return $texts;
}

// Alle uebersetzbaren Texte eines Beitrags: Inhalt und Felder. Form wie DJS_ML_Translator::candidates().
function djs_ml_post_candidates(WP_Post $post): array {
    $found = DJS_ML_Translator::candidates($post->post_content);
    foreach (djs_ml_meta_texts($post) as $key => $value) {
        $parts = strpos($value, "<") !== false ? DJS_ML_Translator::candidates($value) : [$value => ["where" => [], "check" => false, "context" => ""]];
        foreach ($parts as $text => $info) {
            $text = (string) $text;
            $found[$text] ??= ["where" => [], "check" => false, "context" => ""];
            if (!in_array("meta", $found[$text]["where"], true)) {
                $found[$text]["where"][] = "meta";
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
    return md5($post->post_content . "\n" . implode("\n", djs_ml_meta_texts($post)));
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
            $new = strpos($value, "<") !== false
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
