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
// die Sprache in der Adresse steht. In einem Netzwerk folgt die Seite den Einstellungen des
// Netzwerks (admin/network.php), solange sie keine eigenen fuehrt.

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
    // Folgt die Seite dem Netzwerk, sendet das Formular die gesperrten Felder nicht - die eigenen
    // Angaben bleiben fuer spaeter stehen.
    $own = djs_ml_network_settings() === null || !empty($input["own"]);
    if (!$own) {
        return ["own" => false] + djs_ml_settings_clean(get_option(DJS_ML_OPTION, []));
    }
    $default = strtolower(substr(djs_ml_site_locale(), 0, 2));
    $languages = array_values(array_intersect(array_keys(djs_ml_known_languages()), array_map("sanitize_key", (array) ($input["languages"] ?? []))));
    $types = array_values(array_intersect(array_keys(djs_ml_available_post_types()), array_map("sanitize_key", (array) ($input["types"] ?? []))));
    return [
        "own" => true,
        "mode" => ($input["mode"] ?? "") === "subdomain" ? "subdomain" : "directory",
        "languages" => array_values(array_diff($languages, [$default])),
        "types" => $types,
        "complete" => array_values(array_intersect($types, array_map("sanitize_key", (array) ($input["complete"] ?? [])))),
    ];
}

add_filter("plugin_action_links_" . plugin_basename(dirname(__DIR__, 2) . "/multilingual.php"), function (array $links): array {
    array_unshift($links, sprintf('<a href="%s">%s</a>', esc_url(admin_url("options-general.php?page=" . DJS_ML_SETTINGS_PAGE)), esc_html__("Settings", DJS_ML_PLUGIN)));
    return $links;
});

// Auswahl der Inhaltstypen: uebersetzen ja/nein, erst zeigen wenn vollstaendig. $types: [name => beschriftung]
function djs_ml_settings_types_field(string $name, array $types, array $settings): void {
    printf('<table class="widefat striped" style="max-width:44rem"><thead><tr><th style="padding:8px 10px;width:auto">%s</th><th style="padding:8px 10px;width:auto">%s</th><th style="padding:8px 10px;width:auto">%s</th></tr></thead><tbody>',
        esc_html__("Content type", DJS_ML_PLUGIN), esc_html__("Translate", DJS_ML_PLUGIN), esc_html__("Show a translation only when it is complete", DJS_ML_PLUGIN));
    foreach ($types as $type => $label) {
        printf('<tr><td><strong>%1$s</strong> <code>%2$s</code></td><td><input type="checkbox" name="%3$s[types][]" value="%2$s" aria-label="%4$s"%5$s></td><td><input type="checkbox" name="%3$s[complete][]" value="%2$s" aria-label="%6$s"%7$s></td></tr>',
            esc_html($label), esc_attr($type), esc_attr($name), esc_attr__("Translate", DJS_ML_PLUGIN), checked(in_array($type, $settings["types"], true), true, false),
            esc_attr__("Show a translation only when it is complete", DJS_ML_PLUGIN), checked(in_array($type, $settings["complete"], true), true, false));
    }
    echo '</tbody></table>';
    echo '<p class="description">' . esc_html__("Complete means: the translation has a title and every text of the content is translated. Until then visitors of that language are led to the main language. Sensible for running text (posts, pages); for tools a translation with single texts left open is usually fine.", DJS_ML_PLUGIN) . '</p>';
}

function djs_ml_settings_page(): void {
    if (!current_user_can("manage_options")) {
        return;
    }
    // Die Felder zeigen die eigenen Angaben der Seite; ob sie gelten, sagt die erste Zeile.
    $network = djs_ml_network_settings();
    $from_network = djs_ml_settings_source() === "network";
    $settings = $network !== null && $from_network && !get_option(DJS_ML_OPTION) ? $network : djs_ml_settings_clean(get_option(DJS_ML_OPTION, []));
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
                <?php if ($network !== null) {
                    $names = array_map(static fn($code) => $known[$code]["name"] ?? $code, array_diff($network["languages"], [$default]));
                    /* translators: 1: list of languages, 2: "directory" or "subdomain" */
                    $summary = sprintf(__('Further languages: %1$s. Language in the address: %2$s.', DJS_ML_PLUGIN), $names ? implode(", ", $names) : "–", $network["mode"] === "subdomain" ? __("Subdomain", DJS_ML_PLUGIN) : __("Directory", DJS_ML_PLUGIN)); ?>
                <tr>
                    <th scope="row"><?php echo esc_html__("Settings", DJS_ML_PLUGIN); ?></th>
                    <td><fieldset>
                        <p><label><input type="radio" name="<?php echo esc_attr(DJS_ML_OPTION); ?>[own]" value="0"<?php checked($from_network); ?>> <?php echo esc_html__("As set for the network", DJS_ML_PLUGIN); ?></label></p>
                        <p class="description" style="margin-left:1.6rem"><?php echo esc_html($summary); ?>
                            <?php if (current_user_can("manage_network_options")) {
                                printf(' <a href="%s">%s</a>', esc_url(network_admin_url("settings.php?page=djs-ml-network")), esc_html__("Change in the network administration", DJS_ML_PLUGIN));
                            } ?></p>
                        <p><label><input type="radio" name="<?php echo esc_attr(DJS_ML_OPTION); ?>[own]" value="1"<?php checked(!$from_network); ?>> <?php echo esc_html__("Own settings for this site", DJS_ML_PLUGIN); ?></label></p>
                    </fieldset></td>
                </tr>
                <?php } ?>
                <tr>
                    <th scope="row"><?php echo esc_html__("Main language", DJS_ML_PLUGIN); ?></th>
                    <td>
                        <strong><?php echo esc_html(djs_ml_languages()[$default]["name"]); ?></strong>
                        <p class="description"><?php echo esc_html__("The language the content is written in. It follows the site language (Settings > General).", DJS_ML_PLUGIN); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__("Further languages", DJS_ML_PLUGIN); ?></th>
                    <td><fieldset class="djs-ml-own">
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
                    <th scope="row"><?php echo esc_html__("Content", DJS_ML_PLUGIN); ?></th>
                    <td><fieldset class="djs-ml-own">
                        <?php djs_ml_settings_types_field(DJS_ML_OPTION, array_map(static fn($type) => $type->labels->name, djs_ml_available_post_types()), $settings); ?>
                    </fieldset></td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__("Language in the address", DJS_ML_PLUGIN); ?></th>
                    <td><fieldset class="djs-ml-own">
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
        <?php if ($network !== null) { ?>
        <script>
        (function () {
            var radios = document.querySelectorAll('input[name="<?php echo esc_js(DJS_ML_OPTION); ?>[own]"]');
            function update() {
                var own = document.querySelector('input[name="<?php echo esc_js(DJS_ML_OPTION); ?>[own]"]:checked').value === "1";
                document.querySelectorAll("fieldset.djs-ml-own").forEach(function (set) { set.disabled = !own; set.style.opacity = own ? "" : "0.55"; });
            }
            radios.forEach(function (radio) { radio.addEventListener("change", update); });
            update();
        })();
        </script>
        <?php } ?>
    </div>
    <?php
}
