<?php
// Uebersetzbare Texte der Tools als JSON ausgeben (Kommandozeile) - Vorlage fuer eine Uebersetzung.
// Aufruf: php extract.php <wordpress-verzeichnis> [kurzadresse] [domain-der-seite]
if (PHP_SAPI !== "cli") {
    exit(1);
}
if ($argc < 2) {
    fwrite(STDERR, "Aufruf: php extract.php <wordpress-verzeichnis> [kurzadresse] [domain-der-seite]\n");
    exit(1);
}
$_SERVER["HTTP_HOST"] = $argv[3] ?? ($_SERVER["HTTP_HOST"] ?? "localhost");
$_SERVER["REQUEST_URI"] = "/";
require rtrim($argv[1], "/") . "/wp-load.php";

$out = [];
foreach (get_posts(["post_type" => djs_ml_tool_type(), "post_status" => "publish", "posts_per_page" => -1, "name" => $argv[2] ?? ""]) as $post) {
    $out[$post->post_name] = [
        "id" => $post->ID,
        "title" => $post->post_title,
        "menu_title" => (string) get_post_meta($post->ID, "_djs_tool_menu_title", true),
        "keywords" => (string) get_post_meta($post->ID, "_djs_tool_keywords", true),
        "text" => function_exists("djs_tool_summary") ? djs_tool_summary($post, 160) : "",
        "strings" => DJS_ML_Translator::candidates($post->post_content),
    ];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
