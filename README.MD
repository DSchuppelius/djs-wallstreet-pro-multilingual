# DJS-Wallstreet-Pro Multilingual

Multilingual support for sites running the DJS-Wallstreet-Pro theme and its plugins.

**Status: early version (0.2.0).** Tested on a local single site and a local multisite network, not yet used in production.

-   **Contributors:** DSchuppelius
-   **Version:** 0.2.0
-   **Requires Plugins:** djs-wallstreet-pro-core; for the tools DJS-Wallstreet-Pro Post-Types 1.23.0 or newer
-   **License:** GNU General Public License v3 or later
-   **License URI:** http://www.gnu.org/licenses/gpl.html

## What it does

The content of a site stays in its main language (the site language, e.g. German). Further languages are added on top:

-   **Language in the address**, per site either as a directory (`example.org/en/...`) or as a subdomain (`en.example.org/...`). Works in a multisite network; each site has its own settings.
-   **One post per tool, one dictionary per language.** A tool (post type of DJS-Wallstreet-Pro Post-Types) keeps its single post. The translated page is rendered from that post and a dictionary `source text => translation`, applied to the text of the HTML and to the string literals of inline scripts. The calculation code exists once, so a fix reaches every language.
-   **Number format** follows the language: `toLocaleString("de-DE")` becomes `toLocaleString("en-US")`.
-   **Translated title, address, summary and search terms** per tool and translated names of the areas. The tool catalog shows them in the requested language, across the sites of a network.
-   **Texts of theme and plugins** switch to the language file of the requested language.
-   **hreflang** links; a view without a translation redirects to the main language.
-   **Editing by hand** in the backend. Entries changed by hand are marked and are not overwritten by a later import.

## Settings

*Settings > Languages* (per site): the further languages and the place of the language in the address.

*Toolbox > Translations*: state of all tools; one page per tool and language with title, address, summary, search terms and every text of the content. The areas of the toolbox get their translated name on their own edit screen.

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

## Command line

-   `php bin/extract.php <wordpress-dir> [slug] [domain]` prints the translatable texts of the tools as JSON.
-   `php bin/import.php <wordpress-dir> <language> <file.json> [domain]` reads translations; entries edited by hand are kept.

## For developers

| function / hook                   | purpose                                                                                         |
| --------------------------------- | ----------------------------------------------------------------------------------------------- |
| `djs_ml_current()`                | code of the requested language                                                                  |
| `djs_ml_languages()`              | languages of the site, the main language first                                                  |
| `djs_ml_url($url, $lang)`         | an address of this site in the version of a language                                            |
| `djs_ml_switcher()`               | all languages with the address of the current view - the base for a language switcher           |
| `djs_ml_neutral($callback)`       | run something as if the main language had been requested                                        |
| filter `djs_ml_alternates`        | a part that translates content reports the language versions of the current view               |
| filter `djs_ml_language_home`     | where a language starts when the current view has no version in it (the toolbox by default)     |
| filter `djs_ml_known_languages`   | languages offered in the settings                                                               |
| action `djs_ml_translation_saved` | after a translation of a post was saved                                                         |

## Known gaps

-   No built-in machine translation; translations are imported from JSON or typed in.
-   Text split by inline markup (`<strong>`) is translated in fragments.
-   Titles and introductions set in the toolbox settings are not translated.
-   Sitemaps do not list the translated pages (search engines find them through hreflang).
