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
    djs_ml_option_texts(["option" => $option, "title" => $title, "fields" => $fields]);
    djs_ml_option_filter($option);
}

// Die Option beim Lesen uebersetzen - und beim Schreiben schuetzen: Liest ein Aufruf in einer
// weiteren Sprache die Option, aendert etwas und speichert sie, duerfen die Uebersetzungen nicht
// als Text der Hauptsprache in der Datenbank landen.
function djs_ml_option_filter(string $option): void {
    static $done = [];
    if (isset($done[$option])) {
        return;
    }
    $done[$option] = true;
    add_filter("option_" . $option, static fn($value) => djs_ml_option_translated($value, $option), 20);
    add_filter("pre_update_option_" . $option, static function ($value, $old) use ($option) {
        if (djs_ml_is_default() || (is_admin() && !wp_doing_ajax())) {
            return $value;
        }
        $stored = djs_ml_neutral(static fn() => get_option($option));
        foreach (djs_ml_option_translations(djs_ml_current(), $option) as $key => $text) {
            if ($key === "_" && is_string($value) && $value === $text) {
                $value = $stored;
            } elseif (is_array($value) && is_array($stored) && isset($value[$key]) && $value[$key] === $text) {
                if (array_key_exists($key, $stored)) {
                    $value[$key] = $stored[$key];
                } else {
                    unset($value[$key]);
                }
            }
        }
        return $value;
    }, 5, 2);
}

// Der Text eines Felds, wie er gespeichert ist. Feld "_": die Option selbst ist der Text.
function djs_ml_option_source(string $option, string $key): string {
    $value = get_option($option, $key === "_" ? "" : []);
    $value = $key === "_" ? $value : (is_array($value) ? ($value[$key] ?? "") : "");
    return is_string($value) ? trim($value) : "";
}

// Alle angemeldeten Gruppen: [["option" => ..., "title" => ..., "fields" => callable], ...].
// Eine Option kann mehrere Gruppen haben (Toolbox und Customizer teilen sich die Theme-Optionen).
function djs_ml_option_texts(?array $add = null): array {
    static $registered = [];
    if ($add !== null) {
        $registered[] = $add;
    }
    return $registered;
}

// Die Felder einer Gruppe, deren Uebersetzung der angemeldete Nutzer aendern darf (djs_ml_may_edit_field).
function djs_ml_option_group_fields(array $group): array {
    return array_filter((array) call_user_func($group["fields"]), static fn($field) => djs_ml_may_edit_field((array) $field));
}

// Das angemeldete Feld $key der Option $option: [beschriftung, art, berechtigung] oder null.
function djs_ml_option_field(string $option, string $key): ?array {
    foreach (djs_ml_option_texts() as $group) {
        if ($group["option"] === $option) {
            $fields = (array) call_user_func($group["fields"]);
            if (isset($fields[$key])) {
                return (array) $fields[$key];
            }
        }
    }
    return null;
}

function djs_ml_option_translations(string $lang, ?string $option = null): array {
    $all = get_option("djs_ml_texts_" . $lang, []);
    $all = djs_ml_unpack(is_array($all) ? $all : []);
    return $option === null ? $all : (array) ($all[$option] ?? []);
}

function djs_ml_option_translated($value, string $option) {
    // Das Backend bearbeitet die Option selbst (AJAX-Aufrufe der Seite laufen ebenfalls ueber wp-admin).
    if ((!is_array($value) && !is_string($value)) || djs_ml_is_default() || (is_admin() && !wp_doing_ajax())) {
        return $value;
    }
    $texts = djs_ml_option_translations(djs_ml_current(), $option);
    if (!is_array($value)) {
        return isset($texts["_"]) && is_string($texts["_"]) && $texts["_"] !== "" ? $texts["_"] : $value;
    }
    foreach ($texts as $key => $text) {
        if ($key !== "_" && is_string($text) && $text !== "") {
            $value[$key] = $text;
        }
    }
    return $value;
}

// Speichert die Uebersetzungen aller angemeldeten Felder. Felder, die der Nutzer nicht aendern darf,
// bleiben, wie sie gespeichert sind - was $texts fuer sie traegt, zaehlt nicht.
function djs_ml_save_option_translations(string $lang, array $texts): void {
    $old = djs_ml_option_translations($lang);
    $clean = [];
    foreach (djs_ml_option_texts() as $group) {
        $option = $group["option"];
        foreach ((array) call_user_func($group["fields"]) as $key => $field) {
            if (!djs_ml_may_edit_field((array) $field)) {
                if (is_string($old[$option][$key] ?? null) && $old[$option][$key] !== "") {
                    $clean[$option][$key] = $old[$option][$key];
                }
                continue;
            }
            $text = trim((string) ($texts[$option][$key] ?? ""));
            $text = ($field[1] ?? "text") === "textarea" ? wp_kses_post($text) : sanitize_text_field($text);
            if ($text !== "") {
                $clean[$option][$key] = $text;
            }
        }
    }
    update_option("djs_ml_texts_" . $lang, djs_ml_pack($clean));
    do_action("djs_ml_option_texts_saved", $lang, $clean);
}
