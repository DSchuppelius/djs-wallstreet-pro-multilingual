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

// Gespeicherte Angaben, auch unfertige (fuer die Pflege im Backend).
function djs_ml_translation_raw(int $post_id, string $lang): array {
    $data = get_post_meta($post_id, DJS_ML_META_PREFIX . $lang, true);
    return (is_array($data) ? $data : []) + djs_ml_translation_defaults();
}

// Uebersetzung eines Beitrags oder null. Sie gilt, sobald sie einen Titel hat.
function djs_ml_translation(int $post_id, ?string $lang = null): ?array {
    $lang = $lang ?? djs_ml_current();
    if ($lang === djs_ml_default() || !isset(djs_ml_languages()[$lang])) {
        return null;
    }
    $data = djs_ml_translation_raw($post_id, $lang);
    return $data["title"] !== "" ? $data : null;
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

    update_post_meta($post_id, DJS_ML_META_PREFIX . $lang, wp_slash($data));
    update_post_meta($post_id, "_djs_ml_slug_" . $lang, $data["slug"]);
    // Kennzeichen "gilt" einzeln, damit Abfragen danach filtern koennen (Sitemap).
    if ($data["title"] !== "") {
        update_post_meta($post_id, "_djs_ml_on_" . $lang, "1");
    } else {
        delete_post_meta($post_id, "_djs_ml_on_" . $lang);
    }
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
    $data["code"] = (array) ($data["code"] ?? []) + (array) $have["code"];
    djs_ml_save_translation($post_id, $lang, $data);
}

// Beitrag zu einer uebersetzten Kurzadresse.
function djs_ml_post_by_slug(string $slug, string $lang, string $post_type): ?WP_Post {
    $ids = get_posts([
        "post_type" => $post_type, "post_status" => "publish", "posts_per_page" => 1, "fields" => "ids", "no_found_rows" => true,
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
    $data = get_term_meta($term_id, DJS_ML_META_PREFIX . $lang, true);
    return is_array($data) && !empty($data["name"]) ? ["name" => (string) $data["name"], "desc" => (string) ($data["desc"] ?? "")] : null;
}

function djs_ml_save_term_translation(int $term_id, string $lang, array $data): void {
    $data = ["name" => trim((string) ($data["name"] ?? "")), "desc" => trim((string) ($data["desc"] ?? ""))];
    if ($data["name"] === "") {
        delete_term_meta($term_id, DJS_ML_META_PREFIX . $lang);
    } else {
        update_term_meta($term_id, DJS_ML_META_PREFIX . $lang, wp_slash($data));
    }
    do_action("djs_ml_term_translation_saved", $term_id, $lang, $data);
}
