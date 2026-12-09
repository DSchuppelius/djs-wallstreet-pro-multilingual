<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : forms.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Formulare von Contact Form 7: Beschriftungen, Platzhalter, Schaltflaeche und Meldungen laufen
// ueber das Woerterbuch der Menues und Widgets (frame.php) - ein Formular bleibt ein Formular.

const DJS_ML_SUBMIT_VALUE = '~(<input\b(?=[^>]*\btype=["\'](?:submit|button)["\'])[^>]*?\bvalue=)(["\'])(.*?)\2~is';

function djs_ml_form_html($html) {
    if (!is_string($html) || djs_ml_is_default() || (is_admin() && !wp_doing_ajax())) {
        return $html;
    }
    $html = (string) preg_replace_callback(DJS_ML_SUBMIT_VALUE, static function (array $m): string {
        $text = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, "UTF-8");
        $new = djs_ml_frame_text($text);
        return $new === $text ? $m[0] : $m[1] . $m[2] . esc_attr($new) . $m[2];
    }, $html);
    return djs_ml_frame_html($html);
}
add_filter("wpcf7_form_elements", "djs_ml_form_html", 20);
add_filter("wpcf7_display_message", "djs_ml_frame_text", 20);

// Die Texte aller Formulare fuer die Seite "Einstellungen, Menues und Widgets" und den Export.
add_filter("djs_ml_frame_sources", function ($groups) {
    if (!class_exists("WPCF7_ContactForm")) {
        return $groups;
    }
    $groups = (array) $groups;
    $title = __("Forms", DJS_ML_PLUGIN);
    $add = static function ($text, string $where) use (&$groups, $title): void {
        $text = is_string($text) ? trim($text) : "";
        if ($text !== "") {
            $groups["forms"]["title"] = $title;
            $groups["forms"]["texts"][$text] ??= $where;
        }
    };
    foreach ((array) WPCF7_ContactForm::find(["posts_per_page" => -1]) as $form) {
        try {
            $where = (string) $form->title();
            $html = (string) $form->form_elements();
            foreach (array_keys(DJS_ML_Translator::candidates($html)) as $text) {
                $add((string) $text, $where);
            }
            if (preg_match_all(DJS_ML_SUBMIT_VALUE, $html, $matches)) {
                foreach ($matches[3] as $value) {
                    $add(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, "UTF-8"), $where);
                }
            }
            foreach ((array) $form->prop("messages") as $message) {
                $add($message, $where);
            }
        } catch (Throwable $error) {
            continue;
        }
    }
    return $groups;
});

// ---------- Cookie-Hinweis des Plugins "GDPR Framework" ----------

// Seine Texte liegen je in einer eigenen Option. Leere Felder zeigen den Standardtext des Plugins,
// und der folgt der Sprache ueber dessen Sprachdatei.
add_action("init", function (): void {
    $fields = [
        "gdpr_header" => [__("Heading", DJS_ML_PLUGIN), "text"],
        "gdpr_popup_content" => [__("Message", DJS_ML_PLUGIN), "textarea"],
        "gdpr_popup_allow_text" => [__("Button to accept", DJS_ML_PLUGIN), "text"],
        "gdpr_popup_dismiss_text" => [__("Button to decline", DJS_ML_PLUGIN), "text"],
        "gdpr_popup_learnmore_text" => [__("Link to the policy", DJS_ML_PLUGIN), "text"],
    ];
    // Zuletzt angemeldet steht oben - deshalb rueckwaerts.
    foreach (array_reverse($fields, true) as $option => $field) {
        djs_ml_register_option_texts($option, __("Cookie notice", DJS_ML_PLUGIN), static fn(): array => djs_ml_option_source($option, "_") !== "" ? ["_" => $field] : []);
    }
}, 20);
