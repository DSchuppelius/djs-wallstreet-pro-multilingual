<?php
// DJS-Multilingual: Sprach-Subdomains (en.example.org) der Seite example.org zuordnen.
// WordPress sucht die Seite anhand der Domain, bevor Plugins geladen sind - deshalb hier.
// Kennt das Netzwerk die aufgerufene Domain nicht, wohl aber die Domain ohne das vorangestellte
// Sprachkuerzel (auch mit www.), dann gilt die Anfrage dieser Seite; das Plugin liest die
// urspruengliche Domain aus DJS_ML_ORIGINAL_HOST.
defined('ABSPATH') or die('Hm, Are you ok?');

if (!defined("DJS_ML_SUNRISE")) {
    define("DJS_ML_SUNRISE", "1");
}
(static function (): void {
    global $wpdb;
    $host = strtolower((string) ($_SERVER["HTTP_HOST"] ?? ""));
    if (!preg_match('~^([a-z]{2}(?:-[a-z]{2})?)\.(.+)$~', $host, $m)) {
        return;
    }
    $plain = preg_replace('~:(80|443)$~', "", $host);
    if ($wpdb->get_var($wpdb->prepare("SELECT blog_id FROM {$wpdb->blogs} WHERE domain = %s LIMIT 1", $plain))) {
        return;
    }
    $rest = preg_replace('~:(80|443)$~', "", $m[2]);
    foreach ([$rest, "www." . $rest] as $domain) {
        if ($wpdb->get_var($wpdb->prepare("SELECT blog_id FROM {$wpdb->blogs} WHERE domain = %s LIMIT 1", $domain))) {
            define("DJS_ML_ORIGINAL_HOST", $host);
            $_SERVER["HTTP_HOST"] = $domain === $rest ? $m[2] : "www." . $m[2];
            return;
        }
    }
})();
