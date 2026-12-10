<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : descriptions.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Beschreibungen von Beitraegen in fremden Plugins: Open Graph (Plugin "og"), Schema & Structured
// Data for WP und die aehnlichen Beitraege von Jetpack lesen Auszug und Inhalt selbst aus der
// Datenbank - an the_content und get_the_excerpt vorbei, also in der Hauptsprache. In einer weiteren
// Sprache entsteht die Beschreibung hier so, wie das Plugin sie bildet, aus der Sprachfassung des Beitrags.

// Der Beitrag, wenn seine Beschreibung hier entsteht (weitere Sprache, Fassung vorhanden, frei lesbar), sonst null.
function djs_ml_described_post($post): ?WP_Post {
    if (!$post instanceof WP_Post || djs_ml_is_default() || (is_admin() && !wp_doing_ajax()) || !djs_ml_is_translated_type($post->post_type)) {
        return null;
    }
    return !post_password_required($post) && djs_ml_translation($post->ID) ? $post : null;
}

// Beschreibung eines Beitrags in der aufgerufenen Sprache als reiner Text: sein uebersetzter Kurztext,
// sonst der Anfang seines uebersetzten Inhalts - words Woerter, more dahinter, wenn gekuerzt.
function djs_ml_post_description(WP_Post $post, int $words, string $more = ""): string {
    $tr = djs_ml_translation($post->ID);
    $text = $tr && $tr["text"] !== "" ? $tr["text"] : wp_trim_words(wp_strip_all_tags(strip_shortcodes(djs_ml_post_content($post))), $words, $more);
    return trim((string) preg_replace('~\s+~u', " ", wp_strip_all_tags($text)));
}

// ---------- Open Graph (Plugin "og") ----------

// og:description, twitter:description und itemprop="description". Das Plugin legt sie je Sprache
// (locale) zwischen; dieser Filter kommt danach und gilt bei jedem Aufruf.
add_filter("og_array", function ($og) {
    $post = is_array($og) && isset($og["og"]) && is_array($og["og"]) && is_singular() ? djs_ml_described_post($GLOBALS["post"] ?? null) : null;
    if (!$post) {
        return $og;
    }
    $words = (int) apply_filters("og_description_words", 55);
    $text = djs_ml_post_description($post, $words, "...");
    $og["og"]["description"] = $text !== "" ? $text : (string) ($og["og"]["title"] ?? "");
    if (isset($og["twitter"]) && is_array($og["twitter"]) && isset($og["twitter"]["description"])) {
        // Wie das Plugin: so viele Woerter weniger, bis es hoechstens 200 Zeichen sind
        $short = $og["og"]["description"];
        do {
            $short = wp_trim_words($short, $words, "...");
            $words--;
        } while (mb_strlen($short) > 200 && $words >= 0);
        $og["twitter"]["description"] = $short;
    }
    if (isset($og["schema"]) && is_array($og["schema"]) && isset($og["schema"]["description"])) {
        $og["schema"]["description"] = apply_filters("og_schema_description", $og["og"]["description"]);
    }
    return $og;
}, 20);

// ---------- Schema & Structured Data for WP ----------

// description der Beitraege und Seiten (WebPage, BlogPosting ...): Auszug oder Anfang des Inhalts.
add_filter("saswp_the_excerpt", function ($excerpt) {
    $post = djs_ml_described_post($GLOBALS["post"] ?? null);
    return $post ? djs_ml_post_description($post, (int) apply_filters("excerpt_length", 55)) : $excerpt;
}, 20);

// articleBody: der ganze Text, aufbereitet wie vom Plugin.
add_filter("saswp_the_content", function ($content) {
    $post = djs_ml_described_post($GLOBALS["post"] ?? null);
    if (!$post) {
        return $content;
    }
    $text = djs_ml_post_content($post);
    return function_exists("saswp_strip_all_tags") ? saswp_strip_all_tags($text) : trim((string) preg_replace('~\s+~u', " ", wp_strip_all_tags($text)));
}, 20);

// Navigation (SiteNavigationElement): Das Plugin legt die Punkte des Menues einmal fuer alle Sprachen
// ab (Transient saswp_nav_menu<id>, ohne Ablauf) - mit Namen und Adressen der Sprache, in der sie zuerst
// gebraucht wurden. Mit weiteren Sprachen kommen sie bei jedem Aufruf frisch aus dem Menue, in dessen Sprache.
add_filter("saswp_modify_menu_id", function ($menu_id) {
    if (djs_ml_extra_languages() && is_scalar($menu_id) && (string) $menu_id !== "" && !has_filter("pre_transient_saswp_nav_menu" . $menu_id, "djs_ml_schema_menu_items")) {
        add_filter("pre_transient_saswp_nav_menu" . $menu_id, "djs_ml_schema_menu_items", 10, 2);
    }
    return $menu_id;
}, PHP_INT_MAX);

// Die Punkte eines Menues in der Form, in der das Plugin sie ablegt (saswp_site_navigation_output).
function djs_ml_schema_menu_items($value, $transient) {
    $items = [];
    foreach ((array) wp_get_nav_menu_items(substr((string) $transient, strlen("saswp_nav_menu"))) as $item) {
        if (!is_object($item)) {
            continue;
        }
        $data = ["id" => $item->ID, "type" => $item->type, "url" => $item->url, "title" => $item->title];
        if (!empty($item->attr_title)) {
            $data["attr_title"] = $item->attr_title;
        }
        $items[] = (object) $data;
    }
    // Ohne Punkte (kein Menue) baut das Plugin selbst - und findet nichts.
    return $items ?: $value;
}

// ---------- Aehnliche Beitraege (Jetpack) ----------

// Der Auszug unter jedem Titel (Block, Shortcode und Nachladen ueber ?relatedposts): Auszug oder
// Anfang des Inhalts, 50 Woerter. Beitraege ohne Fassung in der Sprache bleiben, wie sie sind - wie ihr Titel.
add_filter("jetpack_relatedposts_returned_results", function ($results) {
    if (!is_array($results) || djs_ml_is_default()) {
        return $results;
    }
    foreach ($results as $i => $item) {
        $post = is_array($item) && isset($item["id"], $item["excerpt"]) ? djs_ml_described_post(get_post((int) $item["id"])) : null;
        if ($post) {
            $results[$i]["excerpt"] = html_entity_decode(wp_trim_words(djs_ml_post_description($post, 50, "…"), 50, "…"), ENT_QUOTES, "UTF-8");
        }
    }
    return $results;
}, 20);
