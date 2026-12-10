<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : content.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Inhalte in der aufgerufenen Sprache - fuer jeden Inhaltstyp, den die Einstellungen nennen:
// Adresse, Titel, Inhalt und Auszug eines Beitrags, Namen der Begriffe, Listen (Archive, Suche,
// Feeds) nur mit dem, was es in der Sprache gibt. Eigenheiten eines Typs (Katalog der Tools)
// stehen in dessen eigener Datei.

// ---------- Adressen ----------

// Aus der Adresse der Hauptsprache die einer Sprache machen: uebersetzte Kurzadresse, Sprachkuerzel.
function djs_ml_translated_post_url(string $url, WP_Post $post, string $lang): string {
    $url = djs_ml_url($url, djs_ml_default());
    $tr = djs_ml_translation($post->ID, $lang);
    // Beitraege mit externer Adresse fuehren in jeder Sprache dorthin.
    if (!$tr || !djs_ml_url_within($url, djs_ml_base(djs_ml_default()))) {
        return $url;
    }
    $from = $post->post_name;
    $to = $tr["slug"] !== "" ? $tr["slug"] : $post->post_name;
    if (is_post_type_hierarchical($post->post_type) && $post->post_parent) {
        // Unterseiten: Auch die Teile der Elternseiten tragen deren uebersetzte Kurzadresse.
        foreach (get_post_ancestors($post) as $ancestor_id) {
            $ancestor = get_post($ancestor_id);
            $ancestor_tr = $ancestor ? djs_ml_translation($ancestor->ID, $lang) : null;
            $from = $ancestor->post_name . "/" . $from;
            $to = ($ancestor_tr && $ancestor_tr["slug"] !== "" ? $ancestor_tr["slug"] : $ancestor->post_name) . "/" . $to;
        }
    }
    if ($from !== $to && $post->post_name !== "") {
        $url = (string) preg_replace('~/' . preg_quote($from, "~") . '(/?(?:[?#].*)?)$~', "/" . $to . '$1', $url);
    }
    return djs_ml_url($url, $lang);
}

// Seite zu einem Pfad, dessen Teile uebersetzte oder urspruengliche Kurzadressen sind.
function djs_ml_page_by_path(string $path, string $lang, string $type = "page"): ?WP_Post {
    $parent = 0;
    $page = null;
    foreach (array_filter(explode("/", trim($path, "/")), "strlen") as $segment) {
        $ids = get_posts([
            "post_type" => $type, "post_status" => "publish", "post_parent" => $parent, "posts_per_page" => 1, "fields" => "ids", "no_found_rows" => true, "djs_ml_all" => true,
            "meta_key" => "_djs_ml_slug_" . $lang, "meta_value" => sanitize_title($segment),
        ]) ?: get_posts(["post_type" => $type, "post_status" => "publish", "post_parent" => $parent, "name" => sanitize_title($segment), "posts_per_page" => 1, "fields" => "ids", "no_found_rows" => true, "djs_ml_all" => true]);
        if (!$ids) {
            return null;
        }
        $page = get_post($ids[0]);
        $parent = $page->ID;
    }
    return $page;
}

// Adresse eines Beitrags in einer Sprache; ohne Uebersetzung die der Hauptsprache.
function djs_ml_post_url(WP_Post $post, string $lang): string {
    $url = (string) djs_ml_neutral(static fn() => get_permalink($post));
    return $lang === djs_ml_default() ? $url : djs_ml_translated_post_url($url, $post, $lang);
}

function djs_ml_filter_permalink($url, $post, $leavename = false) {
    $post = is_numeric($post) ? get_post((int) $post) : $post;
    if (djs_ml_is_default() || $leavename || !$post instanceof WP_Post || !is_string($url) || !djs_ml_is_translated_type($post->post_type)) {
        return $url;
    }
    return djs_ml_translated_post_url($url, $post, djs_ml_current());
}
add_filter("post_type_link", "djs_ml_filter_permalink", 20, 3);
add_filter("post_link", "djs_ml_filter_permalink", 20, 3);
add_filter("page_link", "djs_ml_filter_permalink", 20, 3);

// Listen gibt es in jeder Sprache: Archiv eines Typs, Archive der Begriffe.
function djs_ml_list_link($url) {
    return djs_ml_is_default() || !is_string($url) ? $url : djs_ml_url($url, djs_ml_current());
}
add_filter("post_type_archive_link", static fn($url, $type) => djs_ml_is_translated_type($type) ? djs_ml_list_link($url) : $url, 20, 2);
add_filter("term_link", static fn($url, $term, $taxonomy) => in_array($taxonomy, djs_ml_taxonomies(), true) ? djs_ml_list_link($url) : $url, 20, 3);

// Uebersetzte Kurzadresse -> Beitrag
add_filter("request", function (array $vars): array {
    if (djs_ml_is_default() || is_admin()) {
        return $vars;
    }
    $lang = djs_ml_current();
    $path = isset($GLOBALS["wp"]->request) ? trim((string) $GLOBALS["wp"]->request, "/") : "";
    // Seiten mit uebersetzten Pfadteilen kennt WordPress nicht und haelt sie fuer etwas anderes: Unterseiten
    // fuer Beitraege, oberste Seiten fuer eine Kategorie (Permalinks mit %category%) oder einen Autor.
    if ($path !== "" && djs_ml_is_translated_type("page") && (strpos($path, "/") !== false || array_intersect_key($vars, ["category_name" => 1, "author_name" => 1, "error" => 1]))) {
        // [pfad der seite, weitere angaben]
        $paths = [[$path, []]];
        // Einbettung in eine andere Seite (oEmbed): /seite/embed/
        if (preg_match('~^(.+)/embed$~', $path, $m)) {
            $paths[] = [$m[1], ["embed" => "true"]];
        }
        // Blaettern: /seite/page/2/ (Liste in einer Seite), /seite/comment-page-2/, /seite/2/ (geteilter Inhalt)
        $bases = ["paged" => $GLOBALS["wp_rewrite"]->pagination_base . "/", "cpage" => $GLOBALS["wp_rewrite"]->comments_pagination_base . "-", "page" => ""];
        foreach ($bases as $key => $base) {
            if (preg_match('~^(.+)/' . preg_quote($base, "~") . '(\d+)$~', $path, $m)) {
                $paths[] = [$m[1], [$key => $m[2]]];
                break;
            }
        }
        foreach ($paths as [$page_path, $more]) {
            if (!get_page_by_path($page_path) && ($post = djs_ml_page_by_path($page_path, $lang))) {
                return ["pagename" => get_page_uri($post)] + $more;
            }
        }
    }
    if (!empty($vars["pagename"]) && is_string($vars["pagename"]) && djs_ml_is_translated_type("page")) {
        // Seiten: Jeder Teil des Pfads kann uebersetzt sein.
        $post = djs_ml_page_by_path($vars["pagename"], $lang);
        if ($post) {
            $vars["pagename"] = get_page_uri($post);
        }
        return $vars;
    }
    if (empty($vars["name"]) || !is_string($vars["name"])) {
        return $vars;
    }
    $type = isset($vars["post_type"]) && is_string($vars["post_type"]) ? $vars["post_type"] : "post";
    if (djs_ml_is_translated_type($type) && ($post = djs_ml_post_by_slug($vars["name"], $lang, $type))) {
        $vars["name"] = $post->post_name;
        if (isset($vars[$type])) {
            $vars[$type] = $post->post_name;
        }
    } elseif ($type === "post" && djs_ml_is_translated_type("page") && !get_page_by_path($vars["name"], OBJECT, "post") && ($page = djs_ml_page_by_path($vars["name"], $lang))) {
        // Permalinks nur aus dem Beitragsnamen: WordPress haelt den Pfad zuerst fuer einen Beitrag.
        unset($vars["name"]);
        $vars["pagename"] = get_page_uri($page);
    }
    return $vars;
}, 5);

// Die aufgerufene Seite eines Beitrags an seine Adresse haengen: geteilter Inhalt (/2/) in jeder Sprache,
// Listen in einer Seite (/page/2/) und Kommentare nur in der aufgerufenen - sie sind je Sprache verschieden lang.
function djs_ml_paged_url(string $url, string $lang): string {
    if (is_embed()) {
        // Einbettung (oEmbed): in jeder Sprache deren Einbettung
        return strpos($url, "?") !== false ? add_query_arg("embed", "true", $url) : user_trailingslashit(trailingslashit($url) . "embed");
    }
    $suffix = (int) get_query_var("page") > 1 ? (string) (int) get_query_var("page") : "";
    if ($suffix === "" && $lang === djs_ml_current()) {
        if ((int) get_query_var("paged") > 1) {
            $suffix = $GLOBALS["wp_rewrite"]->pagination_base . "/" . (int) get_query_var("paged");
        } elseif (preg_match('~/(' . preg_quote($GLOBALS["wp_rewrite"]->comments_pagination_base, "~") . '-\d+)/?$~', (string) strtok(djs_ml_state()["request"], "?"), $m)) {
            $suffix = $m[1];
        }
    }
    return $suffix === "" || strpos($url, "?") !== false ? $url : user_trailingslashit(trailingslashit($url) . $suffix);
}

// Sprachfassungen der aktuellen Ansicht
add_filter("djs_ml_alternates", function (array $alternates, string $request_url): array {
    $codes = array_keys(djs_ml_languages());
    if (is_feed()) {
        // Feeds gibt es in jeder Sprache: Sie fuehren, was dort online ist.
        foreach ($codes as $code) {
            $alternates[$code] = djs_ml_url($request_url, $code);
        }
        return $alternates;
    }
    if (is_singular() && !is_front_page() || (is_front_page() && is_page())) {
        $post = get_queried_object();
        if ($post instanceof WP_Post && djs_ml_is_translated_type($post->post_type)) {
            foreach ($codes as $code) {
                if ($code === djs_ml_default() || djs_ml_translation($post->ID, $code)) {
                    $alternates[$code] = djs_ml_paged_url(is_front_page() ? djs_ml_base($code) . "/" : djs_ml_post_url($post, $code), $code);
                }
            }
        }
        return $alternates;
    }
    $types = djs_ml_post_types();
    $listed = (is_post_type_archive() && array_intersect((array) get_query_var("post_type"), $types))
        || ((is_category() || is_tag() || is_tax()) && ($term = get_queried_object()) instanceof WP_Term && in_array($term->taxonomy, djs_ml_taxonomies(), true))
        || ((is_home() || is_date() || is_author() || is_search()) && in_array("post", $types, true));
    if ($listed) {
        foreach ($codes as $code) {
            $alternates[$code] = djs_ml_url($request_url, $code);
        }
    }
    return $alternates;
}, 10, 2);

// Einstieg einer Sprache: die Startseite, sofern es sie in der Sprache gibt.
add_filter("djs_ml_language_home", function ($url, $lang) {
    if ($url !== "" || !is_string($lang)) {
        return $url;
    }
    $front = get_option("show_on_front") === "page" ? (int) get_option("page_on_front") : 0;
    if ($front ? (djs_ml_is_translated_type("page") && djs_ml_translation($front, $lang)) : djs_ml_is_translated_type("post")) {
        return djs_ml_base($lang) . "/";
    }
    return $url;
}, 5, 2);

// ---------- Inhalt, Titel, Auszug ----------

// Gespeicherter Text eines Beitrags (vor Bloecken und Kurzcodes) mit seiner Uebersetzung tr in der Sprache lang.
function djs_ml_translate_content(string $content, array $tr, string $lang): string {
    if (!$tr["strings"] && !$tr["code"]) {
        return $content;
    }
    $languages = djs_ml_languages();
    // Erst die Saetze, dann die Angaben der Kurzcodes: Ein Satz steht mit seinen Kurzcodes im Woerterbuch,
    // wie sie in der Hauptsprache lauten.
    $content = DJS_ML_Translator::translate($content, $tr["strings"], $languages[djs_ml_default()]["tag"], $languages[$lang]["tag"], $tr["code"]);
    return djs_ml_translate_shortcodes($content, (array) $tr["strings"]);
}

// Der gespeicherte Inhalt eines Beitrags in der aufgerufenen Sprache - fuer alles, was ihn selbst liest
// statt ueber the_content (Beschreibungen fuer Suchmaschinen, soziale Netze und aehnliche Beitraege: descriptions.php).
function djs_ml_post_content(WP_Post $post): string {
    $tr = !djs_ml_is_default() && djs_ml_is_translated_type($post->post_type) ? djs_ml_translation($post->ID) : null;
    return $tr ? djs_ml_translate_content((string) $post->post_content, $tr, djs_ml_current()) : (string) $post->post_content;
}

// Vor Bloecken und Kurzcodes, auf dem gespeicherten Text.
add_filter("the_content", function ($content) {
    if (djs_ml_is_default() || !is_string($content) || !djs_ml_is_translated_type(get_post_type())) {
        return $content;
    }
    $tr = djs_ml_translation((int) get_the_ID());
    return $tr ? djs_ml_translate_content($content, $tr, djs_ml_current()) : $content;
}, 5);

// Beitrag zu einer Adresse der Hauptsprache (0: keiner). Eine veraltete Adresse loest sie auf wie
// WordPress beim Aufruf: Sieht sie nach einem einzelnen Beitrag aus, den es dort nicht gibt (Unterseite
// unter eine andere Seite gezogen, Kurzadresse geaendert), gilt der eine veroeffentlichte Beitrag mit
// dieser frueheren Kurzadresse (wp_old_slug_redirect) oder mit diesem Namen (redirect_guess_404_permalink,
// streng). Mehrdeutiges bleibt ungeloest.
function djs_ml_url_post_id(string $absolute): int {
    global $wpdb;
    // Was url_to_postid gefragt hat: die erste Abfrage, die es stellt
    $asked = null;
    $watch = static function ($query) use (&$asked): void {
        if ($asked === null && $query instanceof WP_Query) {
            $asked = !$query->is_singular() ? [] : [
                "name" => (string) $query->get("name"),
                "pagename" => (string) $query->get("pagename"),
                "type" => is_string($query->get("post_type")) ? (string) $query->get("post_type") : "",
            ];
        }
    };
    add_action("pre_get_posts", $watch, PHP_INT_MIN);
    try {
        $id = (int) djs_ml_neutral(static fn() => url_to_postid($absolute));
    } finally {
        remove_action("pre_get_posts", $watch, PHP_INT_MIN);
    }
    if ($id || !$asked) {
        return $id;
    }
    $name = $asked["name"] !== "" ? $asked["name"] : basename($asked["pagename"]);
    if ($name === "") {
        return 0;
    }
    $type = $asked["type"] !== "" ? $asked["type"] : ($asked["pagename"] !== "" ? "page" : "post");
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
         WHERE m.meta_key = '_wp_old_slug' AND m.meta_value = %s AND p.post_type = %s AND p.post_status = 'publish' LIMIT 2",
        $name, $type
    ));
    if (count($ids) !== 1) {
        $types = $asked["type"] !== "" ? [$asked["type"]] : array_values(array_diff(get_post_types(["public" => true]), ["attachment"]));
        $ids = $types ? $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_status = 'publish' AND post_type IN (" . implode(",", array_fill(0, count($types), "%s")) . ") LIMIT 2",
            array_merge([$name], $types)
        )) : [];
    }
    return count($ids) === 1 ? (int) $ids[0] : 0;
}

// Eine Adresse dieser Seite in der Sprache: Beitraege mit Fassung unter ihrer uebersetzten
// Kurzadresse, Beitraege ohne Fassung bleiben in der Hauptsprache, alles andere bekommt die Sprache.
function djs_ml_internal_url(string $url, string $lang): string {
    static $known = [];
    $home = djs_ml_base(djs_ml_default());
    $absolute = strpos($url, "/") === 0 && strpos($url, "//") !== 0 ? rtrim((string) preg_replace('~^(https?://[^/]+).*$~i', '$1', $home), "/") . $url : $url;
    $absolute = djs_ml_url($absolute, djs_ml_default());
    if (!djs_ml_url_within($absolute, $home)) {
        // Andere Websites: Ein Teil kann deren Fassung kennen (Tools im Netzwerk, siehe tools.php).
        return (string) apply_filters("djs_ml_foreign_url", $url, $lang);
    }
    $path = (string) wp_parse_url($absolute, PHP_URL_PATH);
    if (preg_match('~/(wp-content|wp-admin|wp-includes|wp-json)(/|$)|/wp-[a-z-]+\.php$|\.[a-z0-9]{2,5}$~i', $path)) {
        return $url;
    }
    $key = $lang . "|" . $absolute;
    if (!isset($known[$key])) {
        // In der Hauptsprache nachschlagen: Dort gelten deren Adressen und die Startseite ohne Sprachkuerzel.
        $id = djs_ml_url_post_id($absolute);
        $post = $id ? get_post($id) : null;
        if ($post && !djs_ml_is_own_url($main = djs_ml_post_url($post, djs_ml_default()))) {
            $known[$key] = (string) apply_filters("djs_ml_foreign_url", $main, $lang);
        } elseif ($post && djs_ml_is_translated_type($post->post_type)) {
            $suffix = (string) preg_replace('~^[^?#]*~', "", $absolute);
            // Verweis auf einen Kommentar: Er steht nur unter der Fassung seiner Sprache.
            $target = preg_match('~#comment-(\d+)$~', $suffix, $m) && djs_ml_comments_split($post->ID) ? djs_ml_comment_lang((int) $m[1]) : $lang;
            $known[$key] = djs_ml_translation($post->ID, $target) ? djs_ml_post_url($post, $target) . $suffix : $absolute;
        } else {
            $known[$key] = djs_ml_url($absolute, $lang);
        }
    }
    return $known[$key];
}

// Verweise im Inhalt fuehren in die Sprache des Lesers (nach Bloecken und Kurzcodes).
add_filter("the_content", function ($content) {
    if (djs_ml_is_default() || !is_string($content) || stripos($content, "<a ") === false || !djs_ml_is_translated_type(get_post_type()) || !djs_ml_translation((int) get_the_ID())) {
        return $content;
    }
    return djs_ml_localize_links($content, djs_ml_current());
}, 99);

// Verweise in einem Stueck HTML auf die Fassung einer Sprache umstellen.
function djs_ml_localize_links(string $content, string $lang): string {
    if (stripos($content, "<a ") === false) {
        return $content;
    }
    return (string) preg_replace_callback('~(<a\b[^>]*?\shref=)(["\'])(.*?)\2~is', static function (array $m) use ($lang): string {
        $url = html_entity_decode($m[3], ENT_QUOTES);
        $new = $url === "" || $url[0] === "#" ? $url : djs_ml_internal_url($url, $lang);
        return $new === $url ? $m[0] : $m[1] . $m[2] . esc_url($new) . $m[2];
    }, $content);
}

// ---------- Eingebettete Beitraege ----------

// Beitraege dieser Website bettet WordPress ohne Umweg ueber das Netz ein - aber nur unter ihrer
// aktuellen Adresse der Hauptsprache. Veraltete Adressen (die Einbettung bliebe sonst ein nackter
// Link, sobald WordPress sie neu erzeugt) und Adressen einer Sprachfassung loest es hier auf.
add_filter("oembed_request_post_id", function ($post_id, $url) {
    if ($post_id || !is_string($url)) {
        return $post_id;
    }
    $absolute = djs_ml_url($url, djs_ml_default());
    return djs_ml_url_within($absolute, djs_ml_base(djs_ml_default())) ? djs_ml_url_post_id($absolute) : $post_id;
}, 10, 2);

// Ein eingebetteter Beitrag dieser Website (oEmbed: Zitat mit Link, dazu ein iframe mit der Vorschau)
// in der Sprache, in der die Seite aufgerufen ist. WordPress speichert das HTML einmal je Beitrag - mit
// Titel und Adresse von damals, in der Sprache, in der es entstand. Deshalb hier fuer jede Sprache neu:
// Link, Titel und Adresse der Vorschau des Beitrags, wie es ihn jetzt in der Sprache gibt.
add_filter("embed_oembed_html", function ($html, $url) {
    if (!is_string($html) || !is_string($url) || strpos($html, "wp-embedded-content") === false || (is_admin() && !wp_doing_ajax())) {
        return $html;
    }
    $absolute = djs_ml_url(html_entity_decode($url, ENT_QUOTES), djs_ml_default());
    if (!djs_ml_url_within($absolute, djs_ml_base(djs_ml_default()))) {
        return $html;
    }
    $id = djs_ml_url_post_id($absolute);
    $post = $id ? get_post($id) : null;
    if (!$post || $post->post_status !== "publish" || !djs_ml_is_translated_type($post->post_type)) {
        return $html;
    }
    // Ohne Fassung in der Sprache fuehren Permalink und Titel von selbst zur Hauptsprache.
    $title = get_the_title($post);
    $link = (string) get_permalink($post);
    $embed = (string) get_post_embed_url($post);
    $html = (string) preg_replace_callback('~(<blockquote\b[^>]*\bwp-embedded-content\b[^>]*>)\s*<a\b[^>]*>.*?</a>~is', static function (array $m) use ($link, $title): string {
        return $m[1] . '<a href="' . esc_url($link) . '">' . $title . "</a>";
    }, $html);
    return (string) preg_replace_callback('~<iframe\b[^>]*\bwp-embedded-content\b[^>]*>~is', static function (array $m) use ($embed, $title): string {
        $tag = (string) preg_replace_callback('~(\ssrc=)(["\'])(.*?)\2~is', static function (array $s) use ($embed): string {
            // Das Geheimnis hinter # verbindet iframe und Zitat - es bleibt.
            $src = html_entity_decode($s[3], ENT_QUOTES);
            $hash = strpos($src, "#");
            return $s[1] . $s[2] . esc_url($embed . ($hash !== false ? substr($src, $hash) : "")) . $s[2];
        }, $m[0], 1);
        // Beschriftung wie bei WordPress (get_post_embed_html), aus dessen Sprachdatei
        $label = sprintf(__('&#8220;%1$s&#8221; &#8212; %2$s'), $title, get_bloginfo("name"));
        return (string) preg_replace('~(\stitle=)(["\']).*?\2~is', '$1"' . str_replace(['\\', '$'], ['\\\\', '\\$'], esc_attr($label)) . '"', $tag, 1);
    }, $html);
}, 20, 2);

function djs_ml_post_title($title, $post = null) {
    $id = $post instanceof WP_Post ? $post->ID : (int) $post;
    if (djs_ml_is_default() || is_admin() || !$id || !djs_ml_is_translated_type(get_post_type($id))) {
        return $title;
    }
    $tr = djs_ml_translation($id);
    return $tr ? $tr["title"] : $title;
}
add_filter("the_title", "djs_ml_post_title", 20, 2);
add_filter("single_post_title", "djs_ml_post_title", 20, 2);

// Auszug: der uebersetzte Kurztext. Ohne ihn entsteht der Auszug aus dem uebersetzten Inhalt -
// ein von Hand geschriebener Auszug der Hauptsprache wuerde sonst unuebersetzt erscheinen.
add_filter("get_the_excerpt", function ($excerpt, $post = null) {
    $post = get_post($post);
    if (djs_ml_is_default() || is_admin() || !$post || !djs_ml_is_translated_type($post->post_type)) {
        return $excerpt;
    }
    $tr = djs_ml_translation($post->ID);
    if (!$tr) {
        return $excerpt;
    }
    return $tr["text"] !== "" ? $tr["text"] : ($post->post_excerpt !== "" ? "" : $excerpt);
}, 5, 2);

// ---------- Begriffe ----------

add_filter("get_term", function ($term) {
    if (djs_ml_is_default() || is_admin() || !$term instanceof WP_Term || !in_array($term->taxonomy, djs_ml_taxonomies(), true)) {
        return $term;
    }
    $tr = djs_ml_term_translation($term->term_id);
    if ($tr) {
        $term->name = $tr["name"];
        $term->description = $tr["desc"] !== "" ? $tr["desc"] : $term->description;
    }
    return $term;
}, 20);

// ---------- Listen ----------

// Archive, Suche, Feeds und Listen in Widgets zeigen in einer weiteren Sprache nur Beitraege, die
// es dort gibt. Einzelne Beitraege regelt die Umleitung (routing.php), Typen ohne Uebersetzung
// bleiben, wie sie sind. "djs_ml_all" nimmt eine Abfrage aus.
// Gibt es von einem dieser Typen ueberhaupt etwas in der Sprache?
function djs_ml_has_translated_posts(array $types, string $lang): bool {
    global $wpdb;
    static $known = [];
    sort($types);
    $key = get_current_blog_id() . "|" . $lang . "|" . implode(",", $types);
    if (!isset($known[$key])) {
        $known[$key] = $types && (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value = '1'
             WHERE p.post_status = 'publish' AND p.post_type IN (" . implode(",", array_fill(0, count($types), "%s")) . ") LIMIT 1",
            array_merge(["_djs_ml_on_" . $lang], $types)
        ));
    }
    return $known[$key];
}

add_action("pre_get_posts", function (WP_Query $query): void {
    if (djs_ml_is_default() || (is_admin() && !wp_doing_ajax()) || $query->get("djs_ml_all") || $query->is_singular()
        || $query->get("p") || $query->get("page_id") || $query->get("name") || $query->get("pagename") || $query->get("post__in")) {
        return;
    }
    $translated = djs_ml_post_types();
    $type = $query->get("post_type");
    if ($query->is_search() && ($type === "" || $type === "any")) {
        // Die Suche einer Sprache findet nur, was uebersetzt ist.
        $query->set("post_type", $translated ?: ["djs-ml-none"]);
    } else {
        $types = $type === "" ? ($query->is_tax() || $query->is_post_type_archive() ? [] : ["post"]) : (array) $type;
        if ($type === "" && $query->is_tax()) {
            // Archiv eines Begriffs: die Typen seiner Taxonomie
            $term = $query->get_queried_object();
            $types = $term instanceof WP_Term ? (array) (get_taxonomy($term->taxonomy)->object_type ?? []) : [];
        }
        if (!$types || array_diff($types, $translated)) {
            return;
        }
        // Bereiche einer Seite (Projekte, Leistungen, Referenzen, neueste Beitraege ...): Ist von dem
        // Typ noch nichts uebersetzt, zeigen sie die Eintraege der Hauptsprache. Leer hielte das Theme
        // sie fuer nicht eingerichtet und setzte seine Platzhalter ein ("Lorem ipsum").
        if (!$query->is_main_query() && !$query->is_search() && !$query->is_feed() && !djs_ml_has_translated_posts($types, djs_ml_current())) {
            return;
        }
    }
    $meta = (array) $query->get("meta_query");
    $meta[] = ["key" => "_djs_ml_on_" . djs_ml_current(), "value" => "1"];
    $query->set("meta_query", $meta);
});

// Die Suche einer Sprache sucht in den Uebersetzungen statt im Text der Hauptsprache.
add_filter("posts_search", function ($search, WP_Query $query) {
    global $wpdb;
    if (djs_ml_is_default() || (is_admin() && !wp_doing_ajax()) || !is_string($search) || $search === "" || !$query->is_search() || $query->get("djs_ml_all")) {
        return $search;
    }
    $terms = array_filter((array) ($query->get("search_terms") ?: [$query->get("s")]), static fn($term) => is_string($term) && $term !== "");
    if (!$terms) {
        return $search;
    }
    $key = DJS_ML_META_PREFIX . djs_ml_current();
    $parts = [];
    foreach ($terms as $term) {
        $parts[] = $wpdb->prepare(
            "EXISTS (SELECT 1 FROM {$wpdb->postmeta} djs_ml_s WHERE djs_ml_s.post_id = {$wpdb->posts}.ID AND djs_ml_s.meta_key = %s AND djs_ml_s.meta_value LIKE %s)",
            $key, "%" . $wpdb->esc_like($term) . "%"
        );
    }
    return " AND (" . implode(" AND ", $parts) . ") ";
}, 20, 2);

// Vorheriger und naechster Beitrag: nur, was es in der Sprache gibt.
function djs_ml_adjacent_where($where) {
    global $wpdb, $post;
    if (djs_ml_is_default() || !is_string($where) || !$post instanceof WP_Post || !djs_ml_is_translated_type($post->post_type)) {
        return $where;
    }
    return $where . $wpdb->prepare(
        " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} djs_ml_a WHERE djs_ml_a.post_id = p.ID AND djs_ml_a.meta_key = %s AND djs_ml_a.meta_value = '1')",
        "_djs_ml_on_" . djs_ml_current()
    );
}
add_filter("get_previous_post_where", "djs_ml_adjacent_where");
add_filter("get_next_post_where", "djs_ml_adjacent_where");
