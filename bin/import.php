<?php
// Uebersetzungen aus einer JSON-Datei einlesen (Kommandozeile). Von Hand gepflegte Eintraege bleiben.
// Aufruf: php import.php <wordpress-verzeichnis> <sprache> <datei.json> [domain-der-seite]
// Datei: { "<kurzadresse des tools>": { "title": "", "slug": "", "menu_title": "", "text": "", "keywords": "",
//                                        "strings": { "<quelltext>": "<uebersetzung>" }, "code": { "<quellcode>": "<ersatz>" } },
//          "@areas": { "<kurzadresse des bereichs>": { "name": "", "desc": "" } } }
if (PHP_SAPI !== "cli") {
    exit(1);
}
if ($argc < 4) {
    fwrite(STDERR, "Aufruf: php import.php <wordpress-verzeichnis> <sprache> <datei.json> [domain-der-seite]\n");
    exit(1);
}
$_SERVER["HTTP_HOST"] = $argv[4] ?? ($_SERVER["HTTP_HOST"] ?? "localhost");
$_SERVER["REQUEST_URI"] = "/";
require rtrim($argv[1], "/") . "/wp-load.php";

$lang = $argv[2];
if (!isset(djs_ml_extra_languages()[$lang])) {
    fwrite(STDERR, "Die Seite fuehrt die Sprache '$lang' nicht (Einstellungen > Sprachen).\n");
    exit(1);
}
$data = json_decode((string) file_get_contents($argv[3]), true);
if (!is_array($data)) {
    fwrite(STDERR, "JSON nicht lesbar: " . json_last_error_msg() . "\n");
    exit(1);
}
foreach ($data as $slug => $tr) {
    if ($slug === "@areas") {
        foreach ((array) $tr as $area => $names) {
            $term = get_term_by("slug", $area, djs_ml_tool_taxonomy());
            if ($term) {
                djs_ml_save_term_translation($term->term_id, $lang, (array) $names);
                echo "Bereich $area: " . ($names["name"] ?? "") . "\n";
            } else {
                echo "Bereich $area: nicht gefunden\n";
            }
        }
        continue;
    }
    $post = get_page_by_path($slug, OBJECT, djs_ml_tool_type());
    if (!$post) {
        echo "$slug: nicht gefunden\n";
        continue;
    }
    djs_ml_import_translation($post->ID, $lang, (array) $tr);
    [$done, $total] = djs_ml_coverage_cli($post, $lang);
    echo "$slug: $done von $total Texten uebersetzt\n";
}
// Der Katalog-Index wird am Ende des Aufrufs neu gebaut (shutdown).

function djs_ml_coverage_cli(WP_Post $post, string $lang): array {
    $all = DJS_ML_Translator::candidates($post->post_content);
    return [count(array_intersect_key($all, djs_ml_translation_raw($post->ID, $lang)["strings"])), count($all)];
}
