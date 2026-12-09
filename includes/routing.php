<?php
defined('ABSPATH') or die('Hm, Are you ok?');

// Sprachen der Seite: Kuerzel => Angaben. Die erste ist die Hauptsprache (die der Inhalte).
function djs_ml_languages(): array {
    static $languages = null;
    if ($languages === null) {
        $languages = (array) apply_filters("djs_ml_languages", [
            "de" => ["locale" => "de_DE", "tag" => "de-DE", "name" => "Deutsch"],
            "en" => ["locale" => "en_US", "tag" => "en-US", "name" => "English"],
        ]);
    }
    return $languages;
}

function djs_ml_default(): string {
    return (string) array_key_first(djs_ml_languages());
}

// Wo steht die Sprache in der Adresse? "directory": example.org/en/...  "subdomain": en.example.org/...
function djs_ml_mode(): string {
    if (defined("DJS_ML_MODE")) {
        return DJS_ML_MODE === "subdomain" ? "subdomain" : "directory";
    }
    return get_option("djs_ml_mode", "directory") === "subdomain" ? "subdomain" : "directory";
}

function djs_ml_state(?array $set = null): array {
    static $state = ["lang" => "", "home" => "", "request" => ""];
    if ($set !== null) {
        $state = $set + $state;
    }
    return $state;
}

function djs_ml_current(): string {
    return djs_ml_state()["lang"] ?: djs_ml_default();
}

function djs_ml_is_default(): bool {
    return djs_ml_current() === djs_ml_default();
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

// Eine Adresse dieser Seite in die Fassung einer Sprache umschreiben. Fremde Adressen bleiben.
function djs_ml_url(string $url, string $lang): string {
    $default = djs_ml_default();
    foreach (array_keys(djs_ml_languages()) as $code) {
        if ($code === $default) {
            continue;
        }
        $base = djs_ml_base($code);
        if ($url === $base || strpos($url, $base . "/") === 0 || strpos($url, $base . "?") === 0) {
            $url = djs_ml_base($default) . substr($url, strlen($base));
            break;
        }
    }
    $home = djs_ml_base($default);
    if ($lang === $default || ($url !== $home && strpos($url, $home . "/") !== 0 && strpos($url, $home . "?") !== 0)) {
        return $url;
    }
    return djs_ml_base($lang) . substr($url, strlen($home));
}

// Die gerade aufgerufene Adresse in der Hauptsprache.
function djs_ml_request_url(): string {
    return djs_ml_base(djs_ml_default()) . djs_ml_state()["request"];
}

// Sprache frueh aus der Anfrage lesen - vor dem Theme und vor der Aufloesung der Adresse.
function djs_ml_detect(): void {
    $home = untrailingslashit((string) get_option("home"));
    djs_ml_state(["home" => $home]);
    $uri = (string) ($_SERVER["REQUEST_URI"] ?? "/");
    $home_path = rtrim((string) wp_parse_url($home, PHP_URL_PATH), "/");
    $default = djs_ml_default();
    $lang = "";

    if (djs_ml_mode() === "subdomain") {
        // Im Multisite ordnet dropin/sunrise.php die Sprach-Domain der Seite zu und merkt sich die aufgerufene.
        $host = strtolower((string) (defined("DJS_ML_ORIGINAL_HOST") ? DJS_ML_ORIGINAL_HOST : ($_SERVER["HTTP_HOST"] ?? "")));
        foreach (array_keys(djs_ml_languages()) as $code) {
            if ($code !== $default && $host === strtolower((string) wp_parse_url(djs_ml_base($code), PHP_URL_HOST) . (($port = wp_parse_url($home, PHP_URL_PORT)) ? ":" . $port : ""))) {
                $lang = $code;
            }
        }
        if ($lang !== "") {
            // Auf der Sprach-Domain zeigt alles auf diese Domain (gleiche Herkunft fuer Schriften, AJAX, Cookies).
            $swap = static fn($value) => is_string($value) ? djs_ml_swap_host($value, $lang) : $value;
            add_filter("option_home", $swap, 20);
            add_filter("option_siteurl", $swap, 20);
            // Die Adressen von wp-content stehen schon fest, bevor Plugins laden - einzeln umschreiben,
            // sonst blockiert der Browser Schriften und Icons (fremde Herkunft).
            foreach (["content_url", "plugins_url", "theme_root_uri", "template_directory_uri", "stylesheet_directory_uri", "style_loader_src", "script_loader_src", "wp_get_attachment_url"] as $hook) {
                add_filter($hook, $swap, 20);
            }
            add_filter("upload_dir", static function ($dirs) use ($swap) {
                foreach (["url", "baseurl"] as $key) {
                    $dirs[$key] = $swap($dirs[$key] ?? "");
                }
                return $dirs;
            }, 20);
        }
    } elseif (!is_admin()) {
        foreach (array_keys(djs_ml_languages()) as $code) {
            $prefix = $home_path . "/" . $code;
            if ($code !== $default && preg_match('~^' . preg_quote($prefix, "~") . '(?=/|\?|$)~', $uri)) {
                $lang = $code;
                $uri = $home_path . (substr($uri, strlen($prefix)) ?: "/");
                if ($uri[strlen($home_path)] !== "/") {
                    $uri = $home_path . "/" . substr($uri, strlen($home_path));
                }
                // WordPress loest die Adresse ohne Sprachkuerzel auf - alle Regeln gelten unveraendert.
                $_SERVER["REQUEST_URI"] = $uri;
                // Manche Server reichen den Pfad zusaetzlich als PATH_INFO durch; WordPress zieht ihn dann vor.
                if (!empty($_SERVER["PATH_INFO"]) && preg_match('~^/' . preg_quote($code, "~") . '(?=/|$)~', (string) $_SERVER["PATH_INFO"])) {
                    $_SERVER["PATH_INFO"] = substr((string) $_SERVER["PATH_INFO"], strlen($code) + 1) ?: "/";
                }
            }
        }
    }
    djs_ml_state(["lang" => $lang, "request" => (string) substr($uri, strlen($home_path))]);
}

function djs_ml_swap_host(string $url, string $lang): string {
    $home = djs_ml_state()["home"];
    $from = (string) wp_parse_url($home, PHP_URL_HOST);
    $to = (string) wp_parse_url(djs_ml_base($lang), PHP_URL_HOST);
    return $from === "" ? $url : preg_replace('~^(https?://)' . preg_quote($from, "~") . '(?=[:/?]|$)~i', '${1}' . $to, $url);
}
djs_ml_detect();

function djs_ml_locale($locale) {
    if (djs_ml_is_default() || (is_admin() && !wp_doing_ajax())) {
        return $locale;
    }
    return djs_ml_languages()[djs_ml_current()]["locale"];
}
add_filter("locale", "djs_ml_locale", 20);
add_filter("determine_locale", "djs_ml_locale", 20);

// Die Adresse traegt die Sprache - WordPress soll sie nicht "berichtigen".
add_filter("redirect_canonical", static fn($url) => djs_ml_is_default() ? $url : false, 20);

// Welche Sprachfassungen hat die aktuelle Ansicht? [kuerzel => adresse]. Andere Teile (Tools ...)
// tragen ihre Ansichten ueber den Filter bei; ohne Eintrag gibt es die Ansicht nur in der Hauptsprache.
function djs_ml_alternates(): array {
    static $alternates = null;
    if ($alternates === null) {
        $alternates = array_filter((array) apply_filters("djs_ml_alternates", [], djs_ml_request_url()));
    }
    return $alternates;
}

// Eine Ansicht, die es in der aufgerufenen Sprache nicht gibt, fuehrt zur Hauptsprache.
add_action("template_redirect", function (): void {
    if (djs_ml_is_default() || is_admin()) {
        return;
    }
    $alternates = djs_ml_alternates();
    $lang = djs_ml_current();
    $here = djs_ml_url(djs_ml_request_url(), $lang);
    if (!isset($alternates[$lang])) {
        wp_safe_redirect($alternates[djs_ml_default()] ?? djs_ml_request_url(), 302, "DJS-Multilingual");
        exit;
    }
    // Deutsche Kurzadresse unter /en/ -> englische Kurzadresse
    if (strtok($alternates[$lang], "?") !== strtok($here, "?")) {
        wp_safe_redirect($alternates[$lang], 301, "DJS-Multilingual");
        exit;
    }
}, 1);
add_filter("allowed_redirect_hosts", function (array $hosts): array {
    foreach (array_keys(djs_ml_languages()) as $code) {
        $hosts[] = (string) wp_parse_url(djs_ml_base($code), PHP_URL_HOST);
    }
    return array_values(array_unique($hosts));
});

// hreflang und canonical
add_action("wp_head", function (): void {
    $alternates = djs_ml_alternates();
    if (count($alternates) < 2) {
        return;
    }
    foreach ($alternates as $code => $url) {
        printf('<link rel="alternate" hreflang="%s" href="%s">' . "\n", esc_attr($code), esc_url($url));
    }
    printf('<link rel="alternate" hreflang="x-default" href="%s">' . "\n", esc_url($alternates[djs_ml_default()] ?? reset($alternates)));
    if (!djs_ml_is_default() && isset($alternates[djs_ml_current()])) {
        printf('<link rel="canonical" href="%s">' . "\n", esc_url($alternates[djs_ml_current()]));
    }
}, 1);
add_action("wp", function (): void {
    if (!djs_ml_is_default()) {
        remove_action("wp_head", "rel_canonical");
    }
});
