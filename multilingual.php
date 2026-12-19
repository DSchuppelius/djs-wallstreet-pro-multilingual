<?php
/*
Plugin Name: DJS-Wallstreet-Pro Multilingual
Plugin URI: https://github.com/DSchuppelius/djs-wallstreet-pro-multilingual
Update URI: https://github.com/DSchuppelius/djs-wallstreet-pro-multilingual/releases/latest/
Description: Multilingual support for DJS-Wallstreet-Pro: language in the address (directory or subdomain), one dictionary per tool, hreflang.
Version: 0.13.0
Author: Daniel Joerg Schuppelius
Author URI: https://schuppelius.org
License: GNU General Public License v3 or later
License URI: http://www.gnu.org/licenses/gpl.html
Text Domain: djs-wallstreet-pro-multilingual
Domain Path: /languages/
Requires Plugins: djs-wallstreet-pro-core
*/
defined('ABSPATH') or die('Hm, Are you ok?');

const DJS_ML_PLUGIN = "djs-wallstreet-pro-multilingual";
// Einstellungen der Seite: ["mode" => "directory"|"subdomain", "languages" => ["en", ...]]
const DJS_ML_OPTION = "djs_ml_settings";
// Einstellungen des Netzwerks (Site-Option): gelten fuer alle Seiten ohne eigene Einstellungen
const DJS_ML_NETWORK_OPTION = "djs_ml_network_settings";
// Uebersetzung eines Beitrags oder Begriffs: Meta-Feld _djs_ml_<sprache>
const DJS_ML_META_PREFIX = "_djs_ml_";

if (!class_exists('DJS_Wallstreet_Pro_Multilingual') && class_exists('DJS_Base')) {
    final class DJS_Wallstreet_Pro_Multilingual extends DJS_Base {
        private static $instance = null;

        // @return plugin|null
        public static function instance() {
            // Only run these methods if they haven't been ran previously
            if (null === static::$instance) {
                static::$instance = new DJS_Wallstreet_Pro_Multilingual();
                static::$instance->setup_globals();
                static::$instance->includes();

                add_action('plugins_loaded', [static::$instance, 'load_plugin_textdomain']);
            }

            // Always return the instance
            return static::$instance;
        }

        protected function setup_globals() {
            parent::setup_globals();
            /** Versions **********************************************************/
            $this->version = '0.13.0';
            $this->db_version = 'none';
        }

        public function version(): string {
            return $this->version;
        }

        // Die Sprache wird beim Laden aus der Anfrage gelesen (routing.php) - vor dem Theme und
        // bevor WordPress die Adresse aufloest. Deshalb laedt das Plugin sofort, nicht erst zu einer Aktion.
        private function includes() {
            require($this->includes_dir . "languages.php");
            require($this->includes_dir . "access.php");
            require($this->includes_dir . "routing.php");
            require($this->includes_dir . "translator.php");
            require($this->includes_dir . "translations.php");
            require($this->includes_dir . "options.php");
            require($this->includes_dir . "sitemaps.php");
            require($this->includes_dir . "exchange.php");
            require($this->includes_dir . "content.php");
            require($this->includes_dir . "comments.php");
            require($this->includes_dir . "frame.php");
            require($this->includes_dir . "widgets.php");
            require($this->includes_dir . "meta.php");
            require($this->includes_dir . "forms.php");
            require($this->includes_dir . "sliders.php");
            require($this->includes_dir . "descriptions.php");
            require($this->includes_dir . "tools.php");
            require($this->includes_dir . "network-index.php");
            require($this->includes_dir . "catalogs.php");
            require($this->includes_dir . "solutions.php");
            if (is_admin()) {
                require($this->includes_dir . "admin/settings.php");
                require($this->includes_dir . "admin/translate.php");
                if (is_multisite()) {
                    require($this->includes_dir . "admin/network.php");
                }
            }
        }
    }

    function djs_wallstreet_pro_multilingual() {
        return DJS_Wallstreet_Pro_Multilingual::instance();
    }

    djs_wallstreet_pro_multilingual();
}
