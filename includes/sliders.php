<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : sliders.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Slider Revolution: Die Texte der Ebenen und die Titel der Folien laufen ueber das Woerterbuch der
// Menues und Widgets (frame.php) - wie die Formulare. Ein Slider zeigt seine Texte zweimal: als HTML
// fuer Leser ohne Script und Suchmaschinen, und in seinen Daten (SR7.JSON), aus denen das Script die
// Ebenen zeichnet. Beides kommt in der aufgerufenen Sprache.

// Die Texte in den Daten eines Sliders (get_full_slider_JSON), Aufbau von Version 7 und Version 6:
// $translate(text, art, folie) gibt den Text in der Sprache zurueck. Art "html": Text einer Ebene,
// "text": Titel einer Folie (zeigt die Navigation, je nach Stil). Mit $published nur sichtbare Folien.
function djs_ml_slider_walk(array $data, callable $translate, bool $published = false): array {
    $walk = static function (array $slide) use ($translate, $published): ?array {
        $key = isset($slide["slide"]) ? "slide" : "params";
        $params = is_array($slide[$key] ?? null) ? $slide[$key] : [];
        $state = $params["publish"]["state"] ?? $params["state"] ?? "published";
        if ($published && $state !== "published") {
            return null;
        }
        $title = is_string($params["title"] ?? null) ? $params["title"] : "";
        if ($title !== "") {
            $slide[$key]["title"] = $translate($title, "text", $title);
        }
        foreach (is_array($slide["layers"] ?? null) ? $slide["layers"] : [] as $id => $layer) {
            if (!is_array($layer)) {
                continue;
            }
            if (is_string($layer["content"]["text"] ?? null)) {
                $layer["content"]["text"] = $translate($layer["content"]["text"], "html", $title);
            }
            if (is_string($layer["text"] ?? null)) {
                $layer["text"] = $translate($layer["text"], "html", $title);
            }
            if (is_string($layer["toggle"]["text"] ?? null)) {
                $layer["toggle"]["text"] = $translate($layer["toggle"]["text"], "html", $title);
            }
            $slide["layers"][$id] = $layer;
        }
        return $slide;
    };
    foreach (is_array($data["slides"] ?? null) ? $data["slides"] : [] as $id => $slide) {
        if (is_array($slide) && ($slide = $walk($slide)) !== null) {
            $data["slides"][$id] = $slide;
        }
    }
    if (!empty($data["static_slide"]) && is_array($data["static_slide"]) && ($slide = $walk($data["static_slide"])) !== null) {
        $data["static_slide"] = $slide;
    }
    return $data;
}

// Ein Text des Sliders in der aufgerufenen Sprache.
function djs_ml_slider_text(string $text, string $kind): string {
    return (string) ($kind === "html" ? djs_ml_frame_html($text) : djs_ml_frame_text($text));
}

function djs_ml_slider_data($data) {
    if (!is_array($data) || djs_ml_is_default() || (is_admin() && !wp_doing_ajax())) {
        return $data;
    }
    return djs_ml_slider_walk($data, "djs_ml_slider_text");
}

// Daten fuer das Script: beim Ausgeben der Seite (mit den Ebenen der ersten Folie) ...
add_filter("sr_load_slider_json", "djs_ml_slider_data", 20);
// ... und beim Nachladen: die Ebenen der weiteren Folien ueber REST (sliderrevolution/sliders/<id>),
// Slider in einem Popup ueber AJAX. Der Editor laedt seine Daten ueber eine eigene AJAX-Aktion -
// er bekommt sie immer unveraendert.
add_filter("sr_get_full_slider_object", static function ($data) {
    $front = (defined("REST_REQUEST") && REST_REQUEST) || doing_action("wp_ajax_revslider_ajax_call_front") || doing_action("wp_ajax_nopriv_revslider_ajax_call_front");
    return $front ? djs_ml_slider_data($data) : $data;
}, 20);
// Das HTML einer Ebene
add_filter("revslider_layer_content", static function ($html) {
    return is_string($html) ? djs_ml_frame_html($html) : $html;
}, 20);

// Die Slider, wie das Frontend sie liest: Es sucht einen Slider zuerst in den Tabellen seiner
// Version (Einstellung "Engine") und dann in den anderen; Slider der Version 7, deren Umzug aus
// Version 6 nicht fertig ist, zeigt es aus Version 6. [alias => RevSliderSlider]
function djs_ml_sliders(): array {
    global $SR_GLOBALS;
    if (!class_exists("RevSliderSlider") || !is_array($SR_GLOBALS ?? null)) {
        return [];
    }
    $front = (int) ($SR_GLOBALS["front_version"] ?? 6);
    $before = $SR_GLOBALS["use_table_version"] ?? 6;
    $sliders = [];
    try {
        foreach ($front === 6 ? [6, 7] : [7, 6] as $version) {
            $SR_GLOBALS["use_table_version"] = $version;
            foreach ((array) (new RevSliderSlider())->get_sliders() as $slider) {
                $alias = (string) $slider->get_alias();
                if ($alias === "" || isset($sliders[$alias])) {
                    continue;
                }
                if ($version === 7 && method_exists($slider, "check_if_migration_done") && $slider->check_if_migration_done($slider->get_id()) === false) {
                    continue;
                }
                $sliders[$alias] = $slider;
            }
        }
    } catch (Throwable $error) {
        // Vertraegt eine Version von Slider Revolution das nicht, fuehrt die Seite keine Slider-Texte.
    } finally {
        $SR_GLOBALS["use_table_version"] = $before;
    }
    return $sliders;
}

// Die Texte aller Slider fuer die Seite "Einstellungen, Menues und Widgets" und den Export -
// so, wie sie gespeichert sind (ohne die Ersetzungen fuer die Ausgabe).
add_filter("djs_ml_frame_sources", function ($groups) {
    $groups = (array) $groups;
    $title = __("Sliders", DJS_ML_PLUGIN);
    foreach (djs_ml_sliders() as $slider) {
        ob_start();
        try {
            $data = $slider->get_full_slider_JSON(false, true, [], [], true, false);
        } catch (Throwable $error) {
            $data = null;
        } finally {
            ob_end_clean();
        }
        if (!is_array($data)) {
            continue;
        }
        $name = (string) $slider->get_title();
        djs_ml_slider_walk($data, static function (string $text, string $kind, string $slide) use (&$groups, $title, $name): string {
            $texts = $kind === "html" ? array_keys(DJS_ML_Translator::candidates($text)) : (djs_ml_is_prose($text) ? [$text] : []);
            foreach ($texts as $source) {
                $source = trim((string) $source);
                if ($source !== "") {
                    $groups["sliders"]["title"] = $title;
                    $groups["sliders"]["texts"][$source] ??= $name . ($slide !== "" ? ": " . $slide : "");
                }
            }
            return $text;
        }, true);
    }
    return $groups;
});
