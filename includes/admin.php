<?php
defined('ABSPATH') or die('Hm, Are you ok?');

// Uebersetzungen von Hand pflegen: eine Seite je Tool und Sprache mit allen Texten des Inhalts.
// Von Hand geaenderte Eintraege werden gemerkt ("manual"), damit ein maschineller Lauf sie nicht ueberschreibt.

const DJS_ML_ADMIN_PAGE = "djs-ml-translate";

function djs_ml_admin_url(int $post_id, string $lang): string {
    return add_query_arg(["post_type" => djs_ml_tool_type(), "page" => DJS_ML_ADMIN_PAGE, "post" => $post_id, "lang" => $lang], admin_url("edit.php"));
}

// Stand einer Uebersetzung: [uebersetzt, gesamt]
function djs_ml_coverage(WP_Post $post, string $lang): array {
    $all = DJS_ML_Translator::candidates($post->post_content);
    $tr = djs_ml_translation($post->ID, $lang);
    return [$tr ? count(array_intersect_key($all, $tr["strings"])) : 0, count($all), (bool) $tr];
}

add_action("admin_menu", function (): void {
    add_submenu_page("edit.php?post_type=" . djs_ml_tool_type(), __("Translations", "djs-wallstreet-pro-multilingual"), __("Translations", "djs-wallstreet-pro-multilingual"), "edit_posts", DJS_ML_ADMIN_PAGE, "djs_ml_admin_page");
});

add_filter("post_row_actions", function (array $actions, WP_Post $post): array {
    if ($post->post_type === djs_ml_tool_type() && current_user_can("edit_post", $post->ID)) {
        foreach (djs_ml_languages() as $code => $language) {
            if ($code !== djs_ml_default()) {
                $actions["djs_ml_" . $code] = sprintf('<a href="%s">%s</a>', esc_url(djs_ml_admin_url($post->ID, $code)), esc_html(sprintf(__("Translate (%s)", "djs-wallstreet-pro-multilingual"), $language["name"])));
            }
        }
    }
    return $actions;
}, 10, 2);

add_action("admin_post_djs_ml_save", function (): void {
    $post_id = (int) ($_POST["post"] ?? 0);
    $lang = sanitize_key($_POST["lang"] ?? "");
    if (!$post_id || !isset(djs_ml_languages()[$lang]) || $lang === djs_ml_default() || !current_user_can("edit_post", $post_id)) {
        wp_die(esc_html__("Not allowed.", "djs-wallstreet-pro-multilingual"));
    }
    check_admin_referer("djs_ml_save_" . $post_id . "_" . $lang);
    $old = djs_ml_translation($post_id, $lang) ?? ["strings" => [], "manual" => []];
    // Alle Texte kommen als ein JSON-Feld - Tools mit ueber 1000 Texten sprengen sonst max_input_vars.
    $strings = json_decode(wp_unslash((string) ($_POST["strings"] ?? "{}")), true);
    $strings = is_array($strings) ? array_map("strval", $strings) : [];
    $manual = (array) ($old["manual"] ?? []);
    foreach ($strings as $source => $text) {
        if ($text !== (string) ($old["strings"][$source] ?? "")) {
            $manual[$source] = true;
        }
    }
    $manual = array_intersect_key($manual, array_filter($strings, static fn($v) => $v !== ""));
    $field = static fn(string $key): string => sanitize_text_field(wp_unslash((string) ($_POST[$key] ?? "")));
    djs_ml_save_translation($post_id, $lang, [
        "title" => $field("title"), "slug" => $field("slug"), "menu_title" => $field("menu_title"),
        "text" => $field("text"), "keywords" => $field("keywords"), "strings" => $strings, "manual" => $manual,
        "code" => is_array($code = json_decode(wp_unslash((string) ($_POST["code"] ?? "")), true)) ? $code : (array) ($old["code"] ?? []),
    ]);
    wp_safe_redirect(add_query_arg("saved", 1, djs_ml_admin_url($post_id, $lang)));
    exit;
});

function djs_ml_admin_page(): void {
    $languages = djs_ml_languages();
    $lang = sanitize_key($_GET["lang"] ?? "");
    $lang = isset($languages[$lang]) && $lang !== djs_ml_default() ? $lang : (string) (array_keys($languages)[1] ?? "");
    $post = get_post((int) ($_GET["post"] ?? 0));
    echo '<div class="wrap djs-ml">';

    if (!$post || $post->post_type !== djs_ml_tool_type()) {
        // Uebersicht: alle Tools mit ihrem Stand
        echo '<h1>' . esc_html__("Translations", "djs-wallstreet-pro-multilingual") . ' (' . esc_html($languages[$lang]["name"]) . ')</h1>';
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__("Tool", "djs-wallstreet-pro-multilingual") . '</th><th>' . esc_html__("Translated title", "djs-wallstreet-pro-multilingual") . '</th><th>' . esc_html__("Texts", "djs-wallstreet-pro-multilingual") . '</th></tr></thead><tbody>';
        foreach (get_posts(["post_type" => djs_ml_tool_type(), "post_status" => ["publish", "draft", "private"], "posts_per_page" => -1, "orderby" => "title", "order" => "ASC"]) as $tool) {
            [$done, $total, $has] = djs_ml_coverage($tool, $lang);
            $tr = djs_ml_translation($tool->ID, $lang);
            printf('<tr><td><a href="%s"><strong>%s</strong></a></td><td>%s</td><td>%s</td></tr>', esc_url(djs_ml_admin_url($tool->ID, $lang)), esc_html($tool->post_title),
                esc_html($tr["title"] ?? "–"), $has ? sprintf('%d / %d', $done, $total) : esc_html__("not translated", "djs-wallstreet-pro-multilingual"));
        }
        echo '</tbody></table></div>';
        return;
    }
    if (!current_user_can("edit_post", $post->ID)) {
        wp_die(esc_html__("Not allowed.", "djs-wallstreet-pro-multilingual"));
    }

    $tr = djs_ml_translation($post->ID, $lang) ?? ["title" => "", "slug" => "", "menu_title" => "", "text" => "", "keywords" => "", "strings" => [], "manual" => []];
    $data = get_post_meta($post->ID, DJS_ML_META_PREFIX . $lang, true);
    $tr = is_array($data) ? $data + $tr : $tr;
    $candidates = DJS_ML_Translator::candidates($post->post_content);
    $stale = array_diff_key((array) $tr["strings"], $candidates);
    $open = count(array_diff_key($candidates, array_filter((array) $tr["strings"])));

    printf('<h1>%s: %s <small>(%s)</small></h1>', esc_html__("Translate", "djs-wallstreet-pro-multilingual"), esc_html($post->post_title), esc_html($languages[$lang]["name"]));
    if (!empty($_GET["saved"])) {
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__("Translation saved.", "djs-wallstreet-pro-multilingual") . '</p></div>';
    }
    $view = djs_ml_translation($post->ID, $lang) ? djs_ml_tool_url($post, $lang) : "";
    printf('<p><a href="%s">%s</a> · <a href="%s">%s</a>%s</p>', esc_url(add_query_arg(["post_type" => djs_ml_tool_type(), "page" => DJS_ML_ADMIN_PAGE, "lang" => $lang], admin_url("edit.php"))), esc_html__("All tools", "djs-wallstreet-pro-multilingual"),
        esc_url(get_edit_post_link($post->ID)), esc_html__("Edit tool", "djs-wallstreet-pro-multilingual"), $view ? ' · <a href="' . esc_url($view) . '" target="_blank">' . esc_html__("View translation", "djs-wallstreet-pro-multilingual") . '</a>' : "");

    echo '<form method="post" action="' . esc_url(admin_url("admin-post.php")) . '" id="djs-ml-form">';
    wp_nonce_field("djs_ml_save_" . $post->ID . "_" . $lang);
    printf('<input type="hidden" name="action" value="djs_ml_save"><input type="hidden" name="post" value="%d"><input type="hidden" name="lang" value="%s"><input type="hidden" name="strings" id="djs-ml-strings" value="">', $post->ID, esc_attr($lang));

    echo '<table class="form-table" role="presentation"><tbody>';
    $rows = [
        "title" => [__("Title", "djs-wallstreet-pro-multilingual"), $post->post_title],
        "slug" => [__("Address (slug)", "djs-wallstreet-pro-multilingual"), $post->post_name],
        "menu_title" => [__("Menu title", "djs-wallstreet-pro-multilingual"), (string) get_post_meta($post->ID, "_djs_tool_menu_title", true)],
        "text" => [__("Summary", "djs-wallstreet-pro-multilingual"), function_exists("djs_tool_summary") ? djs_tool_summary($post, 160) : ""],
        "keywords" => [__("Search terms", "djs-wallstreet-pro-multilingual"), (string) get_post_meta($post->ID, "_djs_tool_keywords", true)],
    ];
    foreach ($rows as $key => [$label, $source]) {
        printf('<tr><th scope="row"><label for="djs-ml-%1$s">%2$s</label></th><td><input type="text" class="large-text" id="djs-ml-%1$s" name="%1$s" value="%3$s"><p class="description">%4$s</p></td></tr>',
            esc_attr($key), esc_html($label), esc_attr((string) ($tr[$key] ?? "")), esc_html($source));
    }
    echo '</tbody></table>';

    printf('<h2>%s</h2><p>%s</p>', esc_html__("Texts of the content", "djs-wallstreet-pro-multilingual"),
        esc_html(sprintf(__('%1$d texts, %2$d still open. An empty field keeps the German text. Texts marked "script" are also used by the calculator itself - translate only what visitors read.', "djs-wallstreet-pro-multilingual"), count($candidates), $open)));
    printf('<p><label><input type="checkbox" id="djs-ml-only-open"> %s</label> &nbsp; <input type="search" id="djs-ml-filter" placeholder="%s" class="regular-text"></p>',
        esc_html__("Show open texts only", "djs-wallstreet-pro-multilingual"), esc_attr__("Filter texts …", "djs-wallstreet-pro-multilingual"));

    echo '<table class="widefat striped djs-ml__table"><thead><tr><th style="width:42%">' . esc_html($languages[djs_ml_default()]["name"]) . '</th><th>' . esc_html($languages[$lang]["name"]) . '</th><th style="width:7rem">' . esc_html__("Source", "djs-wallstreet-pro-multilingual") . '</th></tr></thead><tbody>';
    $where_labels = ["html" => __("text", "djs-wallstreet-pro-multilingual"), "attr" => __("attribute", "djs-wallstreet-pro-multilingual"), "js" => __("script", "djs-wallstreet-pro-multilingual")];
    $row = static function (string $source, string $value, string $badges, string $class) {
        $lines = max(1, min(6, (int) ceil(mb_strlen($source) / 60)));
        // Leerzeichen am Rand sind im Script von Bedeutung - sichtbar machen.
        $shown = preg_replace('~^ | $~u', "␣", $source);
        printf('<tr class="%s"><td><code style="white-space:pre-wrap;background:none">%s</code></td><td><textarea rows="%d" style="width:100%%" data-source="%s">%s</textarea></td><td>%s</td></tr>',
            esc_attr($class), esc_html($shown), $lines, esc_attr($source), esc_textarea($value), $badges);
    };
    foreach ($candidates as $source => $info) {
        $source = (string) $source;
        $value = (string) ($tr["strings"][$source] ?? "");
        $badges = esc_html(implode(", ", array_map(static fn($w) => $where_labels[$w] ?? $w, $info["where"])));
        if ($info["check"]) {
            $badges .= ' <span title="' . esc_attr__("The script compares this text or uses it as a key. Check the calculator after translating.", "djs-wallstreet-pro-multilingual") . '" style="color:#b32d2e">⚠</span>';
        }
        if (!empty($tr["manual"][$source])) {
            $badges .= ' <span title="' . esc_attr__("Edited by hand - not overwritten by machine translation.", "djs-wallstreet-pro-multilingual") . '">✎</span>';
        }
        $row($source, $value, $badges, $value === "" ? "djs-ml--open" : "");
    }
    foreach ($stale as $source => $value) {
        $row((string) $source, (string) $value, esc_html__("no longer in the content", "djs-wallstreet-pro-multilingual"), "djs-ml--stale");
    }
    echo '</tbody></table>';
    printf('<h2>%s</h2><p>%s</p><textarea name="code" rows="6" class="large-text code" spellcheck="false">%s</textarea>', esc_html__("Script replacements (advanced)", "djs-wallstreet-pro-multilingual"),
        esc_html__('JSON object {"source code": "replacement"}, applied to the script before the dictionary. Needed only where the script recognises texts by a pattern or appends endings.', "djs-wallstreet-pro-multilingual"),
        esc_textarea(!empty($tr["code"]) ? wp_json_encode($tr["code"], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ""));
    submit_button(__("Save translation", "djs-wallstreet-pro-multilingual"));
    echo '</form>';
    ?>
    <style>.djs-ml--open td:first-child{border-left:4px solid #dba617}.djs-ml--stale{opacity:.6}.djs-ml__table td{vertical-align:top}</style>
    <script>
    (function () {
        var form = document.getElementById("djs-ml-form"), rows = [].slice.call(form.querySelectorAll(".djs-ml__table tbody tr"));
        form.addEventListener("submit", function () {
            var out = {};
            form.querySelectorAll("textarea[data-source]").forEach(function (t) { if (t.value !== "") { out[t.dataset.source] = t.value; } });
            document.getElementById("djs-ml-strings").value = JSON.stringify(out);
        });
        function filter() {
            var only = document.getElementById("djs-ml-only-open").checked, q = document.getElementById("djs-ml-filter").value.toLowerCase();
            rows.forEach(function (r) {
                var t = r.querySelector("textarea");
                r.hidden = (only && t.value !== "") || (q && (r.cells[0].textContent + " " + t.value).toLowerCase().indexOf(q) < 0);
            });
        }
        document.getElementById("djs-ml-only-open").addEventListener("change", filter);
        document.getElementById("djs-ml-filter").addEventListener("input", filter);
    })();
    </script>
    <?php
    echo '</div>';
}
