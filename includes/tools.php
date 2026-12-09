<?php
defined('ABSPATH') or die('Hm, Are you ok?');

// Anbindung der Tools (Inhaltstyp des Post-Types-Plugins): Woerterbuch je Tool, englische
// Kurzadresse, Katalog in der aufgerufenen Sprache.

function djs_ml_tool_type(): string {
    return defined("TOOL_POST_TYPE") ? TOOL_POST_TYPE : "wallstreet_tool";
}

// Uebersetzung eines Beitrags oder null. Gueltig ist sie erst mit Titel und Woerterbuch.
function djs_ml_translation(int $post_id, ?string $lang = null): ?array {
    $lang = $lang ?? djs_ml_current();
    if ($lang === djs_ml_default()) {
        return null;
    }
    $data = get_post_meta($post_id, DJS_ML_META_PREFIX . $lang, true);
    return is_array($data) && !empty($data["title"]) ? $data + ["slug" => "", "menu_title" => "", "text" => "", "keywords" => "", "strings" => [], "manual" => [], "code" => []] : null;
}

function djs_ml_tool_url(WP_Post $post, string $lang): string {
    $url = djs_ml_url(get_permalink($post), djs_ml_default());
    $tr = djs_ml_translation($post->ID, $lang);
    if ($lang === djs_ml_default() || !$tr) {
        return $url;
    }
    if ($tr["slug"] !== "") {
        $url = preg_replace('~/' . preg_quote($post->post_name, "~") . '/?$~', "/" . $tr["slug"] . "/", $url);
    }
    return djs_ml_url($url, $lang);
}

// Englische Kurzadresse -> Beitrag
add_filter("request", function (array $vars): array {
    $type = djs_ml_tool_type();
    if (djs_ml_is_default() || is_admin() || empty($vars[$type])) {
        return $vars;
    }
    $ids = get_posts([
        "post_type" => $type, "post_status" => "publish", "posts_per_page" => 1, "fields" => "ids", "no_found_rows" => true,
        "meta_key" => "_djs_ml_slug_" . djs_ml_current(), "meta_value" => sanitize_title($vars[$type]),
    ]);
    if ($ids) {
        $vars[$type] = $vars["name"] = get_post($ids[0])->post_name;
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
    } elseif (is_post_type_archive($type) || (defined("TOOL_TAXONOMY") && is_tax(TOOL_TAXONOMY))) {
        foreach (array_keys(djs_ml_languages()) as $code) {
            $alternates[$code] = djs_ml_url($request_url, $code);
        }
    }
    return $alternates;
}, 10, 2);

// Inhalt: vor Bloecken und Kurzcodes, auf dem gespeicherten Text.
add_filter("the_content", function ($content) {
    if (djs_ml_is_default() || !is_string($content) || get_post_type() !== djs_ml_tool_type()) {
        return $content;
    }
    $tr = djs_ml_translation((int) get_the_ID());
    if (!$tr || !$tr["strings"]) {
        return $content;
    }
    $languages = djs_ml_languages();
    return DJS_ML_Translator::translate($content, $tr["strings"], $languages[djs_ml_default()]["tag"], $languages[djs_ml_current()]["tag"], array_filter((array) ($tr["code"] ?? []), "is_string"));
}, 5);

function djs_ml_title($title, $post = null) {
    $id = $post instanceof WP_Post ? $post->ID : (int) $post;
    if (djs_ml_is_default() || is_admin() || !$id || !did_action("wp") || get_post_type($id) !== djs_ml_tool_type()) {
        return $title;
    }
    $tr = djs_ml_translation($id);
    return $tr ? $tr["title"] : $title;
}
add_filter("the_title", "djs_ml_title", 20, 2);
add_filter("single_post_title", "djs_ml_title", 20, 2);

// ---------- Katalog ----------

function djs_ml_term_translation(string $slug): ?array {
    static $cache = [];
    if (!defined("TOOL_TAXONOMY")) {
        return null;
    }
    if (!array_key_exists($slug, $cache)) {
        $term = get_term_by("slug", $slug, TOOL_TAXONOMY);
        $data = $term ? get_term_meta($term->term_id, DJS_ML_META_PREFIX . djs_ml_current(), true) : null;
        $cache[$slug] = is_array($data) && !empty($data["name"]) ? $data : null;
    }
    return $cache[$slug];
}

function djs_ml_localize_index($index) {
    if (djs_ml_is_default() || !is_array($index) || empty($index["tools"]) || !is_array($index["tools"])) {
        return $index;
    }
    $lang = djs_ml_current();
    $blog = get_current_blog_id();
    foreach ($index["tools"] as &$tool) {
        $tr = (int) ($tool["blog_id"] ?? 0) === $blog ? djs_ml_translation((int) $tool["id"], $lang) : null;
        // ohne Uebersetzung fuehrt der Eintrag zur deutschen Fassung
        $tool["url"] = djs_ml_url((string) $tool["url"], djs_ml_default());
        $tool["lang"] = $tr ? $lang : djs_ml_default();
        if ($tr) {
            $post = get_post((int) $tool["id"]);
            $tool["url"] = $post ? djs_ml_tool_url($post, $lang) : $tool["url"];
            $tool["title"] = $tr["title"];
            $tool["menu_title"] = $tr["menu_title"];
            $tool["text"] = $tr["text"] !== "" ? $tr["text"] : $tool["text"];
            $tool["keywords"] = trim($tr["keywords"] . " " . $tool["keywords"]);
        }
        foreach (["area", "sub"] as $level) {
            if (!empty($tool[$level]["slug"]) && ($term = djs_ml_term_translation($tool[$level]["slug"]))) {
                $tool[$level]["name"] = $term["name"];
                $tool[$level]["desc"] = (string) ($term["desc"] ?? $tool[$level]["desc"] ?? "");
            }
        }
    }
    unset($tool);
    return $index;
}

add_action("plugins_loaded", function (): void {
    if (!function_exists("djs_tools_index_key")) {
        return;
    }
    $key = djs_tools_index_key();
    add_filter("site_option_" . $key, "djs_ml_localize_index", 20);
    // PROTOTYP: Der Index wird in der Hauptsprache gebaut. Auf einer Sprachfassung entstuenden
    // uebersetzte Titel und Adressen - dort nichts schreiben. Wird durch einen Hook im
    // Post-Types-Plugin ersetzt (Sprachfelder direkt im Index).
    add_filter("pre_update_site_option_" . $key, static fn($value, $old) => djs_ml_is_default() ? $value : $old, 20, 2);
}, 20);

// Kurzadresse der Uebersetzung zusaetzlich einzeln ablegen, damit sie sich abfragen laesst.
function djs_ml_save_translation(int $post_id, string $lang, array $data): void {
    $data["strings"] = array_filter((array) ($data["strings"] ?? []), static fn($v) => is_string($v) && $v !== "");
    $data["slug"] = sanitize_title((string) ($data["slug"] ?? ""));
    $data["code"] = array_filter((array) ($data["code"] ?? []), static fn($v, $k) => is_string($v) && $k !== "", ARRAY_FILTER_USE_BOTH);
    update_post_meta($post_id, DJS_ML_META_PREFIX . $lang, wp_slash($data));
    update_post_meta($post_id, "_djs_ml_slug_" . $lang, $data["slug"]);
}
