<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : options.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Texte aus Einstellungen (Titel und Einleitung der Toolbox, Hinweis unter den Tools ...): Sie
// liegen als Felder in einer Option. Ein Teil meldet seine Felder an, das Plugin legt je Sprache
// die Uebersetzungen ab und setzt sie beim Lesen der Option ein - in der Hauptsprache und im
// Backend bleibt die Option, wie sie gespeichert ist.
// Ablage: Option djs_ml_texts_<sprache> = [option => [feld => text]]

// $fields liefert [feld => [beschriftung, "text" | "textarea"]] - als Funktion, weil Beschriftungen
// erst uebersetzt werden koennen, wenn die Sprachdateien geladen sind.
function djs_ml_register_option_texts(string $option, string $title, callable $fields): void {
    djs_ml_option_texts([$option => ["title" => $title, "fields" => $fields]]);
    add_filter("option_" . $option, static fn($value) => djs_ml_option_translated($value, $option), 20);
}

function djs_ml_option_texts(?array $add = null): array {
    static $registered = [];
    if ($add !== null) {
        $registered = $add + $registered;
    }
    return $registered;
}

function djs_ml_option_translations(string $lang, ?string $option = null): array {
    $all = get_option("djs_ml_texts_" . $lang, []);
    $all = is_array($all) ? $all : [];
    return $option === null ? $all : (array) ($all[$option] ?? []);
}

function djs_ml_option_translated($value, string $option) {
    // Das Backend bearbeitet die Option selbst (AJAX-Aufrufe der Seite laufen ebenfalls ueber wp-admin).
    if (!is_array($value) || djs_ml_is_default() || (is_admin() && !wp_doing_ajax())) {
        return $value;
    }
    foreach (djs_ml_option_translations(djs_ml_current(), $option) as $key => $text) {
        if (is_string($text) && $text !== "") {
            $value[$key] = $text;
        }
    }
    return $value;
}

function djs_ml_save_option_translations(string $lang, array $texts): void {
    $clean = [];
    foreach (djs_ml_option_texts() as $option => $group) {
        foreach ((array) call_user_func($group["fields"]) as $key => $field) {
            $text = trim((string) ($texts[$option][$key] ?? ""));
            $text = ($field[1] ?? "text") === "textarea" ? wp_kses_post($text) : sanitize_text_field($text);
            if ($text !== "") {
                $clean[$option][$key] = $text;
            }
        }
    }
    update_option("djs_ml_texts_" . $lang, $clean);
    do_action("djs_ml_option_texts_saved", $lang, $clean);
}
