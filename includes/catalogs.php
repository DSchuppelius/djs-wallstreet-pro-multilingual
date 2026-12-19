<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : catalogs.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Inhaltstypen mit eigenem Verzeichnis aus DJS-Wallstreet-Pro Post-Types: "Fehler und Loesungen" (ab 1.28.1),
// "Ratgeber" (ab 1.29.0) und "Mediathek" (ab 1.30.0). Was sie gemeinsam brauchen, steht hier: Suchbegriffe, Adresse und Titel der Uebersicht,
// Kurztext, Texte aus den Einstellungen, alte Adressen, uebernommene Beitraege. Was nur ein Typ hat, steht in
// seiner eigenen Datei (solutions.php). Ein Ratgeber braucht keine: Seine Schritte liest das Theme aus dem
// uebersetzten Inhalt, die Einteilung gibt die Hauptsprache vor. Die Mediathek auch nicht: Laufzeit, Sender und
// Frist sind in jeder Sprache dieselben.

function djs_ml_solution_type(): string {
    return defined("SOLUTION_POST_TYPE") ? SOLUTION_POST_TYPE : "wallstreet_solution";
}

function djs_ml_guide_type(): string {
    return defined("GUIDE_POST_TYPE") ? GUIDE_POST_TYPE : "wallstreet_guide";
}

function djs_ml_media_type(): string {
    return defined("MEDIA_POST_TYPE") ? MEDIA_POST_TYPE : "wallstreet_media";
}

/**
 * Die Typen nach dem Namen ihres Verzeichnisses (DJS_Network_Index).
 *   type     Inhaltstyp
 *   prefix   beginnt die Namen seiner Felder, Einstellungen und Hooks ("solution" - "solution_keywords",
 *            "djs_solution_archive_url", "DJS_SOLUTION_MIGRATION_PAGE")
 *   public   Funktion(WP_Post): Angaben eines Eintrags, darunter sein Kurztext
 *   fields   Funktion(): Felder seiner Einstellungsseite
 */
function djs_ml_catalogs(): array {
    return [
        "solutions" => ["type" => djs_ml_solution_type(), "prefix" => "solution", "public" => "djs_solutions_public_fields", "fields" => "djs_solution_settings_fields"],
        "guides" => ["type" => djs_ml_guide_type(), "prefix" => "guide", "public" => "djs_guides_public_fields", "fields" => "djs_guide_settings_fields"],
        "media" => ["type" => djs_ml_media_type(), "prefix" => "media", "public" => "djs_media_public_fields", "fields" => "djs_media_settings_fields"],
    ];
}

// Name des Typs fuer die Verwaltung. Erst ab init aufrufen: Er wird uebersetzt.
function djs_ml_catalog_label(string $name): string {
    return match ($name) {
        "guides" => __("Guides", DJS_ML_PLUGIN),
        "media" => __("Media Library", DJS_ML_PLUGIN),
        default => __("Errors & Solutions", DJS_ML_PLUGIN),
    };
}

// ---------- Felder ----------

// Suchbegriffe stehen wie bei den Tools bei den Angaben: Sie sind in jeder Sprache andere und zaehlen nicht
// zu den Texten, die eine Uebersetzung braucht.
add_filter("djs_ml_post_fields", static function (array $fields, $post): array {
    foreach ($post instanceof WP_Post ? djs_ml_catalogs() : [] as $catalog) {
        if ($post->post_type !== $catalog["type"]) {
            continue;
        }
        if ($fields["text"][1] === "" && function_exists($catalog["public"])) {
            $fields["text"][1] = (string) $catalog["public"]($post)["text"];
        }
        return $fields + ["keywords" => [__("Search terms", DJS_ML_PLUGIN), (string) get_post_meta($post->ID, $catalog["prefix"] . "_keywords", true), ""]];
    }
    return $fields;
}, 10, 2);

// ---------- Uebersicht ----------

// Uebersicht dieser Seite in der aufgerufenen Sprache
foreach (djs_ml_catalogs() as $djs_ml_catalog) {
    add_filter("djs_" . $djs_ml_catalog["prefix"] . "_archive_url", static fn($url) => djs_ml_is_translated_type($djs_ml_catalog["type"]) ? djs_ml_list_link($url) : $url, 20);
}
unset($djs_ml_catalog);

// Kurztext eines Eintrags ohne eigene Zusammenfassung: der Anfang seines uebersetzten Inhalts
add_filter("djs_network_index_i18n", static function ($i18n, $post, $name) {
    if (!isset(djs_ml_catalogs()[$name]) || !is_array($i18n) || !$post instanceof WP_Post || !function_exists("djs_tool_summary")) {
        return $i18n;
    }
    foreach ($i18n as $code => $fields) {
        $tr = $fields["text"] === "" ? djs_ml_translation($post->ID, (string) $code) : null;
        if (!$tr) {
            continue;
        }
        $copy = clone $post;
        $copy->post_excerpt = "";
        $copy->post_content = djs_ml_translate_content((string) $post->post_content, $tr, (string) $code);
        // djs_tool_summary merkt sich sein Ergebnis je Beitrag und Aenderungszeit
        $copy->post_modified_gmt .= " " . $code;
        $i18n[$code]["text"] = (string) djs_tool_summary($copy, 200);
    }
    return $i18n;
}, 15, 3);

add_filter("djs_network_index_site_i18n", static function ($i18n, $site, $name) {
    $catalog = djs_ml_catalogs()[$name] ?? null;
    if (!$catalog || !is_array($i18n)) {
        return $i18n;
    }
    foreach (array_keys($i18n) as $code) {
        $i18n[$code]["title"] = (string) (djs_ml_option_translations((string) $code, djs_ml_tool_options())[$catalog["prefix"] . "_archive_title"] ?? "");
    }
    return $i18n;
}, 20, 3);

// Texte aus den Einstellungen eines Typs: [schluessel => [beschriftung, art]]
function djs_ml_catalog_setting_texts(string $name): array {
    $fields = djs_ml_catalogs()[$name]["fields"];
    $texts = [];
    foreach (function_exists($fields) ? $fields() : [] as $section) {
        foreach ($section["fields"] as $key => $field) {
            if (in_array($field[0], ["text", "textarea"], true)) {
                $texts[$key] = [$section["title"] . ": " . $field[1], $field[0]];
            }
        }
    }
    return $texts;
}
// Erst zu init: Die Ueberschrift des Kastens wird uebersetzt. Die Option selbst hat schon tools.php angemeldet.
add_action("init", static function (): void {
    foreach (array_keys(djs_ml_catalogs()) as $name) {
        if (post_type_exists(djs_ml_catalogs()[$name]["type"])) {
            djs_ml_register_option_texts(djs_ml_tool_options(), djs_ml_catalog_label($name), static fn(): array => djs_ml_catalog_setting_texts($name));
        }
    }
}, 20);

// ---------- Alte Adressen ----------

// Die alte Adresse eines uebernommenen Beitrags (oder Tools) ist in der Hauptsprache gemerkt. Traegt die
// Uebersetzung einen eigenen Kurznamen, fuehrt auch er dorthin.
add_filter("djs_tool_redirect_path", static function ($path) {
    if (djs_ml_is_default() || !is_string($path) || $path === "") {
        return $path;
    }
    $slug = (string) substr((string) strrchr("/" . $path, "/"), 1);
    foreach (array_merge(array_column(djs_ml_catalogs(), "type"), [djs_ml_tool_type()]) as $type) {
        $post = djs_ml_is_translated_type($type) ? djs_ml_post_by_slug($slug, djs_ml_current(), $type) : null;
        if ($post && $post->post_name !== $slug) {
            return substr($path, 0, strlen($path) - strlen($slug)) . $post->post_name;
        }
    }
    return $path;
});

// ---------- Beitraege uebernehmen ----------

// Die Uebersetzung wandert mit dem Beitrag. Ihr Stand gilt je Inhaltstyp und haengt am Inhalt.
function djs_ml_catalog_refresh_states(int $post_id): void {
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        if (metadata_exists("post", $post_id, DJS_ML_META_PREFIX . $code)) {
            djs_ml_refresh_state($post_id, $code);
        }
    }
}
// "Fehler und Loesungen" aendern beim Uebernehmen den Inhalt, dort braucht es mehr (solutions.php).
foreach (["djs_solution_reverted", "djs_guide_migrated", "djs_guide_reverted", "djs_media_migrated", "djs_media_reverted"] as $djs_ml_hook) {
    add_action($djs_ml_hook, "djs_ml_catalog_refresh_states");
}
unset($djs_ml_hook);

// Beitraege sind uebersetzt, der neue Typ nicht: Ein uebernommener Beitrag verschwaende aus den weiteren
// Sprachen, bis jemand die Einstellung findet.
add_action("admin_notices", static function (): void {
    $page = sanitize_key($_GET["page"] ?? "");
    foreach ($page !== "" ? djs_ml_catalogs() : [] as $name => $catalog) {
        $pages = [];
        foreach (["_MIGRATION_PAGE", "_SETTINGS_PAGE"] as $constant) {
            $constant = "DJS_" . strtoupper($catalog["prefix"]) . $constant;
            $pages[] = defined($constant) ? constant($constant) : "";
        }
        if (!in_array($page, $pages, true) || !current_user_can("manage_options") || !djs_ml_extra_languages()
            || !djs_ml_is_translated_type("post") || djs_ml_is_translated_type($catalog["type"])) {
            continue;
        }
        $network = djs_ml_settings_source() === "network";
        $url = $network ? network_admin_url("settings.php?page=djs-ml-network") : admin_url("options-general.php?page=" . DJS_ML_SETTINGS_PAGE);
        printf('<div class="notice notice-warning"><p>%s %s</p></div>',
            /* translators: %s: name of a content type, e.g. "Guides" */
            esc_html(sprintf(__("This site translates posts, but not yet \"%s\": A post taken over now is no longer available in the further languages. Tick the content type in the language settings first; the translations of the posts are kept.", DJS_ML_PLUGIN), djs_ml_catalog_label($name))),
            !$network || current_user_can("manage_network_options") ? sprintf('<a href="%s">%s</a>', esc_url($url), esc_html__("Open the language settings", DJS_ML_PLUGIN)) : "");
    }
});
