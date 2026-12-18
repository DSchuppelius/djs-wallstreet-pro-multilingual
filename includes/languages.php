<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : languages.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Sprachen: welche es gibt, welche diese Seite fuehrt, wo die Sprache in der Adresse steht.

// Bekannte Sprachen: Kuerzel => [Sprachdatei von WordPress, Kennung fuer Zahlen und hreflang, Eigenname].
function djs_ml_known_languages(): array {
    static $known = null;
    if ($known === null) {
        $known = (array) apply_filters("djs_ml_known_languages", [
            "de" => ["locale" => "de_DE", "tag" => "de-DE", "name" => "Deutsch"],
            "en" => ["locale" => "en_US", "tag" => "en-US", "name" => "English"],
            "fr" => ["locale" => "fr_FR", "tag" => "fr-FR", "name" => "Français"],
            "es" => ["locale" => "es_ES", "tag" => "es-ES", "name" => "Español"],
            "it" => ["locale" => "it_IT", "tag" => "it-IT", "name" => "Italiano"],
            "nl" => ["locale" => "nl_NL", "tag" => "nl-NL", "name" => "Nederlands"],
            "pt" => ["locale" => "pt_PT", "tag" => "pt-PT", "name" => "Português"],
            "da" => ["locale" => "da_DK", "tag" => "da-DK", "name" => "Dansk"],
            "sv" => ["locale" => "sv_SE", "tag" => "sv-SE", "name" => "Svenska"],
            "pl" => ["locale" => "pl_PL", "tag" => "pl-PL", "name" => "Polski"],
            "tr" => ["locale" => "tr_TR", "tag" => "tr-TR", "name" => "Türkçe"],
        ]);
    }
    return $known;
}

// "types": Inhaltstypen, die uebersetzt werden (ohne Angabe nur die Tools - der Stand vor 0.5.0).
// "complete": Typen, deren Uebersetzung erst erscheint, wenn jeder Text des Inhalts uebersetzt ist.
function djs_ml_settings_clean($settings): array {
    $settings = is_array($settings) ? $settings : [];
    $list = static fn($value): array => array_values(array_unique(array_filter(array_map("sanitize_key", (array) $value))));
    return [
        "mode" => ($settings["mode"] ?? "") === "subdomain" ? "subdomain" : "directory",
        "languages" => $list($settings["languages"] ?? []),
        "types" => isset($settings["types"]) ? $list($settings["types"]) : [defined("TOOL_POST_TYPE") ? TOOL_POST_TYPE : "wallstreet_tool"],
        "complete" => $list($settings["complete"] ?? []),
    ];
}

// Einstellungen des Netzwerks oder null: nicht im Netzwerk oder dort nichts festgelegt.
function djs_ml_network_settings(): ?array {
    if (!is_multisite()) {
        return null;
    }
    $settings = get_site_option(DJS_ML_NETWORK_OPTION, null);
    return is_array($settings) ? djs_ml_settings_clean($settings) : null;
}

// Woher diese Seite ihre Einstellungen nimmt: "network" - solange das Netzwerk welche festlegt und
// die Seite nicht ausdruecklich eigene fuehrt ("own") - oder "site".
function djs_ml_settings_source(): string {
    $own = get_option(DJS_ML_OPTION, []);
    return djs_ml_network_settings() !== null && empty($own["own"]) ? "network" : "site";
}

function djs_ml_settings(): array {
    return djs_ml_settings_source() === "network" ? (array) djs_ml_network_settings() : djs_ml_settings_clean(get_option(DJS_ML_OPTION, []));
}

// Sprache der Inhalte: die Sprache, in der die Seite laeuft (Einstellungen > Allgemein).
// Bewusst aus der Option gelesen, nicht ueber get_locale() - das filtert dieses Plugin selbst.
function djs_ml_site_locale(): string {
    $locale = (string) get_option("WPLANG", "");
    if ($locale === "" && is_multisite()) {
        $locale = (string) get_site_option("WPLANG", "");
    }
    return $locale !== "" ? $locale : "en_US";
}

// Sprachen dieser Seite: Kuerzel => Angaben. Die erste ist die Hauptsprache.
function djs_ml_languages(): array {
    static $languages = null;
    if ($languages !== null) {
        return $languages;
    }
    $known = djs_ml_known_languages();
    $locale = djs_ml_site_locale();
    $default = strtolower(substr($locale, 0, 2));
    $languages = [$default => ["locale" => $locale, "tag" => str_replace("_", "-", $locale), "name" => $known[$default]["name"] ?? $locale]];
    foreach (djs_ml_settings()["languages"] as $code) {
        if ($code !== $default && isset($known[$code])) {
            $languages[$code] = $known[$code];
        }
    }
    return $languages = (array) apply_filters("djs_ml_languages", $languages);
}

function djs_ml_default(): string {
    return (string) array_key_first(djs_ml_languages());
}

// Die weiteren Sprachen, ohne die Hauptsprache.
function djs_ml_extra_languages(): array {
    return array_slice(djs_ml_languages(), 1, null, true);
}

// Wo steht die Sprache in der Adresse? "directory": example.org/en/...  "subdomain": en.example.org/...
function djs_ml_mode(): string {
    return defined("DJS_ML_MODE") ? (DJS_ML_MODE === "subdomain" ? "subdomain" : "directory") : djs_ml_settings()["mode"];
}

// Domain, die alle Sprachfassungen einer Website teilen - nur mit Sprachen als Subdomain:
// example.org fuer www.example.org und en.example.org. Leer, wenn es keine gemeinsame braucht.
function djs_ml_shared_host(string $home, string $mode, bool $has_languages): string {
    if ($mode !== "subdomain" || !$has_languages) {
        return "";
    }
    $host = strtolower((string) parse_url($home, PHP_URL_HOST));
    $host = (string) preg_replace('~^www\.~', "", $host);
    // Eine IP-Adresse oder ein Name ohne Punkt hat keine Subdomains
    return str_contains($host, ".") && !filter_var($host, FILTER_VALIDATE_IP) ? $host : "";
}

// Gehoert die aufgerufene Domain $request (Host-Kopf, ggf. mit Port) zur Domain $host einer Sprache?
// Gross- und Kleinschreibung zaehlen nicht, der Standard-Port (:80, :443) auch nicht - wie im Drop-in und
// bei Caches, die die Domain ohne Port fuehren. $port: eigener Port der Website, sonst null.
function djs_ml_host_matches(string $request, string $host, ?int $port = null): bool {
    $request = strtolower(trim($request));
    if (!$port) {
        $request = (string) preg_replace('~:(80|443)$~', "", $request);
    }
    return $host !== "" && $request === strtolower($host) . ($port ? ":" . $port : "");
}

// Adresse ohne die Parameter, die nicht bestimmen, was die Seite zeigt. $keep: die Namen, die bleiben
// (bei Feldern wie a[]=1 zaehlt der Name vor der Klammer). Der Anker faellt weg, die verbliebenen
// Parameter bleiben unveraendert in ihrer Reihenfolge. Fuer hreflang: Suchmaschinen erwarten dort die
// kanonische Adresse jeder Sprachfassung, nicht die zufaellig aufgerufene mit utm_source, Cache-Umgehung
// oder den Eingaben eines Tools.
function djs_ml_strip_query(string $url, array $keep): string {
    $url = explode("#", $url, 2)[0];
    $parts = explode("?", $url, 2);
    if (count($parts) < 2) {
        return $url;
    }
    $kept = [];
    foreach (explode("&", $parts[1]) as $pair) {
        $name = (string) preg_replace('~\[.*$~s', "", urldecode(explode("=", $pair, 2)[0]));
        if ($name !== "" && in_array($name, $keep, true)) {
            $kept[] = $pair;
        }
    }
    return $parts[0] . ($kept ? "?" . implode("&", $kept) : "");
}

// Inhaltstypen, die diese Seite uebersetzt (nur solche, die es gibt). Erst ab "init" vollstaendig.
function djs_ml_post_types(): array {
    return array_values(array_filter((array) apply_filters("djs_ml_post_types", djs_ml_settings()["types"]), "post_type_exists"));
}

function djs_ml_is_translated_type($type): bool {
    return is_string($type) && in_array($type, djs_ml_post_types(), true);
}

// Erscheint die Uebersetzung eines Typs erst, wenn sie vollstaendig ist?
function djs_ml_complete_only(string $type): bool {
    return in_array($type, djs_ml_settings()["complete"], true);
}

// Inhaltstypen, die sich zur Uebersetzung anbieten: oeffentliche, ohne Anhaenge.
function djs_ml_available_post_types(): array {
    $types = get_post_types(["public" => true], "objects");
    unset($types["attachment"]);
    return $types;
}

// Taxonomien der uebersetzten Typen (Kategorien, Schlagwoerter, Bereiche der Toolbox ...).
function djs_ml_taxonomies(): array {
    $taxonomies = [];
    foreach (djs_ml_post_types() as $type) {
        foreach (get_object_taxonomies($type, "objects") as $name => $taxonomy) {
            if ($taxonomy->public && $name !== "post_format") {
                $taxonomies[$name] = true;
            }
        }
    }
    return (array) apply_filters("djs_ml_taxonomies", array_keys($taxonomies));
}
