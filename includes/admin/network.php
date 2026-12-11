<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : network.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Netzwerkverwaltung > Einstellungen > Sprachen: Sprachen und Adressform fuer alle Seiten des
// Netzwerks. Eine Seite folgt ihnen, solange sie unter Einstellungen > Sprachen keine eigenen
// Einstellungen waehlt. Die Hauptsprache bleibt je Seite ihre Sprache der Website.

const DJS_ML_NETWORK_PAGE = "djs-ml-network";

add_action("network_admin_menu", function (): void {
    add_submenu_page(
        "settings.php",
        esc_html__("Languages of the network", DJS_ML_PLUGIN),
        esc_html__("Languages", DJS_ML_PLUGIN),
        "manage_network_options",
        DJS_ML_NETWORK_PAGE,
        "djs_ml_network_page"
    );
});

add_action("network_admin_edit_" . DJS_ML_NETWORK_PAGE, function (): void {
    if (!current_user_can("manage_network_options")) {
        wp_die(esc_html__("You are not allowed to do this.", DJS_ML_PLUGIN), 403);
    }
    check_admin_referer(DJS_ML_NETWORK_PAGE);
    $input = isset($_POST["djs_ml"]) && is_array($_POST["djs_ml"]) ? wp_unslash($_POST["djs_ml"]) : [];
    if (empty($input["enabled"])) {
        delete_site_option(DJS_ML_NETWORK_OPTION);
    } else {
        // Typen werden nicht gegen die vorhandenen geprueft: Andere Seiten koennen weitere fuehren.
        $types = array_values(array_unique(array_filter(array_map("sanitize_key", (array) ($input["types"] ?? [])))));
        update_site_option(DJS_ML_NETWORK_OPTION, [
            "mode" => ($input["mode"] ?? "") === "subdomain" ? "subdomain" : "directory",
            "languages" => array_values(array_intersect(array_keys(djs_ml_known_languages()), array_map("sanitize_key", (array) ($input["languages"] ?? [])))),
            "types" => $types,
            "complete" => array_values(array_intersect($types, array_map("sanitize_key", (array) ($input["complete"] ?? [])))),
        ]);
    }
    do_action("djs_ml_network_settings_saved");
    wp_safe_redirect(add_query_arg(["page" => DJS_ML_NETWORK_PAGE, "updated" => 1], network_admin_url("settings.php")));
    exit;
});

// ---------- Drop-in fuer Sprach-Subdomains ----------

const DJS_ML_DROPIN_ACTION = "djs-ml-dropin";

function djs_ml_dropin_target(): string {
    return WP_CONTENT_DIR . "/sunrise.php";
}

// "active": laeuft. "installed": unsere Datei liegt, die Konstante SUNRISE fehlt noch.
// "foreign": eine andere sunrise.php liegt dort. "missing": keine Datei.
function djs_ml_dropin_state(): string {
    if (defined("DJS_ML_SUNRISE")) {
        return "active";
    }
    $target = djs_ml_dropin_target();
    if (!is_file($target)) {
        return "missing";
    }
    return strpos((string) file_get_contents($target), "DJS_ML_SUNRISE") !== false ? "installed" : "foreign";
}

// Die Datei in wp-content laedt nur das Drop-in des Plugins: Sie bleibt mit dem Plugin aktuell
// und schadet nicht, wenn das Plugin entfernt wird.
function djs_ml_dropin_loader(): string {
    $source = wp_normalize_path(dirname(__DIR__, 2) . "/dropin/sunrise.php");
    $content = wp_normalize_path(WP_CONTENT_DIR);
    $path = strpos($source, $content . "/") === 0
        ? 'WP_CONTENT_DIR . ' . var_export(substr($source, strlen($content)), true)
        : var_export($source, true);
    return "<?php\n// DJS-Multilingual (DJS_ML_SUNRISE): laedt das Drop-in des Plugins fuer Sprach-Subdomains.\n"
        . "// Angelegt von Netzwerkverwaltung > Einstellungen > Sprachen.\n"
        . "defined('ABSPATH') or die('Hm, Are you ok?');\n"
        . "\$djs_ml_sunrise = " . $path . ";\nif (is_file(\$djs_ml_sunrise)) {\n    require \$djs_ml_sunrise;\n}\nunset(\$djs_ml_sunrise);\n";
}

add_action("network_admin_edit_" . DJS_ML_DROPIN_ACTION, function (): void {
    if (!current_user_can("manage_network_options")) {
        wp_die(esc_html__("You are not allowed to do this.", DJS_ML_PLUGIN), 403);
    }
    check_admin_referer(DJS_ML_DROPIN_ACTION);
    $result = "exists";
    if (djs_ml_dropin_state() === "missing") {
        // Nie eine vorhandene Datei ueberschreiben: "x" legt nur an.
        $handle = @fopen(djs_ml_dropin_target(), "x");
        $result = $handle && fwrite($handle, djs_ml_dropin_loader()) !== false ? "done" : "failed";
        if ($handle) {
            fclose($handle);
        }
        if ($result === "done" && function_exists("opcache_invalidate")) {
            @opcache_invalidate(djs_ml_dropin_target(), true);
        }
    }
    wp_safe_redirect(add_query_arg(["page" => DJS_ML_NETWORK_PAGE, "dropin" => $result], network_admin_url("settings.php")));
    exit;
});

// Stand des Drop-ins mit dem naechsten Schritt; der Knopf nur in der Netzwerkverwaltung.
function djs_ml_dropin_notice(bool $with_button): void {
    $state = djs_ml_dropin_state();
    $line = "<code>define('SUNRISE', true);</code>";
    if ($state === "active") {
        $text = esc_html__("Network: the drop-in sunrise.php of this plugin is active, language subdomains are assigned to their site.", DJS_ML_PLUGIN);
    } elseif ($state === "installed") {
        /* translators: %s: the line for wp-config.php */
        $text = sprintf(esc_html__("Network: the drop-in is in place. One step is left: add %s to wp-config.php, above the line that loads wp-settings.php.", DJS_ML_PLUGIN), $line);
    } elseif ($state === "foreign") {
        /* translators: %s: the line for wp-config.php */
        $text = sprintf(esc_html__("Network: wp-content/sunrise.php already exists and belongs to something else, so it is left alone. Merge dropin/sunrise.php of this plugin into it by hand and make sure wp-config.php holds %s.", DJS_ML_PLUGIN), $line);
    } else {
        /* translators: %s: the line for wp-config.php */
        $text = sprintf(esc_html__("Network: subdomains additionally need a drop-in (wp-content/sunrise.php) and the line %s in wp-config.php.", DJS_ML_PLUGIN), $line);
    }
    printf('<p class="description"><span class="dashicons dashicons-%s" style="color:%s"></span> %s</p>', $state === "active" ? "yes-alt" : "warning", $state === "active" ? "#00a32a" : "#dba617", $text);
    if ($state !== "missing") {
        return;
    }
    if ($with_button && current_user_can("manage_network_options")) {
        printf('<p><a class="button" href="%s">%s</a></p>',
            esc_url(wp_nonce_url(add_query_arg("action", DJS_ML_DROPIN_ACTION, network_admin_url("edit.php")), DJS_ML_DROPIN_ACTION)),
            esc_html__("Install the drop-in", DJS_ML_PLUGIN));
    } elseif (current_user_can("manage_network_options")) {
        printf('<p class="description"><a href="%s">%s</a></p>', esc_url(add_query_arg("page", DJS_ML_NETWORK_PAGE, network_admin_url("settings.php"))), esc_html__("Install it in the network admin", DJS_ML_PLUGIN));
    }
}

function djs_ml_network_page(): void {
    if (!current_user_can("manage_network_options")) {
        return;
    }
    $network = djs_ml_network_settings();
    $settings = $network ?? djs_ml_settings_clean([]);
    // Zur Auswahl stehen die Typen der Hauptseite und alle, die schon gewaehlt sind.
    $types = array_map(static fn($type) => $type->labels->name, djs_ml_available_post_types()) + array_combine($settings["types"], $settings["types"]);
    $known = djs_ml_known_languages();
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__("Languages of the network", DJS_ML_PLUGIN); ?></h1>
        <?php $dropin = isset($_GET["dropin"]) ? sanitize_key((string) $_GET["dropin"]) : "";
        if ($dropin === "done" && djs_ml_dropin_state() === "active") {
            printf('<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__("The drop-in is in place and active.", DJS_ML_PLUGIN));
        } elseif ($dropin === "done") {
            printf('<div class="notice notice-success is-dismissible"><p>%s</p></div>', sprintf(esc_html__("The drop-in is in place. Now add %s to wp-config.php, above the line that loads wp-settings.php.", DJS_ML_PLUGIN), "<code>define('SUNRISE', true);</code>"));
        } elseif ($dropin === "failed") {
            printf('<div class="notice notice-error"><p>%s</p></div>', esc_html__("The drop-in could not be written: wp-content is not writable for WordPress. Copy dropin/sunrise.php of this plugin to wp-content/sunrise.php by hand.", DJS_ML_PLUGIN));
        } ?>
        <?php if (!empty($_GET["updated"])) { ?>
            <div class="notice notice-success is-dismissible"><p><?php echo esc_html__("Settings saved.", DJS_ML_PLUGIN); ?></p></div>
        <?php } ?>
        <form method="post" action="<?php echo esc_url(network_admin_url("edit.php?action=" . DJS_ML_NETWORK_PAGE)); ?>">
            <?php wp_nonce_field(DJS_ML_NETWORK_PAGE); ?>
            <table class="form-table" role="presentation"><tbody>
                <tr>
                    <th scope="row"><?php echo esc_html__("Network-wide", DJS_ML_PLUGIN); ?></th>
                    <td>
                        <label><input type="checkbox" name="djs_ml[enabled]" value="1"<?php checked($network !== null); ?>> <?php echo esc_html__("These settings apply to every site that does not choose its own", DJS_ML_PLUGIN); ?></label>
                        <p class="description"><?php echo esc_html__("Switched off, every site uses the settings made in its own backend (Settings > Languages).", DJS_ML_PLUGIN); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__("Further languages", DJS_ML_PLUGIN); ?></th>
                    <td><fieldset>
                        <?php foreach ($known as $code => $language) {
                            printf('<label style="display:inline-block;min-width:11rem"><input type="checkbox" name="djs_ml[languages][]" value="%s"%s> %s <code>%s</code></label>',
                                esc_attr($code), checked(in_array($code, $settings["languages"], true), true, false), esc_html($language["name"]), esc_html($code));
                        } ?>
                        <p class="description"><?php echo esc_html__("The main language of a site is its site language; if it is ticked here, that site simply skips it. A language only appears on a site where content has been translated into it.", DJS_ML_PLUGIN); ?></p>
                    </fieldset></td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__("Content", DJS_ML_PLUGIN); ?></th>
                    <td>
                        <?php djs_ml_settings_types_field("djs_ml", $types, $settings); ?>
                        <p class="description"><?php echo esc_html__("Listed are the content types of the main site. A site skips types it does not have.", DJS_ML_PLUGIN); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__("Language in the address", DJS_ML_PLUGIN); ?></th>
                    <td><fieldset>
                        <?php foreach (["directory" => [__("Directory", DJS_ML_PLUGIN), "example.org/en/…"], "subdomain" => [__("Subdomain", DJS_ML_PLUGIN), "en.example.org/…"]] as $mode => [$label, $example]) {
                            printf('<p><label><input type="radio" name="djs_ml[mode]" value="%s"%s> %s <code>%s</code></label></p>', esc_attr($mode), checked($settings["mode"], $mode, false), esc_html($label), esc_html($example));
                        } ?>
                        <p class="description"><?php echo esc_html__("Subdomains need a DNS entry and a certificate for every language, and they must reach this WordPress installation.", DJS_ML_PLUGIN); ?></p>
                        <?php djs_ml_dropin_notice(true); ?>
                    </fieldset></td>
                </tr>
            </tbody></table>
            <?php submit_button(); ?>
        </form>

        <h2><?php echo esc_html__("Sites", DJS_ML_PLUGIN); ?></h2>
        <table class="widefat striped" style="max-width:1100px">
            <thead><tr>
                <th><?php echo esc_html__("Site", DJS_ML_PLUGIN); ?></th>
                <th><?php echo esc_html__("Main language", DJS_ML_PLUGIN); ?></th>
                <th><?php echo esc_html__("Further languages", DJS_ML_PLUGIN); ?></th>
                <th><?php echo esc_html__("Language in the address", DJS_ML_PLUGIN); ?></th>
                <th><?php echo esc_html__("Settings", DJS_ML_PLUGIN); ?></th>
            </tr></thead>
            <tbody>
            <?php foreach (get_sites(["number" => 0, "deleted" => 0, "archived" => 0]) as $site) {
                $blog_id = (int) $site->blog_id;
                $own = get_blog_option($blog_id, DJS_ML_OPTION, []);
                $uses_own = $network === null || !empty($own["own"]);
                $effective = $uses_own ? djs_ml_settings_clean($own) : $network;
                $locale = (string) get_blog_option($blog_id, "WPLANG", "");
                $locale = $locale !== "" ? $locale : ((string) get_site_option("WPLANG", "") ?: "en_US");
                $default = strtolower(substr($locale, 0, 2));
                $names = array_map(static fn($code) => $known[$code]["name"] ?? $code, array_diff($effective["languages"], [$default]));
                printf('<tr><td><strong>%s</strong><br><span class="description">%s</span></td><td>%s</td><td>%s</td><td>%s</td><td>%s · <a href="%s">%s</a></td></tr>',
                    esc_html((string) get_blog_option($blog_id, "blogname", $site->domain)), esc_html($site->domain . untrailingslashit($site->path)),
                    esc_html($known[$default]["name"] ?? $locale), esc_html($names ? implode(", ", $names) : "–"),
                    esc_html($effective["mode"] === "subdomain" ? __("Subdomain", DJS_ML_PLUGIN) : __("Directory", DJS_ML_PLUGIN)),
                    esc_html($uses_own ? __("own", DJS_ML_PLUGIN) : __("network", DJS_ML_PLUGIN)),
                    esc_url(get_admin_url($blog_id, "options-general.php?page=djs-ml-settings")), esc_html__("Open", DJS_ML_PLUGIN));
            } ?>
            </tbody>
        </table>
    </div>
    <?php
}
