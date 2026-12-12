<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : frame.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Der Rahmen der Seite: Texte aus dem Customizer (Titel der Website, Texte von Theme und Plugins),
// Menues, Widgets, Autorentexte und die Adresse der Startseite.
// - Customizer-Texte liegen in Optionen und laufen ueber die Texte aus Einstellungen (options.php).
//   Welche Felder Text sind, weiss nur der Customizer: Das Plugin fragt ihn, wenn es die Texte braucht.
// - Menues, Widgets und Autorentexte fuehren ein gemeinsames Woerterbuch je Sprache:
//   Option djs_ml_strings_<sprache> = [text der hauptsprache => uebersetzung]

const DJS_ML_CUSTOMIZER_FIELDS = "djs_ml_customizer_fields";

// ---------- Customizer ----------

// Meldet der Customizer seine Felder an: alle Textfelder festhalten, die in einer Option oder den
// Theme-Einstellungen liegen. [option => [feld => [beschriftung, "text" | "textarea", berechtigung]]],
// Feld "_" = die Option selbst. Die Berechtigung ist die der Einstellung: Wer das Feld im Customizer nicht
// aendern darf (Analytics-Code verlangt unfiltered_html), darf auch seine Uebersetzung nicht aendern.
add_action("customize_register", function ($manager): void {
    if (!$manager instanceof WP_Customize_Manager || !current_user_can("customize")) {
        return;
    }
    $fields = [];
    foreach ($manager->controls() as $control) {
        $setting = $control->setting;
        if (!in_array($control->type, ["text", "textarea"], true) || !$setting instanceof WP_Customize_Setting || !in_array($setting->type, ["option", "theme_mod"], true)) {
            continue;
        }
        $data = $setting->id_data();
        $keys = (array) $data["keys"];
        if (count($keys) > 1 || ($setting->type === "theme_mod" && $keys)) {
            continue;
        }
        $option = $setting->type === "theme_mod" ? "theme_mods_" . get_option("stylesheet") : (string) $data["base"];
        $key = $setting->type === "theme_mod" ? (string) $data["base"] : ($keys ? (string) $keys[0] : "_");
        $section = $manager->get_section($control->section);
        $label = trim(wp_strip_all_tags((string) $control->label)) ?: $key;
        $fields[$option][$key] = [($section && $section->title !== "" ? wp_strip_all_tags($section->title) . ": " : "") . $label, $control->type, (string) ($setting->capability ?: "edit_theme_options")];
    }
    if ($fields && $fields !== get_option(DJS_ML_CUSTOMIZER_FIELDS)) {
        update_option(DJS_ML_CUSTOMIZER_FIELDS, $fields, false);
    }
}, PHP_INT_MAX);

// Den Customizer seine Felder anmelden lassen, ohne dass ihn jemand oeffnet - vor dem Bearbeiten, dem
// Export und dem Import der Texte. So sind Felder neuer Versionen von Theme und Plugins immer dabei.
function djs_ml_learn_customizer_fields(): void {
    global $wp_customize;
    // Nur im Backend und mit den Klassen des Customizers von Anfang an (admin/translate.php): Themes melden
    // ihre Felder sonst nicht oder nur zum Teil an.
    if (!is_admin() || !class_exists("WP_Customize_Control", false) || $wp_customize instanceof WP_Customize_Manager || did_action("customize_register") || !current_user_can("customize")) {
        return;
    }
    require_once ABSPATH . WPINC . "/class-wp-customize-manager.php";
    ob_start();
    try {
        $wp_customize = new WP_Customize_Manager();
        do_action("customize_register", $wp_customize);
    } catch (Throwable $e) {
        // Vertraegt ein Theme oder Plugin das nicht, gelten die zuletzt bekannten Felder.
    } finally {
        $wp_customize = null;
        ob_end_clean();
    }
    djs_ml_register_customizer_texts();
}

function djs_ml_customizer_fields(): array {
    $fields = get_option(DJS_ML_CUSTOMIZER_FIELDS, []);
    $fields = is_array($fields) ? $fields : [];
    // Bis 0.9.12 ohne Berechtigung festgehalten: bis zum naechsten Anmelden nur fuer Nutzer mit unfiltered_html.
    foreach ($fields as $option => $list) {
        foreach (is_array($list) ? $list : [] as $key => $field) {
            if (is_array($field) && !isset($field[2])) {
                $fields[$option][$key][2] = "unfiltered_html";
            }
        }
    }
    return $fields;
}

// Ist der Wert eines Textfelds Sprache? Adressen, Zahlen, Kuerzel und Listen von Kennungen sind es nicht.
function djs_ml_is_prose(string $value): bool {
    $value = trim($value);
    return $value !== "" && preg_match('~\\p{L}{2}~u', $value)
        && !preg_match('~^(https?:)?//\\S+$|^/\\S*$|^\\S+@\\S+\\.\\S+$|^[a-z]{2}([_-][A-Za-z]{2})?$|^[a-z0-9_-]+(\\s*,\\s*[a-z0-9_-]+)+$|^#[0-9a-f]{3,8}$~', $value);
}

// Die Customizer-Felder als Texte aus Einstellungen anmelden - nur die, in denen etwas steht:
// Leere Felder zeigen den Standardtext, und der folgt der Sprache von selbst.
function djs_ml_register_customizer_texts(): void {
    $registered = djs_ml_option_texts();
    foreach (djs_ml_customizer_fields() as $option => $fields) {
        if (!is_string($option) || !is_array($fields)) {
            continue;
        }
        // Felder, die schon ein anderer Teil fuer diese Option fuehrt (Toolbox), nicht doppelt zeigen.
        foreach ($registered as $group) {
            if ($group["option"] === $option) {
                $fields = array_diff_key($fields, (array) call_user_func($group["fields"]));
            }
        }
        if (!$fields) {
            continue;
        }
        $title = in_array($option, ["blogname", "blogdescription"], true) ? __("Website", DJS_ML_PLUGIN) : sprintf(__("Customizer: %s", DJS_ML_PLUGIN), $option);
        djs_ml_register_option_texts($option, $title, static function () use ($option, $fields): array {
            return array_filter($fields, static fn($key) => djs_ml_is_prose(djs_ml_option_source($option, (string) $key)), ARRAY_FILTER_USE_KEY);
        });
    }
}
add_action("init", "djs_ml_register_customizer_texts", 20);

// ---------- Woerterbuch fuer Menues und Widgets ----------

function djs_ml_frame_strings(string $lang): array {
    $strings = get_option("djs_ml_strings_" . $lang, []);
    $strings = djs_ml_unpack(is_array($strings) ? $strings : []);
    foreach ($strings as $source => $text) {
        // Bis 0.9.3 gespeicherte Saetze mit Auszeichnung: Der HTML-Filter hatte ihre Platzhalter maskiert.
        if (is_string($text) && strpos($text, "&lt;") !== false && preg_match('~<\d+>~', (string) $source)) {
            $strings[$source] = (string) preg_replace('~&lt;(/?\d+)&gt;~', '<$1>', $text);
        }
    }
    return $strings;
}

// Erlaubtes HTML wie in einem Beitrag; die Platzhalter eines Satzes (<1>...</1>) bleiben stehen.
function djs_ml_kses(string $text): string {
    $parts = preg_split('~(</?\d+>)~', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
    foreach ($parts as $i => $part) {
        $parts[$i] = $i % 2 ? $part : wp_kses_post($part);
    }
    return implode("", $parts);
}

function djs_ml_save_frame_strings(string $lang, array $strings): void {
    $clean = [];
    foreach ($strings as $source => $text) {
        $source = (string) $source;
        $text = trim((string) $text);
        if ($source !== "" && $text !== "" && DJS_ML_Translator::placeholders_match($source, $text)) {
            $clean[$source] = djs_ml_kses($text);
        }
    }
    update_option("djs_ml_strings_" . $lang, djs_ml_pack($clean));
}

// Ein einzelner Text (Menuepunkt, Titel eines Widgets) in der aufgerufenen Sprache.
function djs_ml_frame_text($text) {
    if (!is_string($text) || trim($text) === "" || djs_ml_is_default()) {
        return $text;
    }
    $strings = djs_ml_frame_strings(djs_ml_current());
    return $strings[trim($text)] ?? $text;
}

// HTML (Inhalt eines Widgets) in der aufgerufenen Sprache, Verweise eingeschlossen.
function djs_ml_frame_html($html) {
    if (!is_string($html) || trim($html) === "" || djs_ml_is_default() || (is_admin() && !wp_doing_ajax())) {
        return $html;
    }
    $lang = djs_ml_current();
    $strings = djs_ml_frame_strings($lang);
    if ($strings) {
        $languages = djs_ml_languages();
        $html = DJS_ML_Translator::translate($html, $strings, $languages[djs_ml_default()]["tag"], $languages[$lang]["tag"]);
    }
    return djs_ml_localize_links($html, $lang);
}

// Alle Texte des Woerterbuchs (Menues, Widgets, Autoren; weitere ueber den Filter): [gruppe => ["title" => ..., "texts" => [text => wo]]]
function djs_ml_frame_sources(): array {
    $groups = [];
    $add = static function (string $group, string $title, $text, string $where) use (&$groups): void {
        $text = is_string($text) ? trim($text) : "";
        if ($text !== "") {
            $groups[$group]["title"] = $title;
            $groups[$group]["texts"][$text] ??= $where;
        }
    };
    foreach (wp_get_nav_menus() as $menu) {
        foreach ((array) wp_get_nav_menu_items($menu->term_id, ["post_status" => "publish"]) as $item) {
            // Ohne eigene Beschriftung folgt der Punkt dem Titel seines Ziels - und der ist dort uebersetzt.
            $add("menus", __("Menus", DJS_ML_PLUGIN), $item->post_title, $menu->name);
            $add("menus", __("Menus", DJS_ML_PLUGIN), $item->attr_title, $menu->name);
            $add("menus", __("Menus", DJS_ML_PLUGIN), $item->description, $menu->name);
        }
    }
    global $wp_registered_sidebars;
    foreach ((array) wp_get_sidebars_widgets() as $sidebar => $widgets) {
        if ($sidebar === "wp_inactive_widgets" || !is_array($widgets)) {
            continue;
        }
        $where = (string) ($wp_registered_sidebars[$sidebar]["name"] ?? $sidebar);
        foreach ($widgets as $id) {
            if (!preg_match('~^(.+)-(\d+)$~', (string) $id, $m)) {
                continue;
            }
            $instance = get_option("widget_" . $m[1], [])[(int) $m[2]] ?? null;
            if (!is_array($instance)) {
                continue;
            }
            foreach (djs_ml_widget_texts($instance, $m[1]) as $text) {
                $add("widgets", __("Widgets", DJS_ML_PLUGIN), $text, $where);
            }
        }
    }
    // Autorentexte - nur von Autoren, von denen ein uebersetzter Inhalt erscheint. Gelesen wird das Profil
    // selbst: Der Filter unten wuerde einen schon uebersetzten Text liefern, wenn der Export ueber AJAX laeuft.
    $types = djs_ml_post_types();
    foreach ($types ? get_users(["has_published_posts" => $types, "fields" => ["ID", "display_name"]]) : [] as $user) {
        $bio = get_user_meta((int) $user->ID, "description", true);
        foreach (array_keys(DJS_ML_Translator::candidates(is_string($bio) ? $bio : "")) as $text) {
            $add("authors", __("Authors", DJS_ML_PLUGIN), (string) $text, (string) $user->display_name);
        }
    }
    return (array) apply_filters("djs_ml_frame_sources", $groups);
}

// ---------- Menues ----------

add_filter("wp_get_nav_menu_items", function ($items) {
    if (djs_ml_is_default() || (is_admin() && !wp_doing_ajax()) || !is_array($items)) {
        return $items;
    }
    $lang = djs_ml_current();
    foreach ($items as $item) {
        if (!is_object($item)) {
            continue;
        }
        if (isset($item->post_title) && $item->post_title !== "" && isset($item->title)) {
            $item->title = djs_ml_frame_text($item->title);
        }
        foreach (["attr_title", "description"] as $field) {
            if (!empty($item->$field)) {
                $item->$field = djs_ml_frame_text($item->$field);
            }
        }
        if (($item->type ?? "") === "custom" && !empty($item->url) && $item->url[0] !== "#") {
            $item->url = djs_ml_internal_url($item->url, $lang);
        }
    }
    return $items;
}, 20);

// ---------- Widgets ----------

add_filter("widget_title", "djs_ml_frame_text", 20);
add_filter("widget_text", "djs_ml_frame_html", 5);
add_filter("widget_custom_html_content", "djs_ml_frame_html", 5);
add_filter("widget_block_content", "djs_ml_frame_html", 20);

// ---------- Autoren ----------

// Der Autorentext aus dem Profil ("Biografische Angaben"): Autorenkasten unter den Beitraegen,
// Einleitung und Beschreibung der Autorenseite. Alle lesen ihn ueber get_the_author_meta("description").
// Das Profil gilt im ganzen Netzwerk, die Uebersetzung je Site - wie die Texte von Menues und Widgets.
add_filter("get_the_author_description", "djs_ml_frame_html", 20);

// ---------- Startseite ----------

// Gibt es die Startseite in der Sprache? Feste Seite: wenn sie uebersetzt ist. Sonst: wenn Beitraege uebersetzt werden.
function djs_ml_home_available(string $lang): bool {
    if ($lang === djs_ml_default()) {
        return true;
    }
    $front = get_option("show_on_front") === "page" ? (int) get_option("page_on_front") : 0;
    $available = $front ? (djs_ml_is_translated_type("page") && (bool) djs_ml_translation($front, $lang)) : djs_ml_is_translated_type("post");
    return (bool) apply_filters("djs_ml_home_available", $available, $lang);
}

// Schriftgroesse und Farbschema des Besuchers (Theme ab 3.48.7): Mit Sprachen als Subdomain gilt die
// Einstellung fuer die gemeinsame Domain - sonst haette jede Sprachfassung ihre eigene, und dieselbe
// Seite saehe je Sprache verschieden gross aus.
add_filter("djs_prefs_cookie_domain", static fn($domain) => djs_ml_shared_host((string) djs_ml_state()["home"], djs_ml_mode(), (bool) djs_ml_extra_languages()) ?: $domain);

// home_url("/") fuehrt zur Startseite der Sprache: Logo, Suchformular. Nur mit dem Schraegstrich -
// home_url() ohne Pfad nutzt WordPress selbst, um Adressen zu zerlegen.
add_filter("home_url", function ($url, $path, $scheme) {
    static $busy = false;
    if ($busy || !is_string($url) || $path !== "/" || in_array($scheme, ["rest", "login", "login_post", "admin", "rpc"], true)
        || !did_action("wp_loaded") || (is_admin() && !wp_doing_ajax()) || djs_ml_is_default()) {
        return $url;
    }
    $busy = true;
    $lang = djs_ml_current();
    if (djs_ml_home_available($lang)) {
        $url = djs_ml_base($lang) . "/";
    }
    $busy = false;
    return $url;
}, 20, 3);
