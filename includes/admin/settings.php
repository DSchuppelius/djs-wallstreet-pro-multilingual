<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : settings.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Einstellungen > Sprachen: welche Sprachen diese Seite neben ihrer Hauptsprache fuehrt und wo
// die Sprache in der Adresse steht. Je Seite des Netzwerks eigene Einstellungen.

const DJS_ML_SETTINGS_PAGE = "djs-ml-settings";

add_action("admin_menu", function (): void {
    add_options_page(
        esc_html__("Languages of the site", DJS_ML_PLUGIN),
        esc_html__("Languages", DJS_ML_PLUGIN),
        "manage_options",
        DJS_ML_SETTINGS_PAGE,
        "djs_ml_settings_page"
    );
});

add_action("admin_init", function (): void {
    register_setting(DJS_ML_SETTINGS_PAGE, DJS_ML_OPTION, ["type" => "array", "sanitize_callback" => "djs_ml_settings_sanitize", "default" => []]);
});

function djs_ml_settings_sanitize($input): array {
    $input = is_array($input) ? $input : [];
    $default = strtolower(substr(djs_ml_site_locale(), 0, 2));
    $languages = array_values(array_intersect(array_keys(djs_ml_known_languages()), array_map("sanitize_key", (array) ($input["languages"] ?? []))));
    return [
        "mode" => ($input["mode"] ?? "") === "subdomain" ? "subdomain" : "directory",
        "languages" => array_values(array_diff($languages, [$default])),
    ];
}

add_filter("plugin_action_links_" . plugin_basename(dirname(__DIR__, 2) . "/multilingual.php"), function (array $links): array {
    array_unshift($links, sprintf('<a href="%s">%s</a>', esc_url(admin_url("options-general.php?page=" . DJS_ML_SETTINGS_PAGE)), esc_html__("Settings", DJS_ML_PLUGIN)));
    return $links;
});

function djs_ml_settings_page(): void {
    if (!current_user_can("manage_options")) {
        return;
    }
    $settings = djs_ml_settings();
    $known = djs_ml_known_languages();
    $default = djs_ml_default();
    $home = djs_ml_state()["home"];
    $host = preg_replace('~^www\.~i', "", (string) wp_parse_url($home, PHP_URL_HOST)) . (($port = wp_parse_url($home, PHP_URL_PORT)) ? ":" . $port : "");
    $sample = $settings["languages"][0] ?? "en";
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__("Languages of the site", DJS_ML_PLUGIN); ?></h1>
        <form method="post" action="options.php">
            <?php settings_fields(DJS_ML_SETTINGS_PAGE); ?>
            <table class="form-table" role="presentation"><tbody>
                <tr>
                    <th scope="row"><?php echo esc_html__("Main language", DJS_ML_PLUGIN); ?></th>
                    <td>
                        <strong><?php echo esc_html(djs_ml_languages()[$default]["name"]); ?></strong>
                        <p class="description"><?php echo esc_html__("The language the content is written in. It follows the site language (Settings > General).", DJS_ML_PLUGIN); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__("Further languages", DJS_ML_PLUGIN); ?></th>
                    <td><fieldset>
                        <?php foreach ($known as $code => $language) {
                            if ($code === $default) {
                                continue;
                            }
                            printf('<label style="display:inline-block;min-width:11rem"><input type="checkbox" name="%s[languages][]" value="%s"%s> %s <code>%s</code></label>',
                                esc_attr(DJS_ML_OPTION), esc_attr($code), checked(in_array($code, $settings["languages"], true), true, false), esc_html($language["name"]), esc_html($code));
                        } ?>
                        <p class="description"><?php echo esc_html__("A language only appears on the site where content has been translated into it. Texts of theme and plugins follow their language files.", DJS_ML_PLUGIN); ?></p>
                    </fieldset></td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__("Language in the address", DJS_ML_PLUGIN); ?></th>
                    <td><fieldset>
                        <?php
                        $modes = [
                            "directory" => [__("Directory", DJS_ML_PLUGIN), untrailingslashit($home) . "/" . $sample . "/…"],
                            "subdomain" => [__("Subdomain", DJS_ML_PLUGIN), (wp_parse_url($home, PHP_URL_SCHEME) ?: "https") . "://" . $sample . "." . $host . "/…"],
                        ];
                        foreach ($modes as $mode => [$label, $example]) {
                            printf('<p><label><input type="radio" name="%s[mode]" value="%s"%s> %s <code>%s</code></label></p>',
                                esc_attr(DJS_ML_OPTION), esc_attr($mode), checked($settings["mode"], $mode, false), esc_html($label), esc_html($example));
                        }
                        ?>
                        <p class="description"><?php echo esc_html__("Subdomains need a DNS entry and a certificate for every language, and they must reach this WordPress installation.", DJS_ML_PLUGIN); ?></p>
                        <?php if (is_multisite()) {
                            $ready = defined("DJS_ML_SUNRISE");
                            printf('<p class="description"><span class="dashicons dashicons-%s" style="color:%s"></span> %s</p>', $ready ? "yes-alt" : "warning", $ready ? "#00a32a" : "#dba617",
                                $ready ? esc_html__("Network: the drop-in sunrise.php of this plugin is active, language subdomains are assigned to their site.", DJS_ML_PLUGIN)
                                       : esc_html__("Network: subdomains additionally need the drop-in. Copy dropin/sunrise.php of this plugin to wp-content/sunrise.php (or merge it into an existing one) and add define('SUNRISE', true); to wp-config.php.", DJS_ML_PLUGIN));
                        } ?>
                    </fieldset></td>
                </tr>
            </tbody></table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}
