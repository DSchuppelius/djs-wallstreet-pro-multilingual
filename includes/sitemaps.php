<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : sitemaps.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Sitemap von WordPress (wp-sitemap.xml) je Sprache: Unter der Adresse einer weiteren Sprache
// - /en/wp-sitemap.xml oder en.example.org/wp-sitemap.xml - listet sie nur, was es in dieser
// Sprache gibt: die uebersetzten Inhaltstypen und ihre Taxonomien (Einstellungen).

// Sitemap und (auf einer Subdomain) robots.txt gibt es in jeder Sprache - sonst leitet die
// Sprachsteuerung Ansichten ohne Fassung zur Hauptsprache um.
add_filter("djs_ml_alternates", static function (array $alternates, string $request_url): array {
    if (get_query_var("sitemap") || get_query_var("sitemap-stylesheet") || (is_robots() && djs_ml_mode() !== "directory")) {
        foreach (array_keys(djs_ml_languages()) as $code) {
            $alternates[$code] = djs_ml_url($request_url, $code);
        }
    }
    return $alternates;
}, 10, 2);

add_filter("wp_sitemaps_add_provider", static fn($provider, $name) => djs_ml_is_default() || in_array($name, ["posts", "taxonomies"], true) ? $provider : false, 20, 2);

add_filter("wp_sitemaps_post_types", static fn($types) => djs_ml_is_default() ? $types : array_intersect_key((array) $types, array_flip(djs_ml_post_types())), 20);
add_filter("wp_sitemaps_taxonomies", static fn($taxonomies) => djs_ml_is_default() ? $taxonomies : array_intersect_key((array) $taxonomies, array_flip(djs_ml_taxonomies())), 20);

// Nur Beitraege mit gueltiger Uebersetzung (Kennzeichen _djs_ml_on_<sprache>, siehe translations.php).
add_filter("wp_sitemaps_posts_query_args", static function ($args) {
    if (!djs_ml_is_default()) {
        $args["meta_query"] = array_merge((array) ($args["meta_query"] ?? []), [["key" => "_djs_ml_on_" . djs_ml_current(), "value" => "1"]]);
    }
    return $args;
}, 20);

// Verzeichnis: Die Teil-Sitemaps tragen die Sprache in der Adresse (auf einer Subdomain steht sie
// schon in der Domain).
// Begriffe: nur die mit uebersetztem Namen.
add_filter("wp_sitemaps_taxonomies_query_args", static function ($args) {
    if (djs_ml_is_default() || !is_array($args)) {
        return $args;
    }
    $args["meta_query"] = array_merge((array) ($args["meta_query"] ?? []), [["key" => DJS_ML_META_PREFIX . djs_ml_current(), "compare" => "EXISTS"]]);
    return $args;
}, 20);

// Startseite mit den neuesten Beitraegen
add_filter("wp_sitemaps_posts_show_on_front_entry", static function ($entry) {
    if (!djs_ml_is_default() && is_array($entry) && djs_ml_is_translated_type("post")) {
        $entry["loc"] = djs_ml_base(djs_ml_current()) . "/";
    }
    return $entry;
}, 20);

add_filter("wp_sitemaps_index_entry", static function ($entry) {
    if (!djs_ml_is_default() && is_array($entry) && isset($entry["loc"])) {
        $entry["loc"] = djs_ml_url((string) $entry["loc"], djs_ml_current());
    }
    return $entry;
}, 20);

// Verzeichnis: Es gibt nur eine robots.txt - sie nennt die Sitemaps aller Sprachen. Eine Subdomain
// liefert ihre eigene robots.txt mit ihrer Sitemap.
add_filter("robots_txt", static function ($output, $public) {
    if (!$public || djs_ml_mode() !== "directory" || !function_exists("wp_sitemaps_get_server") || !wp_sitemaps_get_server()->sitemaps_enabled()) {
        return $output;
    }
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        $output .= "Sitemap: " . esc_url_raw(djs_ml_base($code) . "/wp-sitemap.xml") . "\n";
    }
    return $output;
}, 5, 2);
