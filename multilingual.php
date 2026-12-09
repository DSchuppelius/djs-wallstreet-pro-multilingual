<?php
/*
Plugin Name: DJS-Wallstreet-Pro Multilingual
Plugin URI: https://github.com/DSchuppelius/djs-wallstreet-pro-multilingual
Description: Mehrsprachigkeit fuer DJS-Wallstreet-Pro: Sprache in der Adresse, Woerterbuch je Tool, hreflang. PROTOTYP.
Version: 0.1.0
Author: Daniel Joerg Schuppelius
Author URI: https://schuppelius.org
License: GNU General Public License v3 or later
License URI: http://www.gnu.org/licenses/gpl.html
Text Domain: djs-wallstreet-pro-multilingual
Domain Path: /languages/
Requires Plugins: djs-wallstreet-pro-core
*/
defined('ABSPATH') or die('Hm, Are you ok?');

const DJS_ML_VERSION = "0.1.0";
// Uebersetzung eines Beitrags: ["title", "slug", "menu_title", "text", "keywords", "strings" => [deutsch => uebersetzt]]
const DJS_ML_META_PREFIX = "_djs_ml_";

require_once __DIR__ . "/includes/translator.php";
require_once __DIR__ . "/includes/routing.php";
require_once __DIR__ . "/includes/tools.php";
if (is_admin()) {
    require_once __DIR__ . "/includes/admin.php";
}
