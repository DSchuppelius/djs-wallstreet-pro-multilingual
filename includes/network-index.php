<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : network-index.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Verzeichnisse des Post-Types-Plugins ueber alle Seiten eines Netzwerks (DJS_Network_Index, ab 1.28.1):
// Sprachfelder der Eintraege und der Seite. Das gilt fuer jeden Inhaltstyp, der so ein Verzeichnis fuehrt;
// was ein Typ ausserdem braucht, steht in seiner eigenen Datei (solutions.php). Der Katalog der Tools
// ist aelter und hat eigene Anschluesse (tools.php).

// Die Verzeichnisse dieser Anfrage; $type: nur die eines Inhaltstyps.
function djs_ml_network_indexes(?string $type = null): array {
    $all = class_exists("DJS_Network_Index") ? DJS_Network_Index::all() : [];
    return $type === null ? $all : array_filter($all, static fn($index) => method_exists($index, "post_type") && $index->post_type() === $type);
}

// Ein Verzeichnis gilt fuer alle Sprachen und wird in der Hauptsprache gebaut - auch wenn der Aufruf,
// der es ausloest, eine andere Sprache traegt.
function djs_ml_index_build_start(): void {
    djs_ml_state(["neutral" => djs_ml_state()["neutral"] + 1]);
}
function djs_ml_index_build_end(): void {
    djs_ml_state(["neutral" => max(0, djs_ml_state()["neutral"] - 1)]);
}
add_action("djs_network_index_before_build", "djs_ml_index_build_start");
add_action("djs_network_index_after_build", "djs_ml_index_build_end");

// Sprachfelder eines Beitrags: [sprache => [title, url, text, keywords]]
add_filter("djs_network_index_i18n", static function ($i18n, $post) {
    $i18n = (array) $i18n;
    if (!$post instanceof WP_Post || !djs_ml_is_translated_type($post->post_type)) {
        return $i18n;
    }
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        $tr = djs_ml_translation($post->ID, $code);
        if ($tr) {
            $i18n[$code] = ["title" => $tr["title"], "url" => djs_ml_post_url($post, $code), "text" => $tr["text"], "keywords" => $tr["keywords"]] + (array) ($i18n[$code] ?? []);
        }
    }
    return $i18n;
}, 10, 2);

// Sprachfelder der Seite: die Adresse der Uebersicht je Sprache
add_filter("djs_network_index_site_i18n", static function ($i18n, $site, $name) {
    $i18n = (array) $i18n;
    $index = djs_ml_network_indexes()[$name] ?? null;
    $type = $index && method_exists($index, "post_type") ? $index->post_type() : "";
    if (!is_array($site) || !is_string($site["archive"] ?? null) || $site["archive"] === "" || !djs_ml_is_translated_type($type)) {
        return $i18n;
    }
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        $i18n[$code]["archive"] = djs_ml_url($site["archive"], $code);
    }
    return $i18n;
}, 10, 3);

// Aendert sich eine Uebersetzung, gehoert sie ins Verzeichnis.
function djs_ml_network_indexes_outdated(?string $type = null): void {
    foreach (djs_ml_network_indexes($type) as $index) {
        $index->schedule();
    }
}
add_action("djs_ml_translation_saved", static function (int $post_id): void {
    djs_ml_network_indexes_outdated((string) get_post_type($post_id));
});
add_action("djs_ml_term_translation_saved", static function (): void {
    djs_ml_network_indexes_outdated();
});
add_action("djs_ml_option_texts_saved", static function (): void {
    djs_ml_network_indexes_outdated();
});

// Andere Sprachen oder eine andere Adressform: Die Adressen stimmen nicht mehr. Neu gebaut wird beim
// naechsten Aufruf (nicht in diesem - hier gelten noch die alten Einstellungen).
function djs_ml_network_indexes_drop(bool $whole_network = false): void {
    $sites = $whole_network && is_multisite() ? array_map("intval", get_sites(["fields" => "ids", "number" => 0])) : [];
    foreach (djs_ml_network_indexes() as $index) {
        $index->drop($sites);
    }
}
foreach (["update_option_", "add_option_"] as $djs_ml_hook) {
    add_action($djs_ml_hook . DJS_ML_OPTION, static function (): void {
        djs_ml_network_indexes_drop();
    });
}
unset($djs_ml_hook);
add_action("djs_ml_network_settings_saved", static function (): void {
    djs_ml_network_indexes_drop(true);
});
