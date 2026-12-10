<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : units.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
// Tests der Teile, die ohne WordPress laufen: php tests/units.php
// (Rueckgabewert 1, wenn eine Pruefung fehlschlaegt)

define("ABSPATH", __DIR__ . "/");
define("DJS_ML_PLUGIN", "djs-wallstreet-pro-multilingual");
// Nur, was die Dateien beim Laden und in den geprueften Funktionen brauchen
function add_filter(...$args): bool { return true; }
function add_action(...$args): bool { return true; }
function wp_kses_post($text) { return $text; }
function esc_html($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }
function esc_attr($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }

require dirname(__DIR__) . "/includes/translator.php";
require dirname(__DIR__) . "/includes/sliders.php";

$count = 0;
$fails = 0;
function check(string $name, $got, $want): void {
    global $count, $fails;
    $count++;
    if ($got !== $want) {
        $fails++;
        echo "FEHLER: $name\n  erwartet: " . var_export($want, true) . "\n  erhalten: " . var_export($got, true) . "\n";
    }
}

// ---------- Uebersetzer: eine Adresse allein ist kein Text ----------

$embed = "<figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\nhttps://example.org/kurzgeschichten/der-spaziergang/\n</div></figure>\n"
    . "<p>www.example.org/seite</p><p>info@example.org</p><p>Mehr unter https://example.org/kontakt/ im Netz.</p><p>Ein Satz.</p>";
check("Kandidaten ohne nackte Adressen", array_keys(DJS_ML_Translator::candidates($embed)), ["Mehr unter https://example.org/kontakt/ im Netz.", "Ein Satz."]);
$dict = ["https://example.org/kurzgeschichten/der-spaziergang/" => "https://en.example.org/short-stories/the-walk/", "Ein Satz." => "A sentence."];
$out = DJS_ML_Translator::translate($embed, $dict);
check("Adresse der Einbettung bleibt", strpos($out, "\nhttps://example.org/kurzgeschichten/der-spaziergang/\n") !== false, true);
check("Text daneben wird uebersetzt", strpos($out, "<p>A sentence.</p>") !== false, true);

// ---------- Slider: Daten der Version 7 ----------

$v7 = [
    "settings" => ["title" => "DJS-Home", "alias" => "djs-home"],
    "slides" => [
        "1" => ["id" => 1, "slide" => ["title" => "Leben", "publish" => ["state" => "published"]], "layers" => [
            "9" => ["alias" => "Titel", "type" => "text", "content" => ["text" => "Das Leben."]],
            "13" => ["type" => "shape", "subtype" => "slidebg"],
        ]],
        "2" => ["id" => 2, "slide" => ["title" => "Entwurf", "publish" => ["state" => "unpublished"]], "layers" => [
            "1" => ["type" => "text", "content" => ["text" => "Noch nicht fertig"]],
        ]],
    ],
];
$seen = [];
$up = static function (string $text, string $kind, string $slide) use (&$seen): string {
    $seen[] = [$kind, $text, $slide];
    return strtoupper($text);
};
$all = djs_ml_slider_walk($v7, $up);
check("v7: Text einer Ebene", $all["slides"]["1"]["layers"]["9"]["content"]["text"], "DAS LEBEN.");
check("v7: Titel der Folie", $all["slides"]["1"]["slide"]["title"], "LEBEN");
check("v7: Ebene ohne Text bleibt", $all["slides"]["1"]["layers"]["13"], ["type" => "shape", "subtype" => "slidebg"]);
check("v7: Name der Ebene bleibt", $all["slides"]["1"]["layers"]["9"]["alias"], "Titel");
check("v7: Einstellungen bleiben", $all["settings"], $v7["settings"]);
check("v7: ohne Auswahl auch unveroeffentlichte Folien", $all["slides"]["2"]["layers"]["1"]["content"]["text"], "NOCH NICHT FERTIG");
$seen = [];
djs_ml_slider_walk($v7, $up, true);
check("v7: nur veroeffentlichte Folien", $seen, [["text", "Leben", "Leben"], ["html", "Das Leben.", "Leben"]]);

// ---------- Slider: Daten der Version 6 ----------

$v6 = [
    "slides" => [
        ["order" => 1, "id" => 5, "params" => ["title" => "Erleben", "state" => "published"], "layers" => [
            ["type" => "text", "text" => "Erlebe", "toggle" => ["text" => "Mehr"]],
        ]],
        ["order" => 2, "id" => 6, "params" => ["title" => "Alt", "state" => "unpublished"], "layers" => [["type" => "text", "text" => "Verborgen"]]],
    ],
    "static_slide" => ["id" => 7, "params" => [], "layers" => [["type" => "button", "text" => "Kontakt"]]],
];
$seen = [];
$out = djs_ml_slider_walk($v6, $up, true);
check("v6: Text, Umschalttext und feste Folie", $seen, [["text", "Erleben", "Erleben"], ["html", "Erlebe", "Erleben"], ["html", "Mehr", "Erleben"], ["html", "Kontakt", ""]]);
check("v6: Text einer Ebene", $out["slides"][0]["layers"][0]["text"], "ERLEBE");
check("v6: feste Folie", $out["static_slide"]["layers"][0]["text"], "KONTAKT");
check("v6: leere Daten", djs_ml_slider_walk([], $up), []);

echo "$count Pruefungen, $fails Fehler\n";
exit($fails ? 1 : 0);
