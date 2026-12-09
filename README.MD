# DJS-Wallstreet-Pro Multilingual

Multilingual support for sites running the DJS-Wallstreet-Pro theme and its plugins.

**Status: prototype (0.1.0).** It works on test installations, but it is not ready for production use.

-   **Contributors:** DSchuppelius
-   **Version:** 0.1.0
-   **Requires Plugins:** djs-wallstreet-pro-core
-   **License:** GNU General Public License v3 or later
-   **License URI:** http://www.gnu.org/licenses/gpl.html

## What it does

The content of a site stays in its main language (German). Other languages are added on top:

-   **Language in the address**, per site either as a directory (`example.org/en/...`) or as a subdomain (`en.example.org/...`). Works in a multisite network; each site has its own setting.
-   **One post per tool, one dictionary per language.** A tool (post type of DJS-Wallstreet-Pro Post-Types) keeps its single German post. The translated page is rendered from that post and a dictionary `German text => translation`, applied to the text of the HTML and to the string literals of inline scripts. The calculation code exists once, so a fix reaches every language.
-   **Number format** follows the language: `toLocaleString("de-DE")` becomes `toLocaleString("en-US")`.
-   **Translated title, address (slug), summary and search terms** per tool, used in the tool catalog.
-   **hreflang and canonical** links; views without a translation redirect to the main language.
-   **Editing by hand** in the backend (Toolbox → Translations). Entries changed by hand are marked and are not overwritten by a later machine translation.

## How a translation is stored

Post meta `_djs_ml_<language>` on the tool:

| key          | content                                                                                     |
| ------------ | ------------------------------------------------------------------------------------------- |
| `title`      | translated title (a translation counts as present once it has a title)                      |
| `slug`       | translated address                                                                          |
| `menu_title` | short label for menus                                                                       |
| `text`       | summary for lists                                                                           |
| `keywords`   | search terms                                                                                |
| `strings`    | the dictionary: source text => translation                                                  |
| `manual`     | entries edited by hand                                                                      |
| `code`       | script replacements: source code => replacement, applied to scripts before the dictionary   |

Script replacements are for the few places where a script does not hold visible text as a plain string: a regular expression over labels (`/^(Steigung|Neigung)/`) or an ending appended in code (`"Podest" + "e"`).

## Subdomains in a multisite network

WordPress looks up the site by its domain before plugins are loaded. For `en.example.org` to reach the site `example.org`, copy `dropin/sunrise.php` to `wp-content/sunrise.php` (or merge it into an existing one) and add `define('SUNRISE', true);` to `wp-config.php`. DNS and the TLS certificate must cover the language subdomains.

## Tools for the prototype

-   `php bin/extract.php <wordpress-dir> [slug]` prints the translatable texts of all tools as JSON.
-   `php bin/import.php <wordpress-dir> <language> <file.json>` reads translations; entries edited by hand are kept.

## Known gaps

-   No language switcher yet (the theme will render it from `djs_ml_alternates()`).
-   In a network-wide catalog, tools of other sites stay in the main language.
-   No settings page: the address mode is the option `djs_ml_mode` (`directory` or `subdomain`).
-   No built-in machine translation.
-   Text split by inline markup (`<strong>`) is translated in fragments.
