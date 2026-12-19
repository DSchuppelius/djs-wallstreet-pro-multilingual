<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : access.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Wer was an den Uebersetzungen aendern darf. Eine Uebersetzung darf nichts auf die Seite bringen, was
// derselbe Nutzer im Inhalt nicht schreiben duerfte. Im Multisite hat nur der Super-Admin unfiltered_html:
// Mitarbeiter, Autoren, Redakteure und Administratoren einer Seite duerfen kein eigenes Script und kein
// ungefiltertes HTML einbringen - auch nicht ueber das Woerterbuch.
// - Sonderersetzungen ("code") greifen in die Scripts ein: nur mit unfiltered_html.
// - Uebersetzungen von Texten, die der Uebersetzer nicht selbst maskiert (DJS_ML_RAW_PLACES), laufen
//   ohne unfiltered_html durch den HTML-Filter, sobald sie ein "<" enthalten.
// - Texte aus Einstellungen tragen die Berechtigung ihrer Einstellung: Felder fuer Code (Analytics,
//   eigenes CSS) verlangen im Customizer unfiltered_html und hier ebenso.
// - Uebersetzen darf, wer den Beitrag bearbeiten und Beitraege des Typs veroeffentlichen darf. Sonst
//   ginge die Uebersetzung eines Mitarbeiters ungesehen online, sobald jemand den Beitrag freigibt.
// Die Kommandozeile (bin/, WP-CLI) laeuft mit den Rechten dessen, der den Server bedient: Die Scripts in
// bin/ setzen DJS_ML_CLI, bevor sie WordPress laden.

// Stellen eines Texts (DJS_ML_Translator::candidates, djs_ml_post_candidates), an denen der Uebersetzer
// die Uebersetzung nicht selbst maskiert: Zeichenketten im Script (es kann sie als HTML einsetzen),
// Angaben in Kurzcodes und Felder des Beitrags. Text ("html") und Attribute ("attr", "image") maskiert er,
// Felder mit reinem Text ("plain") maskiert, wer sie ausgibt.
const DJS_ML_RAW_PLACES = ["js", "shortcode", "meta"];

function djs_ml_is_cli(): bool {
    return PHP_SAPI === "cli" && (defined("DJS_ML_CLI") || (defined("WP_CLI") && WP_CLI));
}

// Darf der Nutzer ungefiltertes HTML und Script einbringen?
function djs_ml_user_trusted(): bool {
    return djs_ml_is_cli() || current_user_can("unfiltered_html");
}

// Darf der Nutzer die Uebersetzung dieses Beitrags aendern?
function djs_ml_may_translate(WP_Post $post): bool {
    $type = get_post_type_object($post->post_type);
    return current_user_can("edit_post", $post->ID) && current_user_can((string) ($type->cap->publish_posts ?? "publish_posts"));
}

// Sonderersetzungen, wie sie gespeichert werden: nur Paare aus Zeichenketten, ein leerer Ersatz faellt weg.
function djs_ml_code_pairs(array $code): array {
    return array_filter($code, static fn($value, $key) => is_string($value) && $value !== "" && (string) $key !== "", ARRAY_FILTER_USE_BOTH);
}

// Sonderersetzungen, die ein Speichern uebernimmt: mit unfiltered_html die gewuenschten, sonst bleiben die
// vorhandenen. Zweiter Wert: Wollte ein Nutzer ohne das Recht etwas daran aendern?
function djs_ml_code_for_user(array $wanted, array $have, bool $trusted): array {
    if ($trusted || djs_ml_code_pairs($wanted) === djs_ml_code_pairs($have)) {
        return [$wanted, false];
    }
    return [$have, true];
}

// Uebersetzung eines Texts aus dem Inhalt von einem Nutzer ohne unfiltered_html. $where: Stellen des
// Texts, leer = unbekannt (der Text steht nicht mehr im Inhalt). Ein "<", das keine Auszeichnung beginnt
// ("a < b"), wird vorher zu &lt; - der HTML-Filter machte daraus sonst ein Element.
function djs_ml_untrusted_string(string $text, array $where): string {
    if (strpos($text, "<") === false || ($where && !array_intersect($where, DJS_ML_RAW_PLACES))) {
        return $text;
    }
    return djs_ml_kses(wp_pre_kses_less_than($text));
}

// Uebersetzungen eines Beitrags fuer einen Nutzer ohne unfiltered_html filtern - nur die geaenderten:
// Eintraege, die schon so gespeichert sind, bleiben, wie sie sind (sie kamen von jemandem, der es durfte).
// $candidates: djs_ml_post_candidates() des Beitrags.
function djs_ml_untrusted_strings(array $strings, array $old, array $candidates): array {
    foreach ($strings as $source => $text) {
        if (is_string($text) && $text !== (string) ($old[$source] ?? "")) {
            $strings[$source] = djs_ml_untrusted_string($text, (array) ($candidates[(string) $source]["where"] ?? []));
        }
    }
    return $strings;
}

// Darf der Nutzer die Uebersetzung eines Felds aus den Einstellungen aendern?
// $field: [beschriftung, "text" | "textarea", berechtigung]. Ohne eigene Angabe gilt manage_options wie fuer
// die Seite der Texte.
function djs_ml_may_edit_field(array $field): bool {
    return djs_ml_is_cli() || current_user_can((string) ($field[2] ?? "manage_options"));
}
