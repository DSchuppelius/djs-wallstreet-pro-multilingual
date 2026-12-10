<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : comments.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Kommentare je Sprache getrennt: Ein Kommentar gehoert zu der Sprachfassung, unter der er
// geschrieben wurde (Kommentar-Meta _djs_ml_lang; ohne Angabe die Hauptsprache). Jede Fassung
// zeigt und zaehlt nur ihre eigenen.

const DJS_ML_COMMENT_META = "_djs_ml_lang";

function djs_ml_comment_meta_query(string $lang): array {
    return $lang === djs_ml_default()
        ? ["relation" => "OR", ["key" => DJS_ML_COMMENT_META, "compare" => "NOT EXISTS"], ["key" => DJS_ML_COMMENT_META, "value" => $lang]]
        : ["key" => DJS_ML_COMMENT_META, "value" => $lang];
}

// Die Sprachfassung, unter der ein Kommentar steht.
function djs_ml_comment_lang(int $comment_id): string {
    $lang = (string) get_comment_meta($comment_id, DJS_ML_COMMENT_META, true);
    return isset(djs_ml_languages()[$lang]) ? $lang : djs_ml_default();
}

// Gilt die Trennung fuer diesen Beitrag? Nur bei uebersetzten Typen - und erst, wenn die Seite
// ueberhaupt weitere Sprachen fuehrt.
function djs_ml_comments_split(int $post_id): bool {
    return $post_id && djs_ml_extra_languages() && djs_ml_is_translated_type(get_post_type($post_id));
}

// Das Formular nennt die Sprache der Seite (wp-comments-post.php hat eine feste Adresse).
add_action("comment_form", static function ($post_id): void {
    if (djs_ml_comments_split((int) $post_id)) {
        printf('<input type="hidden" name="djs_ml_comment_lang" value="%s">', esc_attr(djs_ml_current()));
    }
});

add_action("comment_post", static function (int $comment_id): void {
    $lang = sanitize_key($_POST["djs_ml_comment_lang"] ?? "");
    $comment = get_comment($comment_id);
    if ($comment && $lang !== djs_ml_default() && isset(djs_ml_extra_languages()[$lang]) && djs_ml_comments_split((int) $comment->comment_post_ID)) {
        add_comment_meta($comment_id, DJS_ML_COMMENT_META, $lang, true);
    }
});

// Antworten ueber REST (Block-Themes, Apps): die Sprache der Anfrage.
add_action("rest_insert_comment", static function ($comment): void {
    if ($comment instanceof WP_Comment && !djs_ml_is_default() && djs_ml_comments_split((int) $comment->comment_post_ID)) {
        add_comment_meta((int) $comment->comment_ID, DJS_ML_COMMENT_META, djs_ml_current(), true);
    }
});

// Nach dem Absenden zurueck zur Sprachfassung, unter der kommentiert wurde.
add_filter("comment_post_redirect", static function ($location, $comment) {
    $lang = $comment instanceof WP_Comment ? (string) get_comment_meta((int) $comment->comment_ID, DJS_ML_COMMENT_META, true) : "";
    $post = $lang !== "" ? get_post((int) $comment->comment_post_ID) : null;
    if (!$post || !isset(djs_ml_extra_languages()[$lang])) {
        return $location;
    }
    $fragment = (string) strstr((string) $location, "#");
    $query = (string) wp_parse_url((string) $location, PHP_URL_QUERY);
    return djs_ml_post_url($post, $lang) . ($query !== "" ? "?" . $query : "") . $fragment;
}, 20, 2);

// Liste unter dem Beitrag und jede andere Abfrage der Kommentare eines Beitrags auf der Seite
add_action("pre_get_comments", static function (WP_Comment_Query $query): void {
    if ((is_admin() && !wp_doing_ajax()) || !empty($query->query_vars["djs_ml_all"])) {
        return;
    }
    $post_id = (int) ($query->query_vars["post_id"] ?? 0);
    if (!djs_ml_comments_split($post_id)) {
        return;
    }
    $meta = (array) ($query->query_vars["meta_query"] ?? []);
    $meta[] = djs_ml_comment_meta_query(djs_ml_current());
    $query->query_vars["meta_query"] = $meta;
});

// Anzahl: nur die Kommentare dieser Sprachfassung
add_filter("get_comments_number", static function ($count, $post_id) {
    $post_id = (int) $post_id;
    if ((is_admin() && !wp_doing_ajax()) || !$count || !djs_ml_comments_split($post_id)) {
        return $count;
    }
    static $cache = [];
    $lang = djs_ml_current();
    return $cache[$post_id . ":" . $lang] ??= (int) get_comments(["post_id" => $post_id, "status" => "approve", "count" => true, "djs_ml_all" => true, "meta_query" => [djs_ml_comment_meta_query($lang)]]);
}, 20, 2);

// Im Backend zeigt die Liste der Kommentare, zu welcher Sprache einer gehoert.
add_filter("comment_row_actions", static function (array $actions, WP_Comment $comment): array {
    $lang = (string) get_comment_meta((int) $comment->comment_ID, DJS_ML_COMMENT_META, true);
    $languages = djs_ml_languages();
    if ($lang !== "" && isset($languages[$lang])) {
        $actions["djs_ml_lang"] = '<span style="color:#646970">' . esc_html($languages[$lang]["name"]) . '</span>';
    }
    return $actions;
}, 10, 2);
