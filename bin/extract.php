<?php
// Uebersetzbare Texte der Tools als JSON ausgeben (Kommandozeile) - Vorlage fuer eine Uebersetzung.
// Aufruf: php extract.php <wordpress-verzeichnis> [kurzadresse] [domain-der-seite] [sprache]
if (PHP_SAPI !== "cli") {
    exit(1);
}
if ($argc < 2) {
    fwrite(STDERR, "Aufruf: php extract.php <wordpress-verzeichnis> [kurzadresse] [domain-der-seite] [sprache]\n");
    exit(1);
}
$_SERVER["HTTP_HOST"] = $argv[3] ?? ($_SERVER["HTTP_HOST"] ?? "localhost");
$_SERVER["REQUEST_URI"] = "/";
// Mit den Rechten dessen, der den Server bedient (includes/access.php)
define("DJS_ML_CLI", true);
require rtrim($argv[1], "/") . "/wp-load.php";

// Dritte Angabe "sprache": mit dem Stand der Uebersetzung in dieser Sprache (Form wie der Export im Backend).
$lang = $argv[4] ?? (string) array_key_first(djs_ml_extra_languages());
echo json_encode(djs_ml_export($lang, false, $argv[2] ?? ""), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
