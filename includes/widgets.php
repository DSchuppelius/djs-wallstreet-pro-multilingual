<?php
/*
 * Created on   : Thu Dec 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : widgets.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Texte in Widgets neben Titel und HTML: eigene Textfelder klassischer Widgets ("Bemerkungen" in der
// Liste der Beitragsformate), Angaben von Bloecken (Beschriftung der Suche) und Texte neben
// Kurzcodes. Sie gehoeren zum Woerterbuch der Menues und Widgets (frame.php). Dazu Listen, deren
// Eintraege nicht ueber die Titel von WordPress laufen: Top-Beitraege von Jetpack, neueste Kommentare.

// Felder mit HTML: Ihre Saetze stehen einzeln im Woerterbuch und werden an eigener Stelle ersetzt.
function djs_ml_widget_html_fields(string $id_base): array {
    return (array) apply_filters("djs_ml_widget_html_fields", ["text", "content"], $id_base);
}

// Ist der Wert eines Felds eine Beschriftung? Einstellungen stehen dort genauso als Zeichenkette
// ("date", "ASC", "post_tag") - Beschriftungen haben Grossbuchstaben und Kleinbuchstaben oder Leerzeichen.
function djs_ml_is_label($value): bool {
    return is_string($value) && djs_ml_is_prose($value) && preg_match('~\p{L}{3}~u', $value) && !preg_match('~^\s*([a-z0-9_:./-]+|[A-Z0-9_]+|[{\[].*)\s*$~s', $value);
}

// ---------- Bloecke ----------

function djs_ml_block_attributes(): array {
    return (array) apply_filters("djs_ml_block_attributes", ["label", "buttonText", "placeholder", "title", "heading", "description", "text", "caption", "submitButtonText", "subscribePlaceholder", "successMessage"]);
}

const DJS_ML_BLOCK_PATTERN = '~<!--\s+wp:[a-z][a-z0-9_/-]*\s+(\{.*?\})\s+/?-->~s';

// Das gespeicherte Widget in einem Block "Altes Widget"; die Pruefsumme verlangt auch WordPress.
function djs_ml_legacy_instance(array $attributes): array {
    $data = $attributes["instance"] ?? null;
    if (!is_array($data) || !is_string($data["encoded"] ?? null) || !is_string($data["hash"] ?? null)) {
        return [];
    }
    $serialized = (string) base64_decode($data["encoded"]);
    $instance = hash_equals(wp_hash($serialized), $data["hash"]) ? unserialize($serialized, ["allowed_classes" => false]) : [];
    return is_array($instance) ? $instance : [];
}

// Die Texte eines klassischen Widgets.
function djs_ml_widget_texts(array $instance, string $id_base): array {
    $html = djs_ml_widget_html_fields($id_base);
    $texts = isset($instance["title"]) && is_string($instance["title"]) ? [$instance["title"]] : [];
    foreach ($instance as $field => $value) {
        if (in_array($field, $html, true)) {
            $texts = array_merge($texts, is_string($value) ? djs_ml_widget_content_texts($value) : []);
        } elseif ($field !== "title" && djs_ml_is_label($value)) {
            $texts[] = $value;
        }
    }
    return $texts;
}

// Die Texte im Inhalt eines Widgets: Saetze, Angaben von Kurzcodes und Bloecken.
function djs_ml_widget_content_texts(string $content): array {
    $texts = array_merge(array_map("strval", array_keys(DJS_ML_Translator::candidates($content))), djs_ml_shortcode_texts($content));
    preg_match_all(DJS_ML_BLOCK_PATTERN, $content, $blocks);
    foreach ($blocks[1] as $json) {
        $attributes = json_decode($json, true);
        if (is_array($attributes)) {
            $texts = array_merge($texts, array_values(array_filter(array_intersect_key($attributes, array_flip(djs_ml_block_attributes())), "djs_ml_is_label")),
                djs_ml_widget_texts(djs_ml_legacy_instance($attributes), (string) ($attributes["idBase"] ?? "")));
        }
    }
    return $texts;
}

// Vor Bloecken und Kurzcodes: Danach steht neben dem Text eines Kurzcodes dessen Ergebnis, und die
// Angaben eines Blocks sind im HTML verbaut. Verweise und der Rest folgen am Ende (djs_ml_frame_html).
add_filter("widget_block_content", function ($content) {
    if (!is_string($content) || djs_ml_is_default() || (is_admin() && !wp_doing_ajax()) || !($strings = djs_ml_frame_strings(djs_ml_current()))) {
        return $content;
    }
    $content = (string) preg_replace_callback(DJS_ML_BLOCK_PATTERN, static function (array $m) use ($strings): string {
        $attributes = json_decode($m[1], true);
        $new = $attributes;
        foreach (is_array($attributes) ? array_intersect_key($attributes, array_flip(djs_ml_block_attributes())) : [] as $name => $value) {
            if (djs_ml_is_label($value)) {
                $new[$name] = $strings[trim($value)] ?? $value;
            }
        }
        return $new === $attributes ? $m[0] : str_replace($m[1], serialize_block_attributes($new), $m[0]);
    }, $content);
    $languages = djs_ml_languages();
    $content = DJS_ML_Translator::translate($content, $strings, $languages[djs_ml_default()]["tag"], $languages[djs_ml_current()]["tag"]);
    return djs_ml_translate_shortcodes($content, $strings);
}, 5);

// ---------- Klassische Widgets ----------

// Gilt auch fuer "Altes Widget" im Block. Der Titel folgt ueber widget_title.
add_filter("widget_display_callback", function ($instance, $widget = null) {
    if (!is_array($instance) || djs_ml_is_default() || (is_admin() && !wp_doing_ajax())) {
        return $instance;
    }
    $html = djs_ml_widget_html_fields($widget instanceof WP_Widget ? (string) $widget->id_base : "");
    foreach ($instance as $field => $value) {
        if ($field !== "title" && !in_array($field, $html, true) && djs_ml_is_label($value)) {
            $instance[$field] = djs_ml_frame_text($value);
        }
    }
    return $instance;
}, 20, 2);

// ---------- Top-Beitraege (Jetpack) ----------

// Jetpack liest den Titel aus der Datenbank; die Adresse kommt schon in der Sprache.
add_filter("jetpack_widget_get_top_posts", function ($posts) {
    foreach (is_array($posts) && !djs_ml_is_default() ? $posts : [] as $i => $post) {
        if (is_array($post) && !empty($post["post_id"]) && isset($post["title"])) {
            $posts[$i]["title"] = djs_ml_post_title($post["title"], (int) $post["post_id"]);
        }
    }
    return $posts;
}, 20);

// ---------- Neueste Kommentare ----------

// Kommentare sind je Sprache getrennt (comments.php). Solange es in einer weiteren Sprache noch
// keinen gibt, zeigt die Liste die der Hauptsprache.
add_filter("widget_comments_args", function ($args) {
    if (!is_array($args) || !djs_ml_extra_languages()) {
        return $args;
    }
    $own = [djs_ml_comment_meta_query(djs_ml_current())];
    if (!djs_ml_is_default() && !get_comments(["number" => 1, "fields" => "ids", "status" => "approve", "post_status" => "publish", "meta_query" => $own])) {
        $own = [djs_ml_comment_meta_query(djs_ml_default())];
    }
    $args["meta_query"] = array_merge((array) ($args["meta_query"] ?? []), $own);
    return $args;
}, 20);

// Ein Kommentar steht nur unter der Fassung seiner Sprache - dorthin fuehrt auch sein Verweis.
add_filter("get_comment_link", function ($link, $comment) {
    if (!is_string($link) || !$comment instanceof WP_Comment || (is_admin() && !wp_doing_ajax()) || !djs_ml_comments_split((int) $comment->comment_post_ID)) {
        return $link;
    }
    $lang = (string) get_comment_meta((int) $comment->comment_ID, DJS_ML_COMMENT_META, true) ?: djs_ml_default();
    $post = $lang !== djs_ml_current() && isset(djs_ml_languages()[$lang]) ? get_post((int) $comment->comment_post_ID) : null;
    return $post ? djs_ml_post_url($post, $lang) . "#comment-" . $comment->comment_ID : $link;
}, 20, 2);
