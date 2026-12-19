<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : routing.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Sprache der Anfrage: aus der Adresse lesen, Adressen in eine Sprache umschreiben, Sprachdatei
// umschalten, hreflang ausgeben. Welche Ansichten es in welcher Sprache gibt, wissen die Teile,
// die Inhalte uebersetzen (tools.php) - sie melden sie ueber den Filter djs_ml_alternates.

// Zustand der Anfrage: "lang" = Sprache der Adresse ("" = Hauptsprache), "home" = Startadresse der
// Hauptsprache, "request" = aufgerufener Pfad ohne Sprache, "neutral" = siehe djs_ml_neutral().
function djs_ml_state(?array $set = null): array {
    static $state = ["lang" => "", "home" => "", "request" => "", "neutral" => 0];
    if ($set !== null) {
        $state = $set + $state;
    }
    return $state;
}

function djs_ml_current(): string {
    $state = djs_ml_state();
    return $state["lang"] !== "" && !$state["neutral"] ? $state["lang"] : djs_ml_default();
}

function djs_ml_is_default(): bool {
    return djs_ml_current() === djs_ml_default();
}

// Etwas so ausfuehren, als waere die Hauptsprache aufgerufen: Adressen und Titel kommen
// unuebersetzt und auf der Hauptdomain. Noetig ueberall, wo Daten fuer alle Sprachen entstehen
// (Katalog-Index, Adresse der deutschen Fassung).
function djs_ml_neutral(callable $callback) {
    $depth = djs_ml_state()["neutral"];
    djs_ml_state(["neutral" => $depth + 1]);
    try {
        return $callback();
    } finally {
        djs_ml_state(["neutral" => $depth]);
    }
}

// Startadresse einer Sprache, ohne Schraegstrich am Ende.
function djs_ml_base(string $lang): string {
    $home = djs_ml_state()["home"];
    if ($lang === djs_ml_default() || !isset(djs_ml_languages()[$lang])) {
        return $home;
    }
    if (djs_ml_mode() === "directory") {
        return $home . "/" . $lang;
    }
    $parts = wp_parse_url($home);
    $host = preg_replace('~^www\.~i', "", (string) ($parts["host"] ?? ""));
    return ($parts["scheme"] ?? "https") . "://" . $lang . "." . $host . (isset($parts["port"]) ? ":" . $parts["port"] : "") . ($parts["path"] ?? "");
}

function djs_ml_url_within(string $url, string $base): bool {
    return $url === $base || strpos($url, $base . "/") === 0 || strpos($url, $base . "?") === 0 || strpos($url, $base . "#") === 0;
}

// Gehoert die Adresse zu dieser Website, gleich in welcher Sprache?
function djs_ml_is_own_url(string $url): bool {
    foreach (array_keys(djs_ml_languages()) as $code) {
        if (djs_ml_url_within($url, djs_ml_base($code))) {
            return true;
        }
    }
    return false;
}

// Eine Adresse dieser Seite in die Fassung einer Sprache umschreiben. Fremde Adressen bleiben.
function djs_ml_url(string $url, string $lang): string {
    $home = djs_ml_base(djs_ml_default());
    foreach (array_keys(djs_ml_extra_languages()) as $code) {
        $base = djs_ml_base($code);
        if (djs_ml_url_within($url, $base)) {
            $url = $home . substr($url, strlen($base));
            break;
        }
    }
    if ($lang === djs_ml_default() || !djs_ml_url_within($url, $home)) {
        return $url;
    }
    return djs_ml_base($lang) . substr($url, strlen($home));
}

// Die gerade aufgerufene Adresse in der Hauptsprache.
function djs_ml_request_url(): string {
    return djs_ml_base(djs_ml_default()) . djs_ml_state()["request"];
}

function djs_ml_swap_host(string $url, string $lang): string {
    $from = (string) wp_parse_url(djs_ml_state()["home"], PHP_URL_HOST);
    $to = (string) wp_parse_url(djs_ml_base($lang), PHP_URL_HOST);
    return $from === "" ? $url : (string) preg_replace('~^(https?://)' . preg_quote($from, "~") . '(?=[:/?#]|$)~i', '${1}' . $to, $url);
}

function djs_ml_is_background_request(string $uri): bool {
    $path = (string) strtok($uri, "?");
    return str_contains($path, "/" . rest_get_url_prefix() . "/") || str_ends_with($path, "/admin-ajax.php") || isset($_GET["rest_route"]);
}

// Sprache frueh aus der Anfrage lesen - vor dem Theme und bevor WordPress die Adresse aufloest.
function djs_ml_detect(): void {
    $home = untrailingslashit((string) get_option("home"));
    djs_ml_state(["home" => $home]);
    $uri = (string) ($_SERVER["REQUEST_URI"] ?? "/");
    $home_path = rtrim((string) wp_parse_url($home, PHP_URL_PATH), "/");
    $lang = "";

    if (djs_ml_mode() === "subdomain") {
        // Im Multisite ordnet dropin/sunrise.php die Sprach-Domain der Seite zu und merkt sich die aufgerufene.
        $host = strtolower((string) (defined("DJS_ML_ORIGINAL_HOST") ? DJS_ML_ORIGINAL_HOST : ($_SERVER["HTTP_HOST"] ?? "")));
        $port = wp_parse_url($home, PHP_URL_PORT);
        foreach (array_keys(djs_ml_extra_languages()) as $code) {
            if (djs_ml_host_matches($host, (string) wp_parse_url(djs_ml_base($code), PHP_URL_HOST), $port ? (int) $port : null)) {
                $lang = $code;
            }
        }
        if ($lang !== "") {
            // Auf der Sprach-Domain zeigt alles auf diese Domain: gleiche Herkunft fuer Schriften, AJAX
            // und Cookies. Die Adressen von wp-content stehen schon fest, bevor Plugins laden -
            // deshalb zusaetzlich einzeln.
            $swap = static fn($value) => is_string($value) && !djs_ml_state()["neutral"] ? djs_ml_swap_host($value, $lang) : $value;
            foreach (["option_home", "option_siteurl", "content_url", "plugins_url", "theme_root_uri", "template_directory_uri", "stylesheet_directory_uri", "style_loader_src", "script_loader_src", "wp_get_attachment_url"] as $hook) {
                add_filter($hook, $swap, 20);
            }
            add_filter("upload_dir", static function ($dirs) use ($swap) {
                foreach (["url", "baseurl"] as $key) {
                    $dirs[$key] = $swap($dirs[$key] ?? "");
                }
                return $dirs;
            }, 20);
        }
    } else {
        // Verzeichnis: Die Sprache steht vorn im Pfad - bei Seiten und bei REST (Scripts haengen ihre Pfade
        // an die Basis von REST an; eine Sprache als Parameter wuerde dabei zerschnitten).
        foreach (is_admin() ? [] : array_keys(djs_ml_extra_languages()) as $code) {
            $prefix = $home_path . "/" . $code;
            if (!preg_match('~^' . preg_quote($prefix, "~") . '(?=/|\?|$)~', $uri)) {
                continue;
            }
            $lang = $code;
            $rest = (string) substr($uri, strlen($prefix));
            $uri = $home_path . ($rest === "" || $rest[0] !== "/" ? "/" : "") . $rest;
            // WordPress loest die Adresse ohne Sprachkuerzel auf - alle Regeln gelten unveraendert.
            $_SERVER["REQUEST_URI"] = $uri;
            // Manche Server reichen den Pfad zusaetzlich als PATH_INFO durch; WordPress zieht ihn dann vor.
            // Liegt die Seite in einem Verzeichnis (Multisite), steht es davor.
            if (!empty($_SERVER["PATH_INFO"]) && preg_match('~^(' . preg_quote($home_path, "~") . ')?/' . preg_quote($code, "~") . '(?=/|$)~', (string) $_SERVER["PATH_INFO"], $m)) {
                $_SERVER["PATH_INFO"] = $m[1] . (substr((string) $_SERVER["PATH_INFO"], strlen($m[0])) ?: "/");
            }
            break;
        }
        if ($lang === "" && djs_ml_is_background_request($uri)) {
            // AJAX (und REST ohne Sprache im Pfad) hat eine feste Adresse - die Seite gibt ihre Sprache mit.
            $code = sanitize_key($_GET["djs_lang"] ?? "");
            $lang = isset(djs_ml_extra_languages()[$code]) ? $code : "";
        }
    }
    djs_ml_state(["lang" => $lang, "request" => (string) substr($uri, strlen($home_path))]);
}
djs_ml_detect();

// Texte von Theme und Plugins in der Sprache der Adresse. Das Backend bleibt in seiner Sprache.
function djs_ml_locale($locale) {
    if (djs_ml_is_default() || (is_admin() && !wp_doing_ajax())) {
        return $locale;
    }
    return djs_ml_languages()[djs_ml_current()]["locale"];
}
add_filter("locale", "djs_ml_locale", 20);
add_filter("determine_locale", "djs_ml_locale", 20);

// Verzeichnis: AJAX nimmt die Sprache als Parameter mit, REST traegt sie vorn im Pfad wie die Seiten
// (auf einer Subdomain tragen beide sie in der Domain). Ohne schoene Permalinks (?rest_route=) bleibt
// auch fuer REST nur der Parameter.
function djs_ml_background_url($url) {
    if (djs_ml_is_default() || djs_ml_mode() !== "directory" || !is_string($url)) {
        return $url;
    }
    return add_query_arg("djs_lang", djs_ml_current(), $url);
}
add_filter("rest_url", static function ($url) {
    if (djs_ml_is_default() || djs_ml_mode() !== "directory" || !is_string($url) || strpos($url, "rest_route=") !== false) {
        return djs_ml_background_url($url);
    }
    $localized = djs_ml_url($url, djs_ml_current());
    return $localized !== $url ? $localized : djs_ml_background_url($url);
}, 20);
add_filter("admin_url", static fn($url, $path) => is_string($path) && str_starts_with($path, "admin-ajax.php") ? djs_ml_background_url($url) : $url, 20, 2);

// Die Adresse traegt die Sprache - WordPress soll sie nicht "berichtigen".
add_filter("redirect_canonical", static fn($url) => djs_ml_is_default() ? $url : false, 20);

add_filter("allowed_redirect_hosts", function (array $hosts): array {
    foreach (array_keys(djs_ml_languages()) as $code) {
        $hosts[] = (string) wp_parse_url(djs_ml_base($code), PHP_URL_HOST);
    }
    return array_values(array_unique(array_filter($hosts)));
});

// Sprachfassungen der aktuellen Ansicht: [kuerzel => adresse]. Ohne Eintrag fuer eine Sprache
// gibt es die Ansicht dort nicht. Auch die Grundlage fuer den Sprachumschalter des Themes.
function djs_ml_alternates(): array {
    static $alternates = null;
    if ($alternates === null) {
        if (!did_action("wp")) {
            return [];
        }
        $alternates = array_filter((array) apply_filters("djs_ml_alternates", [], djs_ml_request_url()), "is_string");
    }
    return $alternates;
}

// Fuer den Sprachumschalter: alle Sprachen der Seite mit der Adresse der aktuellen Ansicht.
// Gibt es die Ansicht in einer Sprache nicht ("available" => false), fuehrt der Eintrag zum
// Einstieg dieser Sprache (Filter djs_ml_language_home, z. B. die Toolbox); ohne Einstieg ist
// "url" leer. Leeres Ergebnis: Die Seite fuehrt nur eine Sprache.
function djs_ml_switcher(): array {
    $alternates = djs_ml_alternates();
    $default = djs_ml_default();
    $items = [];
    foreach (djs_ml_languages() as $code => $language) {
        $available = isset($alternates[$code]) || $code === $default;
        $url = $alternates[$code] ?? ($code === $default ? djs_ml_request_url() : (string) apply_filters("djs_ml_language_home", "", $code));
        $items[$code] = [
            "code" => $code,
            "name" => $language["name"],
            "tag" => $language["tag"],
            "url" => $url,
            "current" => $code === djs_ml_current(),
            "available" => $available,
        ];
    }
    return count($items) > 1 ? $items : [];
}

// Eine Ansicht, die es in der aufgerufenen Sprache nicht gibt, fuehrt zur Hauptsprache.
add_action("template_redirect", function (): void {
    if (djs_ml_is_default() || is_admin()) {
        return;
    }
    $alternates = djs_ml_alternates();
    $lang = djs_ml_current();
    // Verweis auf eine andere Website (Tool mit externer Adresse): Dorthin leitet der Inhaltstyp selbst.
    if (!djs_ml_is_own_url($alternates[$lang] ?? $alternates[djs_ml_default()] ?? djs_ml_request_url())) {
        return;
    }
    if (!isset($alternates[$lang])) {
        wp_safe_redirect($alternates[djs_ml_default()] ?? djs_ml_request_url(), 302, "DJS-Multilingual");
        exit;
    }
    // Kurzadresse der Hauptsprache unter der Sprache aufgerufen -> uebersetzte Kurzadresse
    if (strtok($alternates[$lang], "?#") !== strtok(djs_ml_url(djs_ml_request_url(), $lang), "?#")) {
        wp_safe_redirect($alternates[$lang], 301, "DJS-Multilingual");
        exit;
    }
}, 1);

// Parameter, die in hreflang bleiben: die oeffentlichen Abfragevariablen von WordPress (p, page_id, s,
// paged ...) und, was eine Seite ueber den Filter djs_ml_hreflang_query_args dazunimmt - etwa eine
// Uebersicht, die mit ?tab=<Bereich> eine eigene Seite ist. Alle anderen bestimmen nicht den Inhalt.
function djs_ml_hreflang_query_args(): array {
    $keep = isset($GLOBALS["wp"]->public_query_vars) ? (array) $GLOBALS["wp"]->public_query_vars : [];
    return array_values(array_filter((array) apply_filters("djs_ml_hreflang_query_args", $keep), "is_string"));
}

add_action("wp_head", function (): void {
    $alternates = djs_ml_alternates();
    if (count($alternates) < 2) {
        return;
    }
    $languages = djs_ml_languages();
    $keep = djs_ml_hreflang_query_args();
    $alternates = array_map(static fn(string $url): string => djs_ml_strip_query($url, $keep), $alternates);
    foreach ($alternates as $code => $url) {
        if (isset($languages[$code])) {
            printf('<link rel="alternate" hreflang="%s" href="%s">' . "\n", esc_attr($code), esc_url($url));
        }
    }
    printf('<link rel="alternate" hreflang="x-default" href="%s">' . "\n", esc_url($alternates[djs_ml_default()] ?? reset($alternates)));
}, 1);
