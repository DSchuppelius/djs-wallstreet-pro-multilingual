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
    if (!$public || djs_ml_mode() !== "directory") {
        return $output;
    }
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        $output .= "Sitemap: " . esc_url_raw(djs_ml_base($code) . "/sitemap.xml") . "\n";
    }
    return $output;
}, 5, 2);

// ---------- Eigene Sitemap je Sprache: sitemap.xml ----------

// Unabhaengig davon, wer die Sitemap der Hauptsprache liefert (WordPress, Jetpack ...): Unter der
// Adresse einer weiteren Sprache listet sitemap.xml alles, was es dort gibt - mit den Fassungen
// der anderen Sprachen (hreflang). Sitemaps anderer Plugins kennen keine Sprachen; ihre Dateien
// gibt es unter einer weiteren Sprache deshalb nicht.

// [["loc" => ..., "lastmod" => ..., "alternates" => [kuerzel => adresse]]]
function djs_ml_sitemap_entries(string $lang): array {
    $default = djs_ml_default();
    $codes = array_keys(djs_ml_languages());
    $entries = [];
    if (djs_ml_home_available($lang)) {
        $alternates = [];
        foreach ($codes as $code) {
            if (djs_ml_home_available($code)) {
                $alternates[$code] = djs_ml_base($code) . "/";
            }
        }
        $entries[] = ["loc" => djs_ml_base($lang) . "/", "lastmod" => "", "alternates" => $alternates];
    }
    foreach (djs_ml_post_types() as $type) {
        $object = get_post_type_object($type);
        if (!$object || !is_post_type_viewable($object)) {
            continue;
        }
        if ($object->has_archive) {
            $archive = (string) djs_ml_neutral(static fn() => get_post_type_archive_link($type));
            if ($archive !== "") {
                $entries[] = ["loc" => djs_ml_url($archive, $lang), "lastmod" => "", "alternates" => array_combine($codes, array_map(static fn($code) => djs_ml_url($archive, $code), $codes))];
            }
        }
        $posts = get_posts([
            "post_type" => $type, "post_status" => "publish", "posts_per_page" => 20000, "has_password" => false, "orderby" => "modified", "order" => "DESC",
            "no_found_rows" => true, "djs_ml_all" => true, "meta_query" => [["key" => "_djs_ml_on_" . $lang, "value" => "1"]],
        ]);
        $front = get_option("show_on_front") === "page" ? (int) get_option("page_on_front") : 0;
        foreach ($posts as $post) {
            if ($post->ID === $front) {
                continue;
            }
            $alternates = [$default => djs_ml_post_url($post, $default)];
            // Verweise auf andere Websites gehoeren in deren Sitemap.
            if (!djs_ml_is_own_url($alternates[$default])) {
                continue;
            }
            foreach ($codes as $code) {
                if ($code !== $default && djs_ml_translation($post->ID, $code)) {
                    $alternates[$code] = djs_ml_post_url($post, $code);
                }
            }
            $entries[] = ["loc" => $alternates[$lang] ?? djs_ml_post_url($post, $lang), "lastmod" => gmdate("c", (int) strtotime($post->post_modified_gmt . " UTC")), "alternates" => $alternates];
        }
    }
    foreach (djs_ml_taxonomies() as $taxonomy) {
        $terms = get_terms(["taxonomy" => $taxonomy, "hide_empty" => true, "meta_query" => [["key" => DJS_ML_META_PREFIX . $lang, "compare" => "EXISTS"]]]);
        foreach (is_array($terms) ? $terms : [] as $term) {
            $link = djs_ml_neutral(static fn() => get_term_link($term));
            if (is_string($link)) {
                $entries[] = ["loc" => djs_ml_url($link, $lang), "lastmod" => "", "alternates" => [$default => $link, $lang => djs_ml_url($link, $lang)]];
            }
        }
    }
    return (array) apply_filters("djs_ml_sitemap_entries", $entries, $lang);
}

function djs_ml_sitemap_xml(string $lang): string {
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
    foreach (djs_ml_sitemap_entries($lang) as $entry) {
        $xml .= "<url><loc>" . esc_xml(esc_url_raw($entry["loc"])) . "</loc>";
        if ($entry["lastmod"] !== "") {
            $xml .= "<lastmod>" . esc_xml($entry["lastmod"]) . "</lastmod>";
        }
        foreach (count($entry["alternates"]) > 1 ? $entry["alternates"] : [] as $code => $url) {
            $xml .= sprintf('<xhtml:link rel="alternate" hreflang="%s" href="%s"/>', esc_attr($code), esc_xml(esc_url_raw($url)));
        }
        $xml .= "</url>\n";
    }
    return $xml . "</urlset>\n";
}

// Vor den Sitemaps anderer Plugins (Jetpack faengt seine Adressen bei wp_loaded ab).
add_action("wp_loaded", static function (): void {
    if (djs_ml_is_default() || is_admin()) {
        return;
    }
    $path = trim((string) strtok(djs_ml_state()["request"], "?"), "/");
    if (!preg_match('~^([a-z]+-)?sitemap(-index)?(-[0-9]+)?\.xml$~', $path) || !get_option("blog_public")) {
        return;
    }
    $core = function_exists("wp_sitemaps_get_server") && wp_sitemaps_get_server()->sitemaps_enabled();
    if ($path === "wp-sitemap.xml" && $core) {
        return;
    }
    if ($path !== "sitemap.xml" && $path !== "wp-sitemap.xml") {
        // Bilder-, Video- und Nachrichten-Sitemaps der Hauptsprache gelten hier nicht.
        status_header(404);
        nocache_headers();
        exit;
    }
    $lang = djs_ml_current();
    $xml = get_transient("djs_ml_sitemap_" . $lang);
    if (!is_string($xml) || $xml === "") {
        $xml = djs_ml_sitemap_xml($lang);
        set_transient("djs_ml_sitemap_" . $lang, $xml, 10 * MINUTE_IN_SECONDS);
    }
    status_header(200);
    header("Content-Type: application/xml; charset=UTF-8");
    header("X-Robots-Tag: noindex, follow");
    echo $xml;
    exit;
}, 5);

add_action("djs_ml_translation_saved", static function (): void {
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        delete_transient("djs_ml_sitemap_" . $code);
    }
});

// ---------- Jetpack ----------

// Die Sitemap von Jetpack entsteht im Hintergrund und kennt keine Sprachen. Sie bekommt die
// Adressen aller weiteren Sprachen dazu - so stehen sie auch in der Sitemap der Hauptsprache.
add_filter("jetpack_page_sitemap_other_urls", static function ($urls) {
    static $extra = null;
    if ($extra === null) {
        $extra = [];
        foreach (array_keys(djs_ml_extra_languages()) as $code) {
            $entries = djs_ml_sitemap_entries($code);
            // Eine Sprache ohne einen einzigen uebersetzten Beitrag bleibt draussen.
            if (!array_filter($entries, static fn($entry) => $entry["lastmod"] !== "")) {
                continue;
            }
            foreach ($entries as $entry) {
                $url = ["loc" => esc_url_raw($entry["loc"])];
                if ($entry["lastmod"] !== "") {
                    $url["lastmod"] = gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($entry["lastmod"]));
                }
                $extra[] = $url;
            }
        }
    }
    return array_merge((array) $urls, $extra);
});

// Die Nachrichten-Sitemap gibt es unter einer weiteren Sprache nicht - ihre robots.txt nennt sie dann auch nicht.
add_filter("jetpack_news_sitemap_include_in_robotstxt", static fn($include) => djs_ml_is_default() ? $include : false, 20);
