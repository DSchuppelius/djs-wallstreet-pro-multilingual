<?php
// PROTOTYP-Werkzeug: Uebersetzungen einlesen.
// Aufruf: php import.php <wp-verzeichnis> <sprache> <datei.json>
// Datei: { "<kurzadresse>": { "title": "", "slug": "", "menu_title": "", "text": "", "keywords": "", "strings": { "deutsch": "english" } },
//          "@areas": { "<bereich-kurzadresse>": { "name": "", "desc": "" } } }
$_SERVER["HTTP_HOST"] = $_SERVER["HTTP_HOST"] ?? "127.0.0.1:8765";
$_SERVER["REQUEST_URI"] = "/";
require $argv[1] . "/wp-load.php";
$lang = $argv[2];
$data = json_decode(file_get_contents($argv[3]), true);
if (!is_array($data)) {
    fwrite(STDERR, "JSON nicht lesbar: " . json_last_error_msg() . "\n");
    exit(1);
}
foreach ($data as $slug => $tr) {
    if ($slug === "@areas") {
        foreach ($tr as $area => $names) {
            $term = get_term_by("slug", $area, TOOL_TAXONOMY);
            if ($term) {
                update_term_meta($term->term_id, DJS_ML_META_PREFIX . $lang, wp_slash($names));
                echo "Bereich $area: {$names['name']}\n";
            }
        }
        continue;
    }
    $post = get_page_by_path($slug, OBJECT, djs_ml_tool_type());
    if (!$post) {
        echo "$slug: nicht gefunden\n";
        continue;
    }
    // Von Hand gepflegte Eintraege (Backend) gewinnen gegen den maschinellen Lauf.
    $have = djs_ml_translation($post->ID, $lang);
    $manual = (array) ($have["manual"] ?? []);
    $tr["strings"] = array_intersect_key((array) ($have["strings"] ?? []), $manual) + (array) ($tr["strings"] ?? []);
    $tr["manual"] = $manual;
    djs_ml_save_translation($post->ID, $lang, $tr);
    $all = DJS_ML_Translator::candidates($post->post_content);
    $done = count(array_intersect_key($all, array_filter($tr["strings"] ?? [])));
    echo "$slug: " . count($tr["strings"] ?? []) . " Eintraege, deckt $done von " . count($all) . " gefundenen Texten\n";
}
