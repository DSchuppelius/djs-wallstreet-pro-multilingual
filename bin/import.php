<?php
// Uebersetzungen aus einer JSON-Datei einlesen (Kommandozeile). Von Hand gepflegte Eintraege bleiben.
// Aufruf: php import.php <wordpress-verzeichnis> <sprache> <datei.json> [domain-der-seite]
// Datei: wie der Export im Backend oder die kurze Form - siehe includes/exchange.php.
if (PHP_SAPI !== "cli") {
    exit(1);
}
if ($argc < 4) {
    fwrite(STDERR, "Aufruf: php import.php <wordpress-verzeichnis> <sprache> <datei.json> [domain-der-seite]\n");
    exit(1);
}
$_SERVER["HTTP_HOST"] = $argv[4] ?? ($_SERVER["HTTP_HOST"] ?? "localhost");
$_SERVER["REQUEST_URI"] = "/";
// Mit den Rechten dessen, der den Server bedient (includes/access.php)
define("DJS_ML_CLI", true);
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
$result = djs_ml_import($lang, $data);
printf("%d Tools mit %d Texten, %d Bereiche, %d Texte aus den Einstellungen eingelesen.\n", $result["tools"], $result["strings"], $result["areas"], $result["texts"]);
if ($result["broken"]) {
    printf("%d Texte uebersprungen: Die nummerierten Marken passen nicht zur Quelle.\n", $result["broken"]);
}
if ($result["denied"]) {
    printf("%d Eintraege nicht uebernommen: fehlende Berechtigung.\n", $result["denied"]);
}
if ($result["missing"]) {
    echo "Nicht gefunden: " . implode(", ", $result["missing"]) . "\n";
}
// Der Katalog-Index wird am Ende des Aufrufs neu gebaut (shutdown).
