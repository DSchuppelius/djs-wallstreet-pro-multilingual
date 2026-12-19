<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : translate.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Uebersetzungen von Hand pflegen: Toolbox > Uebersetzungen zeigt den Stand aller Tools, eine
// Seite je Tool und Sprache alle Texte des Inhalts. Von Hand geaenderte Eintraege werden gemerkt
// ("manual"), damit ein maschineller Lauf sie nicht ueberschreibt. Bereiche erhalten ihre
// Uebersetzung in der Maske des Bereichs.

const DJS_ML_TRANSLATE_PAGE = "djs-ml-translate";

// Wo das Plugin den Customizer nach seinen Textfeldern fragt (djs_ml_learn_customizer_fields), muessen
// dessen Klassen vor dem Theme da sein: Themes legen ihre eigenen Bedienelemente sonst nicht an.
if (in_array($_REQUEST["action"] ?? "", ["djs_ml_export", "djs_ml_import"], true) || (($_GET["page"] ?? "") === DJS_ML_TRANSLATE_PAGE && ($_GET["view"] ?? "") === "texts")) {
    foreach (["setting", "panel", "section", "control"] as $djs_ml_class) {
        require_once ABSPATH . WPINC . "/class-wp-customize-" . $djs_ml_class . ".php";
    }
    unset($djs_ml_class);
}

// Inhaltstyp der Seite aus der Anfrage; ohne gueltige Angabe der erste uebersetzte Typ.
function djs_ml_translate_type(): string {
    $types = djs_ml_post_types();
    $type = sanitize_key($_REQUEST["post_type"] ?? "post");
    return in_array($type, $types, true) ? $type : (string) ($types[0] ?? "post");
}

// $target: Nummer eines Beitrags oder "texts" fuer die Texte aus den Einstellungen. Die Seite
// haengt im Menue jedes uebersetzten Typs; $type waehlt, unter welchem sie erscheint.
function djs_ml_translate_url(string $lang, $target = 0, ?string $type = null): string {
    $type = $type ?? (is_int($target) && $target ? (string) get_post_type($target) : djs_ml_translate_type());
    return add_query_arg(array_filter(["post_type" => $type === "post" ? "" : $type, "page" => DJS_ML_TRANSLATE_PAGE, "lang" => $lang, "post" => is_int($target) ? $target : 0, "view" => is_string($target) ? $target : ""]), admin_url("edit.php"));
}

// Sprache der Seite aus der Anfrage; ohne Angabe die erste weitere Sprache.
function djs_ml_translate_lang(): string {
    $extra = djs_ml_extra_languages();
    $lang = sanitize_key($_REQUEST["lang"] ?? "");
    return isset($extra[$lang]) ? $lang : (string) array_key_first($extra);
}

// Angaben eines Beitrags neben dem Inhalt: [feld => [beschriftung, quelltext, hilfetext]].
// Titel, Adresse und Kurztext hat jeder Typ; weitere meldet ein Typ ueber den Filter djs_ml_post_fields.
function djs_ml_post_fields(WP_Post $post): array {
    return (array) apply_filters("djs_ml_post_fields", [
        "title" => [__("Title", DJS_ML_PLUGIN), $post->post_title, __("The translation needs a title to be shown on the site.", DJS_ML_PLUGIN)],
        "slug" => [__("Address", DJS_ML_PLUGIN), $post->post_name, __("Last part of the address of the translated page. Empty: as in the main language.", DJS_ML_PLUGIN)],
        "text" => [__("Summary", DJS_ML_PLUGIN), $post->post_excerpt, __("Short text for overviews and search engines.", DJS_ML_PLUGIN)],
    ], $post);
}

// Zustand fuer Anzeige und Filter: [kennung, beschriftung, klasse]
function djs_ml_coverage_state(int $done, int $total, bool $titled, bool $online): array {
    if (!$titled) {
        return $done ? ["title", __("title missing", DJS_ML_PLUGIN), "is-warn"] : ["none", __("not translated", DJS_ML_PLUGIN), ""];
    }
    if (!$online) {
        return ["waiting", __("waiting: incomplete", DJS_ML_PLUGIN), "is-warn"];
    }
    return $done >= $total ? ["done", __("online", DJS_ML_PLUGIN), "is-online"] : ["partial", __("online, texts open", DJS_ML_PLUGIN), "is-partial"];
}

function djs_ml_admin_bar(int $done, int $total): string {
    $percent = $total > 0 ? (int) floor(100 * min($done, $total) / $total) : 0;
    return sprintf('<span class="djs-ml-bar%s" role="img" aria-label="%d %%"><span style="width:%d%%"></span></span>', $total > 0 && $done >= $total ? " is-done" : "", $percent, $percent);
}

add_action("admin_enqueue_scripts", function (): void {
    if (($_GET["page"] ?? "") !== DJS_ML_TRANSLATE_PAGE) {
        return;
    }
    $main = dirname(__DIR__, 2) . "/multilingual.php";
    $version = (string) (DJS_Wallstreet_Pro_Multilingual::instance()->version());
    wp_enqueue_style("djs-ml-admin", plugins_url("assets/admin.css", $main), [], $version);
    wp_enqueue_script("djs-ml-admin", plugins_url("assets/admin.js", $main), [], $version, true);
});

// Unter dem Menue jedes uebersetzten Typs: Uebersetzungen
add_action("admin_menu", function (): void {
    if (!djs_ml_extra_languages()) {
        return;
    }
    foreach (djs_ml_post_types() as $type) {
        add_submenu_page(
            $type === "post" ? "edit.php" : "edit.php?post_type=" . $type,
            esc_html__("Translations", DJS_ML_PLUGIN),
            esc_html__("Translations", DJS_ML_PLUGIN),
            (string) (get_post_type_object($type)->cap->publish_posts ?? "publish_posts"),
            DJS_ML_TRANSLATE_PAGE,
            "djs_ml_translate_page"
        );
    }
}, 20);

function djs_ml_translate_row_actions(array $actions, WP_Post $post): array {
    if (djs_ml_is_translated_type($post->post_type) && djs_ml_may_translate($post)) {
        foreach (djs_ml_extra_languages() as $code => $language) {
            /* translators: %s: name of a language */
            $actions["djs_ml_" . $code] = sprintf('<a href="%s">%s</a>', esc_url(djs_ml_translate_url($code, $post->ID)), esc_html(sprintf(__("Translate (%s)", DJS_ML_PLUGIN), $language["name"])));
        }
    }
    return $actions;
}
add_filter("post_row_actions", "djs_ml_translate_row_actions", 10, 2);
add_filter("page_row_actions", "djs_ml_translate_row_actions", 10, 2);

add_action("admin_post_djs_ml_save", function (): void {
    $post_id = (int) ($_POST["post"] ?? 0);
    $lang = sanitize_key($_POST["lang"] ?? "");
    $post = $post_id ? get_post($post_id) : null;
    if (!$post || !djs_ml_is_translated_type($post->post_type) || !isset(djs_ml_extra_languages()[$lang]) || !djs_ml_may_translate($post)) {
        wp_die(esc_html__("You are not allowed to edit this translation.", DJS_ML_PLUGIN));
    }
    check_admin_referer("djs_ml_save_" . $post_id . "_" . $lang);
    $old = djs_ml_translation_raw($post_id, $lang);
    $manual = (array) $old["manual"];

    // Alle Texte kommen als ein JSON-Feld - Tools mit ueber 1000 Texten sprengen sonst max_input_vars.
    $strings = json_decode(wp_unslash((string) ($_POST["strings"] ?? "{}")), true);
    $strings = is_array($strings) ? array_map("strval", $strings) : (array) $old["strings"];
    foreach ($strings as $source => $text) {
        if ($text !== (string) ($old["strings"][$source] ?? "")) {
            $manual[$source] = true;
        }
    }
    // Ohne unfiltered_html: geaenderte Uebersetzungen an Stellen, die der Uebersetzer nicht maskiert, filtern.
    $trusted = djs_ml_user_trusted();
    if (!$trusted) {
        $strings = djs_ml_untrusted_strings($strings, (array) $old["strings"], djs_ml_post_candidates($post));
    }
    $data = ["strings" => $strings];
    foreach (["title", "slug", "menu_title", "text", "keywords"] as $key) {
        // Felder, die der Typ nicht fuehrt, sendet das Formular nicht - sie bleiben, wie sie sind.
        $data[$key] = isset($_POST[$key]) ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : (string) $old[$key];
        if ($data[$key] !== (string) $old[$key]) {
            $manual["@" . $key] = true;
        }
    }
    // Sonderersetzungen greifen in die Scripts ein: aendern nur mit unfiltered_html, sonst bleiben sie.
    $code = trim(wp_unslash((string) ($_POST["code"] ?? "")));
    $decoded = $code === "" ? [] : json_decode($code, true);
    [$data["code"], $denied] = djs_ml_code_for_user(is_array($decoded) ? $decoded : (array) $old["code"], (array) $old["code"], $trusted);
    $data["manual"] = $manual;
    djs_ml_save_translation($post_id, $lang, $data);

    wp_safe_redirect(add_query_arg(["saved" => 1, "code_error" => is_array($decoded) ? null : 1, "code_denied" => $denied ? 1 : null], djs_ml_translate_url($lang, $post_id)));
    exit;
});

function djs_ml_translate_page(): void {
    $lang = djs_ml_translate_lang();
    $post = get_post((int) ($_GET["post"] ?? 0));
    echo '<div class="wrap djs-ml">';
    if (($_GET["view"] ?? "") === "texts" && current_user_can("manage_options")) {
        djs_ml_translate_page_texts($lang);
    } elseif ($post && djs_ml_is_translated_type($post->post_type)) {
        if (!djs_ml_may_translate($post)) {
            wp_die(esc_html__("You are not allowed to edit this translation.", DJS_ML_PLUGIN));
        }
        djs_ml_translate_page_tool($post, $lang);
    } else {
        djs_ml_translate_page_list($lang);
    }
    echo '</div>';
}

// Reiter je Sprache - nur wenn die Seite mehr als eine weitere Sprache fuehrt.
function djs_ml_translate_language_tabs(string $lang, $target = 0): void {
    $extra = djs_ml_extra_languages();
    if (count($extra) < 2) {
        return;
    }
    echo '<nav class="nav-tab-wrapper">';
    foreach ($extra as $code => $language) {
        printf('<a class="nav-tab%s" href="%s">%s</a>', $code === $lang ? " nav-tab-active" : "", esc_url(djs_ml_translate_url($code, $target)), esc_html($language["name"]));
    }
    echo '</nav>';
}

// Zeile mit Wegen: zurueck zur Uebersicht, weitere Verweise.
function djs_ml_translate_nav(string $lang, array $links = []): void {
    array_unshift($links, sprintf('<a href="%s">← %s</a>', esc_url(djs_ml_translate_url($lang)), esc_html__("Overview", DJS_ML_PLUGIN)));
    echo '<p class="djs-ml__nav">' . implode(" &nbsp;·&nbsp; ", $links) . '</p>';
}

// Numerierte Marken (<1>...</1>) im Quelltext hervorheben.
function djs_ml_source_html(string $source): string {
    return (string) preg_replace('~&lt;/?\d+&gt;~', '<span class="djs-ml-mark">$0</span>', esc_html($source));
}

// ---------- Uebersicht ----------

function djs_ml_translate_page_list(string $lang): void {
    $languages = djs_ml_languages();
    $admin = current_user_can("manage_options");
    $type = djs_ml_translate_type();
    $object = get_post_type_object($type);
    /* translators: %s: name of a content type, e.g. "Pages" */
    echo '<h1>' . esc_html(sprintf(__("Translations: %s", DJS_ML_PLUGIN), $object->labels->name ?? $type)) . '</h1>';
    $types = djs_ml_post_types();
    if (count($types) > 1) {
        echo '<ul class="subsubsub" style="float:none;margin:0 0 0.5rem">';
        foreach ($types as $n => $name) {
            printf('<li><a href="%s"%s>%s</a>%s</li>', esc_url(djs_ml_translate_url($lang, 0, $name)), $name === $type ? ' class="current" aria-current="page"' : "",
                esc_html(get_post_type_object($name)->labels->name ?? $name), $n < count($types) - 1 ? " |" : "");
        }
        echo '</ul>';
    }
    djs_ml_translate_language_tabs($lang);
    if ($admin) {
        djs_ml_translate_import_notice();
    }

    $posts = get_posts(["post_type" => $type, "post_status" => ["publish", "future", "draft", "pending", "private"], "posts_per_page" => -1, "orderby" => "title", "order" => "ASC", "djs_ml_all" => true]);
    $rows = [];
    $sum = ["posts" => 0, "online" => 0, "done" => 0, "total" => 0];
    foreach ($posts as $post) {
        if (!djs_ml_may_translate($post)) {
            continue;
        }
        [$done, $total, $titled] = djs_ml_coverage($post, $lang);
        $online = djs_ml_translation($post->ID, $lang) !== null;
        $rows[] = [$post, $done, $total, $titled, $online];
        $sum["posts"]++;
        $sum["online"] += $online ? 1 : 0;
        $sum["done"] += min($done, $total);
        $sum["total"] += $total;
    }

    // Kennzahlen
    $taxonomies = array_values(array_filter(get_object_taxonomies($type), static fn($name) => in_array($name, djs_ml_taxonomies(), true)));
    $terms = $taxonomies ? get_terms(["taxonomy" => $taxonomies, "hide_empty" => false]) : [];
    $terms = is_array($terms) ? $terms : [];
    $terms_done = count(array_filter($terms, static fn($term) => djs_ml_term_translation($term->term_id, $lang) !== null));
    $texts_total = 0;
    $texts_done = 0;
    foreach (djs_ml_option_texts() as $group) {
        $option = $group["option"];
        $have = djs_ml_option_translations($lang, $option);
        foreach (array_keys(djs_ml_option_group_fields($group)) as $key) {
            if (djs_ml_option_source($option, (string) $key) !== "") {
                $texts_total++;
                $texts_done += ($have[$key] ?? "") !== "" ? 1 : 0;
            }
        }
    }
    $strings = djs_ml_frame_strings($lang);
    foreach (djs_ml_frame_sources() as $group) {
        $texts_total += count($group["texts"]);
        $texts_done += count(array_intersect_key($group["texts"], $strings));
    }
    $card = static function (string $label, int $done, int $total, array $links = []): void {
        $html = "";
        foreach ($links as $url => $text) {
            $html .= sprintf('<a class="djs-ml-card__link" href="%s">%s →</a>', esc_url($url), esc_html($text));
        }
        /* translators: 1: number of translated items, 2: number of all items */
        printf('<div class="djs-ml-card"><span class="djs-ml-card__label">%s</span><span class="djs-ml-card__value">%s</span>%s%s</div>',
            esc_html($label), wp_kses(sprintf(__('%1$d <small>of %2$d</small>', DJS_ML_PLUGIN), $done, $total), ["small" => []]), djs_ml_admin_bar($done, $total), $html);
    };
    echo '<div class="djs-ml-cards">';
    /* translators: 1: name of a content type, 2: name of a language */
    $card(sprintf(__('%1$s online in %2$s', DJS_ML_PLUGIN), $object->labels->name ?? $type, $languages[$lang]["name"]), $sum["online"], $sum["posts"]);
    $card(__("Texts of the content", DJS_ML_PLUGIN), $sum["done"], $sum["total"]);
    if ($taxonomies) {
        $links = [];
        foreach ($taxonomies as $taxonomy) {
            if (current_user_can(get_taxonomy($taxonomy)->cap->manage_terms)) {
                $links[add_query_arg(["taxonomy" => $taxonomy, "post_type" => $type], admin_url("edit-tags.php"))] = (string) get_taxonomy($taxonomy)->labels->name;
            }
        }
        $card(__("Categories and terms", DJS_ML_PLUGIN), $terms_done, count($terms), $links);
    }
    if (djs_ml_option_texts()) {
        $card(__("Settings, menus and widgets", DJS_ML_PLUGIN), $texts_done, $texts_total, $admin ? [djs_ml_translate_url($lang, "texts") => __("Translate", DJS_ML_PLUGIN)] : []);
    }
    echo '</div>';

    if ($admin) {
        djs_ml_translate_exchange_box($lang);
    }

    echo '<div class="djs-ml-toolbar">';
    printf('<input type="search" id="djs-ml-list-search" class="regular-text" placeholder="%s" aria-label="%s">', esc_attr__("Search …", DJS_ML_PLUGIN), esc_attr__("Search …", DJS_ML_PLUGIN));
    printf('<select id="djs-ml-list-state" aria-label="%s"><option value="">%s</option>', esc_attr__("State", DJS_ML_PLUGIN), esc_html__("All states", DJS_ML_PLUGIN));
    foreach ([[0, 0, false, false], [1, 2, false, false], [1, 2, true, false], [1, 2, true, true], [2, 2, true, true]] as $sample) {
        [$id, $label] = djs_ml_coverage_state(...$sample);
        printf('<option value="%s">%s</option>', esc_attr($id), esc_html($label));
    }
    /* translators: 1: number of entries shown, 2: number of all entries; keep %1 and %2 as they are */
    printf('</select><span class="djs-ml-toolbar__count" id="djs-ml-list-count" data-label="%s"></span></div>', esc_attr__("%1 of %2 entries", DJS_ML_PLUGIN));

    printf('<table class="widefat striped djs-ml-table djs-ml-table--list"><thead><tr><th>%s</th><th>%s</th><th style="width:16rem">%s</th><th style="width:11rem">%s</th></tr></thead><tbody>',
        esc_html($object->labels->singular_name ?? $type), esc_html(sprintf(/* translators: %s: name of a language */ __("Title (%s)", DJS_ML_PLUGIN), $languages[$lang]["name"])), esc_html__("Texts", DJS_ML_PLUGIN), esc_html__("State", DJS_ML_PLUGIN));
    foreach ($rows as [$post, $done, $total, $titled, $online]) {
        $raw = djs_ml_translation_raw($post->ID, $lang);
        [$state, $label, $class] = djs_ml_coverage_state($done, $total, $titled, $online);
        $actions = [
            sprintf('<a href="%s">%s</a>', esc_url(djs_ml_translate_url($lang, $post->ID)), esc_html__("Translate", DJS_ML_PLUGIN)),
            sprintf('<a href="%s">%s</a>', esc_url((string) get_edit_post_link($post->ID)), esc_html__("Edit", DJS_ML_PLUGIN)),
        ];
        if ($online && $post->post_status === "publish") {
            $actions[] = sprintf('<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url(djs_ml_post_url($post, $lang)), esc_html__("View translation", DJS_ML_PLUGIN));
        }
        printf('<tr data-state="%s" data-text="%s"><td class="column-title"><strong><a class="row-title" href="%s">%s</a>%s</strong><div class="row-actions visible">%s</div></td><td>%s</td><td><span class="djs-ml-progress">%s<span>%d / %d</span></span></td><td><span class="djs-ml-badge %s">%s</span></td></tr>',
            esc_attr($state), esc_attr(mb_strtolower($post->post_title . " " . $raw["title"])), esc_url(djs_ml_translate_url($lang, $post->ID)), esc_html($post->post_title !== "" ? $post->post_title : "#" . $post->ID),
            $post->post_status !== "publish" ? ' <span class="post-state">— ' . esc_html((string) (get_post_status_object($post->post_status)->label ?? $post->post_status)) . '</span>' : "",
            implode(" | ", $actions), $raw["title"] !== "" ? esc_html($raw["title"]) : '<span class="djs-ml-empty">–</span>', djs_ml_admin_bar($done, $total), $done, $total, esc_attr($class), esc_html($label));
    }
    if (!$rows) {
        echo '<tr><td colspan="4">' . esc_html__("Nothing found.", DJS_ML_PLUGIN) . '</td></tr>';
    }
    echo '</tbody></table>';
}

// ---------- Ein Tool ----------

function djs_ml_translate_page_tool(WP_Post $post, string $lang): void {
    $languages = djs_ml_languages();
    $from = $languages[djs_ml_default()]["name"];
    $to = $languages[$lang]["name"];
    $tr = djs_ml_translation_raw($post->ID, $lang);
    $candidates = djs_ml_post_candidates($post);
    $stale = array_diff_key((array) $tr["strings"], $candidates);
    [$done, $total, $titled] = djs_ml_coverage($post, $lang);
    $online = djs_ml_translation($post->ID, $lang) !== null;
    [, $state_label, $state_class] = djs_ml_coverage_state($done, $total, $titled, $online);

    /* translators: %s: title of a tool */
    printf('<h1>%s <span class="djs-ml-badge %s">%s</span></h1>', esc_html(sprintf(__("Translate: %s", DJS_ML_PLUGIN), $post->post_title)), esc_attr($state_class), esc_html($state_label));
    $links = [sprintf('<a href="%s">%s</a>', esc_url((string) get_edit_post_link($post->ID)), esc_html__("Edit", DJS_ML_PLUGIN))];
    if ($post->post_status === "publish") {
        $links[] = sprintf('<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url((string) djs_ml_neutral(static fn() => get_permalink($post))), esc_html(sprintf(/* translators: %s: name of a language */ __("View (%s)", DJS_ML_PLUGIN), $from)));
        if ($online) {
            $links[] = sprintf('<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url(djs_ml_post_url($post, $lang)), esc_html(sprintf(__("View (%s)", DJS_ML_PLUGIN), $to)));
        }
    }
    djs_ml_translate_nav($lang, $links);
    djs_ml_translate_language_tabs($lang, $post->ID);
    if (!empty($_GET["saved"])) {
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__("Translation saved.", DJS_ML_PLUGIN) . '</p></div>';
    }
    if (!empty($_GET["code_error"])) {
        echo '<div class="notice notice-error"><p>' . esc_html__("The script replacements are not valid JSON and were not saved.", DJS_ML_PLUGIN) . '</p></div>';
    }
    if (!empty($_GET["code_denied"])) {
        echo '<div class="notice notice-error"><p>' . esc_html__("The script replacements were not changed: only users who may use unfiltered HTML can change them.", DJS_ML_PLUGIN) . '</p></div>';
    }

    echo '<form method="post" action="' . esc_url(admin_url("admin-post.php")) . '" id="djs-ml-form">';
    wp_nonce_field("djs_ml_save_" . $post->ID . "_" . $lang);
    printf('<input type="hidden" name="action" value="djs_ml_save"><input type="hidden" name="post" value="%d"><input type="hidden" name="lang" value="%s"><input type="hidden" name="strings" id="djs-ml-strings" value="">', $post->ID, esc_attr($lang));

    // Angaben: Deutsch | Uebersetzung
    $rows = djs_ml_post_fields($post);
    if (djs_ml_complete_only($post->post_type)) {
        echo '<div class="notice notice-info inline"><p>' . esc_html__("For this content type a translation goes online only when it has a title and every text of the content is translated.", DJS_ML_PLUGIN) . '</p></div>';
    }
    printf('<div class="djs-ml-box"><h2>%s</h2><div class="djs-ml-box__body"><table class="djs-ml-pairs"><thead><tr><th></th><th>%s</th><th>%s</th></tr></thead><tbody>', esc_html__("Details", DJS_ML_PLUGIN), esc_html($from), esc_html($to));
    foreach ($rows as $key => [$label, $source, $help]) {
        printf('<tr><th scope="row"><label for="djs-ml-%1$s">%2$s</label></th><td class="djs-ml-source">%3$s</td><td><input type="text" id="djs-ml-%1$s" name="%1$s" value="%4$s">%5$s</td></tr>',
            esc_attr($key), esc_html($label), $source !== "" ? esc_html($source) : '<span class="djs-ml-empty">–</span>', esc_attr((string) $tr[$key]),
            $help !== "" ? '<p class="description">' . esc_html($help) . '</p>' : "");
    }
    echo '</tbody></table></div></div>';

    // Texte des Inhalts
    printf('<div class="djs-ml-box"><h2>%s</h2><div class="djs-ml-box__body"><p class="description">%s</p>', esc_html__("Texts of the content", DJS_ML_PLUGIN),
        esc_html__("An empty field keeps the text of the main language. Texts from a script: translate only what visitors read, and leave names of settings or states empty. Numbered marks such as <1>…</1> stand for formatting or a link inside a sentence: keep each of them once, around the matching words.", DJS_ML_PLUGIN));
    printf('<div class="djs-ml-toolbar"><label><input type="checkbox" id="djs-ml-only-open"> %s</label><input type="search" id="djs-ml-filter" placeholder="%s" aria-label="%s" class="regular-text"></div>',
        esc_html__("Show open texts only", DJS_ML_PLUGIN), esc_attr__("Filter texts …", DJS_ML_PLUGIN), esc_attr__("Filter texts …", DJS_ML_PLUGIN));
    printf('<table class="widefat striped djs-ml-table djs-ml-table--strings"><thead><tr><th style="width:42%%">%s</th><th>%s</th><th style="width:9rem">%s</th></tr></thead><tbody>',
        esc_html($from), esc_html($to), esc_html__("Found in", DJS_ML_PLUGIN));
    $where_labels = ["html" => __("text", DJS_ML_PLUGIN), "attr" => __("attribute", DJS_ML_PLUGIN), "js" => __("script", DJS_ML_PLUGIN), "meta" => __("field", DJS_ML_PLUGIN), "plain" => __("field", DJS_ML_PLUGIN), "shortcode" => __("shortcode", DJS_ML_PLUGIN), "image" => __("image", DJS_ML_PLUGIN)];
    $row = static function (string $source, string $value, string $badges, string $class): void {
        $lines = max(1, min(6, (int) ceil(mb_strlen($source) / 60)));
        // Leerzeichen am Rand sind im Script von Bedeutung - sichtbar machen.
        $shown = (string) preg_replace('~^ | $~u', "␣", $source);
        printf('<tr class="%s"><td class="djs-ml-source djs-ml-source--mono">%s</td><td><textarea rows="%d" data-source="%s" aria-label="%s">%s</textarea></td><td><span class="djs-ml-where">%s</span></td></tr>',
            esc_attr($class), djs_ml_source_html($shown), $lines, esc_attr($source), esc_attr($source), esc_textarea($value), $badges);
    };
    $broken = 0;
    // Texte, die das Script vergleicht: was beim Uebersetzen zu beachten ist (DJS_ML_Translator::check_hints)
    $hints = DJS_ML_Translator::check_hints((string) $post->post_content, $candidates);
    $hint_labels = [
        "keep" => __("The script also uses this text where the translation does not reach (code, an attribute, a template, data) or in a technical place. Leave it in the main language, or adapt these places with a script replacement:", DJS_ML_PLUGIN),
        "match" => __("The script compares this text and may take it from longer texts. Its translation has to appear in their translation the same way:", DJS_ML_PLUGIN),
        "free" => __("The script compares this text, but only as a whole string, which is translated everywhere alike. It can be translated; check the tool afterwards.", DJS_ML_PLUGIN),
        "" => __("The script compares this text or uses it as a key. Check the tool after translating it.", DJS_ML_PLUGIN),
    ];
    foreach ($candidates as $source => $info) {
        $source = (string) $source;
        $value = (string) ($tr["strings"][$source] ?? "");
        $class = $value === "" ? "is-open" : "";
        $badges = esc_html(implode(", ", array_map(static fn($w) => $where_labels[$w] ?? $w, $info["where"])));
        if (array_intersect(["meta", "plain"], $info["where"]) && $info["context"] !== "") {
            $badges .= ' <code>' . esc_html($info["context"]) . '</code>';
        }
        if ($info["check"]) {
            $hint = $hints[$source] ?? ["hint" => "", "related" => []];
            $badges .= ' <span class="dashicons dashicons-warning djs-ml-check is-' . esc_attr($hint["hint"] ?: "unknown") . '" title="'
                . esc_attr(implode("\n", array_merge([$hint_labels[$hint["hint"]] ?? $hint_labels[""]], $hint["related"]))) . '"></span>';
        }
        if ($value !== "" && !DJS_ML_Translator::placeholders_match($source, $value)) {
            $badges .= ' <span class="djs-ml-badge is-error" title="' . esc_attr__("The numbered marks do not match the source - this translation is not used.", DJS_ML_PLUGIN) . '">' . esc_html__("marks", DJS_ML_PLUGIN) . '</span>';
            $class = "is-broken";
            $broken++;
        }
        if (!empty($tr["manual"][$source])) {
            $badges .= ' <span class="dashicons dashicons-edit" title="' . esc_attr__("Edited by hand - machine translation leaves it alone.", DJS_ML_PLUGIN) . '"></span>';
        }
        $row($source, $value, $badges, $class);
    }
    foreach ($stale as $source => $value) {
        $row((string) $source, (string) $value, esc_html__("no longer in the content", DJS_ML_PLUGIN), "is-stale");
    }
    if (!$candidates && !$stale) {
        echo '<tr><td colspan="3">' . esc_html__("The content holds no text to translate.", DJS_ML_PLUGIN) . '</td></tr>';
    }
    echo '</tbody></table>';
    if ($broken) {
        /* translators: %d: number of translations */
        echo '<div class="notice notice-error inline"><p>' . esc_html(sprintf(__("Translations that are not used because their numbered marks do not match the source: %d", DJS_ML_PLUGIN), $broken)) . '</p></div>';
    }
    echo '</div></div>';

    // Ersetzungen, die nichts mehr treffen (das Script wurde geaendert)
    $unused = DJS_ML_Translator::unused_code((string) $post->post_content, (array) $tr["code"]);
    $unused_note = "";
    if ($unused) {
        $unused_note = '<div class="notice notice-warning inline"><p>' . esc_html__("These replacements find their source code in no script of the content and have no effect - the script has probably been changed. Adapt or remove them:", DJS_ML_PLUGIN) . '</p><ul class="djs-ml-unused">'
            . implode("", array_map(static fn($source) => "<li><code>" . esc_html($source) . "</code></li>", $unused)) . '</ul></div>';
    }
    // Ohne unfiltered_html nur zum Lesen: Das Formular schickt den Inhalt unveraendert zurueck.
    $readonly = djs_ml_user_trusted() ? "" : '<p class="description">' . esc_html__("Only users who may use unfiltered HTML can change script replacements.", DJS_ML_PLUGIN) . '</p>';
    printf('<details class="djs-ml-box"%s><summary>%s</summary><div class="djs-ml-box__body"><p class="description">%s</p>%s%s<textarea name="code" rows="6" class="large-text code" spellcheck="false"%s>%s</textarea></div></details>',
        $tr["code"] || !empty($_GET["code_error"]) || !empty($_GET["code_denied"]) ? " open" : "",
        /* translators: %d: number of script replacements */
        $unused ? esc_html(sprintf(__("Script replacements (%d without effect)", DJS_ML_PLUGIN), count($unused))) : esc_html__("Script replacements", DJS_ML_PLUGIN),
        esc_html__('For the rare places where a script does not hold a visible text as a plain string: a pattern over labels or an ending appended in code. JSON object {"source code": "replacement"}, applied to the scripts before the dictionary.', DJS_ML_PLUGIN),
        $unused_note,
        $readonly,
        $readonly !== "" ? " readonly" : "",
        esc_textarea($tr["code"] ? (string) wp_json_encode($tr["code"], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ""));

    echo '<div class="djs-ml-savebar">';
    submit_button(__("Save translation", DJS_ML_PLUGIN), "primary", "submit", false);
    /* translators: 1: number of texts without translation, 2: number of all texts; keep %1 and %2 as they are */
    printf('<span class="djs-ml-savebar__state" id="djs-ml-state" data-label="%s"></span></div></form>', esc_attr__("%1 of %2 texts open", DJS_ML_PLUGIN));
}

// ---------- Export und Import ----------

function djs_ml_translate_import_notice(): void {
    $result = get_transient("djs_ml_import_" . get_current_user_id());
    if (!is_array($result) || empty($_GET["imported"])) {
        return;
    }
    delete_transient("djs_ml_import_" . get_current_user_id());
    if (!empty($result["error"])) {
        echo '<div class="notice notice-error"><p>' . esc_html__("The file could not be read: it is not valid JSON.", DJS_ML_PLUGIN) . '</p></div>';
        return;
    }
    /* translators: 1: number of tools, 2: number of texts, 3: number of areas, 4: number of texts from the settings */
    $message = sprintf(__('Imported: %1$d tools with %2$d texts, %3$d areas, %4$d texts from the settings.', DJS_ML_PLUGIN), $result["tools"], $result["strings"], $result["areas"], $result["texts"]);
    if ($result["broken"]) {
        /* translators: %d: number of texts */
        $message .= " " . sprintf(__("Skipped because the numbered marks do not match the source: %d.", DJS_ML_PLUGIN), $result["broken"]);
    }
    if (!empty($result["denied"])) {
        /* translators: %d: number of entries */
        $message .= " " . sprintf(__("Not taken over because your role may not change them (script replacements, texts of fields that need unfiltered HTML): %d.", DJS_ML_PLUGIN), $result["denied"]);
    }
    if ($result["missing"]) {
        /* translators: %s: list of addresses */
        $message .= " " . sprintf(__("Not found on this site: %s.", DJS_ML_PLUGIN), implode(", ", array_slice($result["missing"], 0, 20)) . (count($result["missing"]) > 20 ? " …" : ""));
    }
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($message) . '</p></div>';
}

function djs_ml_translate_exchange_box(string $lang): void {
    echo '<details class="djs-ml-box"><summary>' . esc_html__("Export and import", DJS_ML_PLUGIN) . '</summary><div class="djs-ml-box__body">';
    echo '<p class="description">' . esc_html__("The export holds everything that can be translated on this site as one JSON file: the texts of all published tools, the areas and the texts from the settings. Fill in the fields \"tr\" and import the file again. Entries edited by hand are kept; names of areas and texts from the settings are only filled where nothing is set yet.", DJS_ML_PLUGIN) . '</p>';
    echo '<div class="djs-ml-exchange"><div><h3>' . esc_html__("Export", DJS_ML_PLUGIN) . '</h3><form method="post" action="' . esc_url(admin_url("admin-post.php")) . '">';
    wp_nonce_field("djs_ml_export_" . $lang);
    printf('<input type="hidden" name="action" value="djs_ml_export"><input type="hidden" name="lang" value="%s"><label><input type="checkbox" name="open_only" value="1" checked> %s</label>', esc_attr($lang), esc_html__("open texts only", DJS_ML_PLUGIN));
    submit_button(__("Download file", DJS_ML_PLUGIN), "secondary", "submit", false);
    echo '</form></div><div><h3>' . esc_html__("Import", DJS_ML_PLUGIN) . '</h3><form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url("admin-post.php")) . '">';
    wp_nonce_field("djs_ml_import_" . $lang);
    printf('<input type="hidden" name="action" value="djs_ml_import"><input type="hidden" name="lang" value="%s"><input type="file" name="file" accept=".json,application/json" required>', esc_attr($lang));
    submit_button(__("Import file", DJS_ML_PLUGIN), "secondary", "submit", false);
    /* translators: %s: file size, e.g. "64 MB" */
    printf('<span class="description">%s</span>', esc_html(sprintf(__("Largest file this server accepts: %s.", DJS_ML_PLUGIN), size_format(wp_max_upload_size()))));
    echo '</form></div></div></div></details>';
}

function djs_ml_exchange_lang(string $action): string {
    $lang = sanitize_key($_POST["lang"] ?? "");
    if (!isset(djs_ml_extra_languages()[$lang]) || !current_user_can("manage_options")) {
        wp_die(esc_html__("You are not allowed to edit this translation.", DJS_ML_PLUGIN));
    }
    check_admin_referer($action . "_" . $lang);
    return $lang;
}

add_action("admin_post_djs_ml_export", function (): void {
    $lang = djs_ml_exchange_lang("djs_ml_export");
    wp_raise_memory_limit("admin");
    $json = wp_json_encode(djs_ml_export($lang, !empty($_POST["open_only"])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    nocache_headers();
    header("Content-Type: application/json; charset=utf-8");
    header('Content-Disposition: attachment; filename="' . sanitize_file_name(wp_parse_url(home_url(), PHP_URL_HOST) . "-" . $lang . "-" . gmdate("Ymd-Hi") . ".json") . '"');
    echo $json;
    exit;
});

add_action("admin_post_djs_ml_import", function (): void {
    $lang = djs_ml_exchange_lang("djs_ml_import");
    wp_raise_memory_limit("admin");
    $file = $_FILES["file"]["tmp_name"] ?? "";
    $data = is_string($file) && is_uploaded_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    set_transient("djs_ml_import_" . get_current_user_id(), is_array($data) ? djs_ml_import($lang, $data) : ["error" => true], 300);
    wp_safe_redirect(add_query_arg("imported", 1, djs_ml_translate_url($lang)));
    exit;
});

// ---------- Texte aus Einstellungen ----------

function djs_ml_translate_page_texts(string $lang): void {
    djs_ml_learn_customizer_fields();
    $languages = djs_ml_languages();
    echo '<h1>' . esc_html__("Settings, menus and widgets", DJS_ML_PLUGIN) . '</h1>';
    djs_ml_translate_nav($lang);
    djs_ml_translate_language_tabs($lang, "texts");
    if (!empty($_GET["saved"])) {
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__("Translation saved.", DJS_ML_PLUGIN) . '</p></div>';
    }
    if (!djs_ml_customizer_fields() && current_user_can("customize")) {
        printf('<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
            esc_html__("Site title, tagline and the texts of theme and plugins from the Customizer appear here once the Customizer has been opened: only then the plugin learns which of its fields hold text.", DJS_ML_PLUGIN),
            esc_url(admin_url("customize.php")), esc_html__("Open the Customizer", DJS_ML_PLUGIN));
    }
    echo '<p class="description">' . esc_html__("An empty field keeps the text of the main language. Fields that are empty in the settings show the default text of the plugin, which follows the language by itself.", DJS_ML_PLUGIN) . '</p>';
    echo '<form method="post" action="' . esc_url(admin_url("admin-post.php")) . '">';
    wp_nonce_field("djs_ml_save_texts_" . $lang);
    printf('<input type="hidden" name="action" value="djs_ml_save_texts"><input type="hidden" name="lang" value="%s">', esc_attr($lang));
    // Optionen mit gleichem Titel bilden einen Kasten (Titel und Untertitel der Website, Texte des Cookie-Hinweises).
    $boxes = [];
    foreach (djs_ml_option_texts() as $group) {
        $option = $group["option"];
        foreach (djs_ml_option_group_fields($group) as $key => $field) {
            $boxes[(string) $group["title"]][] = [$option, (string) $key, $field];
        }
    }
    foreach ($boxes as $title => $rows) {
        printf('<div class="djs-ml-box"><h2>%s</h2><div class="djs-ml-box__body"><table class="djs-ml-pairs"><thead><tr><th></th><th>%s</th><th>%s</th></tr></thead><tbody>',
            esc_html($title), esc_html($languages[djs_ml_default()]["name"]), esc_html($languages[$lang]["name"]));
        foreach ($rows as [$option, $key, $field]) {
            $id = "djs-ml-" . sanitize_html_class($option . "-" . $key);
            $name = sprintf("texts[%s][%s]", $option, $key);
            $value = (string) (djs_ml_option_translations($lang, $option)[$key] ?? "");
            $original = djs_ml_option_source($option, $key);
            printf('<tr><th scope="row"><label for="%s">%s</label></th><td class="djs-ml-source">%s</td><td>', esc_attr($id), esc_html($field[0]),
                $original !== "" ? esc_html($original) : '<span class="djs-ml-empty">' . esc_html__("empty (default text)", DJS_ML_PLUGIN) . '</span>');
            if (($field[1] ?? "text") === "textarea") {
                printf('<textarea rows="3" id="%s" name="%s">%s</textarea>', esc_attr($id), esc_attr($name), esc_textarea($value));
            } else {
                printf('<input type="text" id="%s" name="%s" value="%s">', esc_attr($id), esc_attr($name), esc_attr($value));
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }
    // Menues und Widgets: ein Woerterbuch fuer beide
    $strings = djs_ml_frame_strings($lang);
    $n = 0;
    foreach (djs_ml_frame_sources() as $group) {
        printf('<div class="djs-ml-box"><h2>%s</h2><div class="djs-ml-box__body"><table class="djs-ml-pairs"><thead><tr><th></th><th>%s</th><th>%s</th></tr></thead><tbody>',
            esc_html($group["title"]), esc_html($languages[djs_ml_default()]["name"]), esc_html($languages[$lang]["name"]));
        foreach ($group["texts"] as $source => $where) {
            $source = (string) $source;
            $id = "djs-ml-string-" . $n;
            $value = (string) ($strings[$source] ?? "");
            printf('<tr><th scope="row"><label for="%s">%s</label></th><td class="djs-ml-source">%s</td><td><input type="hidden" name="strings[%d][source]" value="%s">',
                esc_attr($id), esc_html($where), djs_ml_source_html($source), $n, esc_attr($source));
            if (strlen($source) > 70 || strpos($source, "<") !== false) {
                printf('<textarea rows="3" id="%s" name="strings[%d][tr]">%s</textarea>', esc_attr($id), $n, esc_textarea($value));
            } else {
                printf('<input type="text" id="%s" name="strings[%d][tr]" value="%s">', esc_attr($id), $n, esc_attr($value));
            }
            echo '</td></tr>';
            $n++;
        }
        echo '</tbody></table></div></div>';
    }
    echo '<div class="djs-ml-savebar">';
    submit_button(__("Save translation", DJS_ML_PLUGIN), "primary", "submit", false);
    echo '</div></form>';
}

add_action("admin_post_djs_ml_save_texts", function (): void {
    $lang = sanitize_key($_POST["lang"] ?? "");
    if (!isset(djs_ml_extra_languages()[$lang]) || !current_user_can("manage_options")) {
        wp_die(esc_html__("You are not allowed to edit this translation.", DJS_ML_PLUGIN));
    }
    check_admin_referer("djs_ml_save_texts_" . $lang);
    djs_ml_save_option_translations($lang, isset($_POST["texts"]) && is_array($_POST["texts"]) ? wp_unslash($_POST["texts"]) : []);
    $strings = djs_ml_frame_strings($lang);
    foreach (isset($_POST["strings"]) && is_array($_POST["strings"]) ? wp_unslash($_POST["strings"]) : [] as $row) {
        $source = is_array($row) ? (string) ($row["source"] ?? "") : "";
        $text = is_array($row) ? trim((string) ($row["tr"] ?? "")) : "";
        if ($source === "") {
            continue;
        }
        if ($text === "") {
            unset($strings[$source]);
        } else {
            $strings[$source] = $text;
        }
    }
    djs_ml_save_frame_strings($lang, $strings);
    wp_safe_redirect(add_query_arg("saved", 1, djs_ml_translate_url($lang, "texts")));
    exit;
});

// ---------- Begriffe (Kategorien, Schlagwoerter, Bereiche ...) ----------

function djs_ml_term_fields(WP_Term $term): void {
    foreach (djs_ml_extra_languages() as $code => $language) {
        $tr = djs_ml_term_translation($term->term_id, $code) ?? ["name" => "", "desc" => ""];
        printf('<tr class="form-field"><th scope="row"><label for="djs-ml-name-%1$s">%2$s</label></th><td><input type="text" id="djs-ml-name-%1$s" name="djs_ml[%1$s][name]" value="%3$s"><p class="description">%4$s</p></td></tr>',
            esc_attr($code), esc_html(sprintf(/* translators: %s: name of a language */ __("Name (%s)", DJS_ML_PLUGIN), $language["name"])), esc_attr($tr["name"]),
            esc_html__("Empty: the name stays as it is in this language.", DJS_ML_PLUGIN));
        printf('<tr class="form-field"><th scope="row"><label for="djs-ml-desc-%1$s">%2$s</label></th><td><textarea id="djs-ml-desc-%1$s" name="djs_ml[%1$s][desc]" rows="3">%3$s</textarea></td></tr>',
            esc_attr($code), esc_html(sprintf(/* translators: %s: name of a language */ __("Description (%s)", DJS_ML_PLUGIN), $language["name"])), esc_textarea($tr["desc"]));
    }
    wp_nonce_field("djs_ml_term_" . $term->term_id, "djs_ml_term_nonce");
}

function djs_ml_term_save(int $term_id): void {
    if (!isset($_POST["djs_ml"], $_POST["djs_ml_term_nonce"]) || !wp_verify_nonce(sanitize_key($_POST["djs_ml_term_nonce"]), "djs_ml_term_" . $term_id) || !current_user_can("edit_term", $term_id)) {
        return;
    }
    $input = wp_unslash((array) $_POST["djs_ml"]);
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        if (isset($input[$code]) && is_array($input[$code])) {
            djs_ml_save_term_translation($term_id, $code, [
                "name" => sanitize_text_field((string) ($input[$code]["name"] ?? "")),
                "desc" => sanitize_textarea_field((string) ($input[$code]["desc"] ?? "")),
            ]);
        }
    }
}

// Die Taxonomien stehen erst nach "init" fest.
add_action("admin_init", static function (): void {
    foreach (djs_ml_taxonomies() as $taxonomy) {
        add_action($taxonomy . "_edit_form_fields", "djs_ml_term_fields");
        add_action("edited_" . $taxonomy, "djs_ml_term_save", 5);
    }
});
