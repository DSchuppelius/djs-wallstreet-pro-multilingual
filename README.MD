# DJS-Wallstreet-Pro Multilingual

Multilingual support for sites running the DJS-Wallstreet-Pro theme and its plugins.

**Status: early version (0.9.13).** Tested on a local single site and a local multisite network, not yet used in production.

-   **Contributors:** DSchuppelius
-   **Version:** 0.12.0
-   **Requires Plugins:** djs-wallstreet-pro-core; for the tools DJS-Wallstreet-Pro Post-Types 1.23.0 or newer, for Errors & Solutions 1.28.1, for Guides 1.29.0, for the media library 1.30.0
-   **License:** GNU General Public License v3 or later
-   **License URI:** http://www.gnu.org/licenses/gpl.html

## What it does

The content of a site stays in its main language (the site language, e.g. German). Further languages are added on top:

-   **Language in the address**, per site either as a directory (`example.org/en/...`) or as a subdomain (`en.example.org/...`). Works in a multisite network; each site has its own settings.
-   **One post per tool, one dictionary per language.** A tool (post type of DJS-Wallstreet-Pro Post-Types) keeps its single post. The translated page is rendered from that post and a dictionary `source text => translation`, applied to the text of the HTML and to the string literals of inline scripts. The calculation code exists once, so a fix reaches every language.
-   **Posts, pages and other content types** work the same way: one post, a dictionary per language. Which types a site translates is a setting; for each type a translation can be held back until it is complete (title and every text). Lists, archives, search, feeds and the navigation between posts of a further language show only what is online in it. Sections of a page (projects, services, testimonials, latest posts on the front page) do the same, but show the entries of the main language as long as nothing of that type is translated. Links in the content lead to the version of the reader's language.
-   **Categories, tags and other terms** of the translated types get a translated name and description.
-   **Errors & Solutions** (content type of DJS-Wallstreet-Pro Post-Types): message, cause, short solution and notes belong to the dictionary of the entry; overview, search and suggestions show the entries in the requested language, across the sites of a network. A translated post that is taken over there keeps its translation: the labelled paragraphs ("Meldung: ...") become fields, and their translations move along. Tick the content type in the language settings first - the page for taking over posts says so if it is missing.
-   **Guides** (content type of DJS-Wallstreet-Pro Post-Types): steps, things to have ready and fields to fill in come from the translated content; which section is a step is decided by the main language, so a translated heading cannot add or drop one. Ticks and values of a visitor carry over from one language to the other. A translated post keeps its translation when it is taken over.
-   **Media library** (content type of DJS-Wallstreet-Pro Post-Types): title, address and text per language in overview, catalog, evening programme and suggestions; running time, channel and deadline are the same in every language, and an address replaced by a new one counts in all of them. The short text of a provider (ZDF, ARTE ...) is in the main language: below a translated title it appears only once it is translated, the editor of translations shows it as the source. A translated post keeps its translation when it is taken over.
-   **Comments per language:** a comment belongs to the language version it was written under and appears only there.
-   **The frame of the site:** site title and tagline, the texts of theme and plugins set in the Customizer (headings of the front page, cookie notice, footer ...), labels of menu items, the titles and texts of widgets and the biographical info of the authors. Menu items that point to a post or a category follow its translation by themselves; logo and search lead to the start page of the language.
-   **Fields of the content types:** the texts a post keeps next to its content (subtitle and button of a slider, text of a service, position of a team member ...) belong to the dictionary of the post. Addresses of this site in such fields lead to the language version.
-   **Texts in shortcodes and image descriptions:** attributes of shortcodes that carry visible text (`title`, `label`, `caption`, `x-title` ... - e.g. the title of a chart) and the alt text of the featured image belong to the dictionary of the post.
-   **Forms of Contact Form 7:** labels, placeholders, button and messages.
-   **Sliders of Slider Revolution:** the texts of the layers and the titles of the slides - in the HTML of the page, in the data the slider script draws from, and in the slides it loads later.
-   **Embedded posts of this site** (a link to a post on a line of its own): title, link and preview follow the language of the page, whenever WordPress stored the embed. An address that is out of date (a page moved under another one, a changed slug) is resolved like WordPress does when it is called - for embeds and for links in the content.
-   **Descriptions that plugins read themselves:** Open Graph (plugin "og": `og:description`, `twitter:description`, `itemprop="description"`), Schema & Structured Data for WP (`description` and `articleBody` in JSON-LD) and the related posts of Jetpack (the excerpt below each title) take excerpt and content straight from the database. On a translated page they get the summary of the translation, or else the start of the translated content, cut as the plugin cuts it. The navigation of the Schema plugin (`SiteNavigationElement`) follows the language too: the plugin keeps one copy of the menu for all languages, so it is built fresh per request while the site has further languages.
-   **Cookie notice of GDPR Framework:** heading, message, buttons and link text.
-   **Number format** follows the language: `toLocaleString("de-DE")` becomes `toLocaleString("en-US")`. Code that goes on working with the formatted number is adapted too, for example `.replace(/,0$/, "")` or reading a displayed value back for a chart.
-   **Translated title, address, summary and search terms** per tool and translated names of the areas. The tool catalog shows them in the requested language, across the sites of a network.
-   **Texts of theme and plugins** switch to the language file of the requested language.
-   **Texts from settings** (title and introduction of the toolbox, notice below the tools) get a translation per language.
-   **hreflang** links; a view without a translation redirects to the main language.
-   **Sitemap per language:** `wp-sitemap.xml` under the address of a language lists only what exists in that language.
-   **Editing by hand** in the backend. Entries changed by hand are marked and are not overwritten by a later import.

## Settings

*Settings > Languages* (per site): the further languages, the content types to translate (with *Show a translation only when it is complete* per type) and the place of the language in the address.

In a multisite network the same settings can be made once for all sites: *Network Admin > Settings > Languages*. A site follows them until it chooses *Own settings for this site* on its own page. The page of the network lists every site with its main language, its languages and where its settings come from. The main language always stays the site language of each site.

*Translations* in the menu of every translated content type (*Posts*, *Pages*, *Toolbox* ...): state of all entries; one page per entry and language with title, address, summary, search terms and every text of the content. Terms (categories, tags, areas of the toolbox) get their translated name on their own edit screen. The address of a sub-page is built from the translated addresses of its parents. The button *Texts from the settings* on the same page opens the texts of the toolbox settings (administrators).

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

A sentence with formatting or a link inside is one entry. The elements appear as numbered marks, their attributes stay out of the text:

    source       Die <1>Kopfhöhe</1> muss mindestens 2,00 m betragen, siehe <2>Tabelle</2>.
    translation  See the <2>table</2>: the <1>headroom</1> must be at least 2.00 m.

The translation may reorder the marks but has to contain each of them once. An entry that does not is ignored and marked in the backend; the entries of the single parts apply instead. Text only counts as a sentence when words stand outside the formatting - two buttons or two columns side by side stay separate entries.

Script replacements are for the few places where a script does not hold visible text as a plain string: a regular expression over labels (`/^(Steigung|Neigung)/`) or an ending appended in code (`"Podest" + "e"`). A replacement whose source code no longer stands in any script has no effect - usually because the script was changed in the main language. The translation page names such replacements in its box *Script replacements*, the export lists them per post as `code_unused`.

The flag `_djs_ml_on_<language>` (post meta) marks posts with a valid translation, `_djs_ml_slug_<language>` holds the translated address - both for queries.

Texts from settings are stored per language in the option `djs_ml_texts_<language>` as `option => field => text` and put in place when the option is read on the site. The backend always sees the option as stored.

## Settings, menus and widgets

*Translations > Settings, menus and widgets* (administrators) holds everything around the content:

-   **Texts from settings:** the toolbox, site title and tagline, and every text field of the Customizer that holds text. The plugin asks the Customizer for its text fields whenever this page, the export or the import needs them. An empty field keeps the text of the main language.
-   **Menus:** items with a label of their own. Items without one show the translated title of their target; custom links to this site lead to the language version.
-   **Forms:** the texts and messages of every Contact Form 7 form.
-   **Sliders:** the texts of the layers and the titles of the published slides of every Slider Revolution module, as the site shows them (version 7 or 6 of its data, depending on its engine).
-   **Widgets:** titles, text fields and the texts of text, HTML and block widgets, including the labels of blocks (search) and texts inside shortcodes.
-   **Authors:** the biographical info of the user profile, shown in the author box below posts and on the author page (text and description). Only authors of a translated content type are listed. The profile is shared by the whole network, its translation belongs to each site.

Menus, widgets, forms, sliders and authors share one dictionary per language - a text translated once is translated everywhere.

## Sitemaps

Every further language has its own sitemap: `example.org/en/sitemap.xml` or `en.example.org/sitemap.xml`. It lists the start page, the overviews of the translated content types, every post that is online in the language and the terms with a translated name - each with the versions in the other languages (`hreflang`). It does not depend on who serves the sitemap of the main language (WordPress, Jetpack ...); image, video and news sitemaps of such plugins do not exist under a further language.

Where the sitemap of WordPress itself is active, `wp-sitemap.xml` is served per language as well. In directory mode the `robots.txt` generated by WordPress names the sitemaps of all languages; a `robots.txt` file on the server is not touched - add the line `Sitemap: https://example.org/en/sitemap.xml` there by hand. On a subdomain the `robots.txt` of that host names its own `sitemap.xml`. With Jetpack the addresses of all further languages are also added to its own sitemap (they appear when Jetpack rebuilds it, usually within a day). In subdomain mode those addresses lie on another host; search engines accept them there only when both hosts are verified for the same owner - the sitemap of the language itself is the reliable way.

## Subdomains in a multisite network

WordPress looks up the site by its domain before plugins are loaded. For `en.example.org` to reach the site `example.org`, WordPress needs the drop-in `wp-content/sunrise.php` and the line `define('SUNRISE', true);` in `wp-config.php`. *Network Admin > Settings > Languages* shows the state and installs the drop-in with one button: a small file that loads `dropin/sunrise.php` of this plugin, so it stays current with the plugin. An existing `sunrise.php` of something else is never overwritten - merge the file into it by hand. The line in `wp-config.php` stays a manual step. DNS and the TLS certificate must cover the language subdomains.

## Export and import

*Translations > Export and import* (administrators) writes everything that can be translated on a site into one JSON file - the texts of all published posts of the translated content types with their current translation, the terms and the texts from the settings - and reads a filled file back in. With *open texts only* the file holds just what is still missing. Fill in the fields `tr`; `where`, `check` and `context` tell where a text comes from, and a text with `check: true` is compared or used as a key by its script, so a tool should be tested after translating it.

Such a text also carries `hint` and `related`. The plugin translates a text wherever it stands as a string in the script or as text on the page, but not in the code itself (names, regular expressions), in attributes such as `value` or `data-*`, in templates with `${...}` or in data (JSON):

-   `keep`: the text also stands in one of those places or in a technical one (`classList.add("...")`) - `related` names them. Leave it in the main language, or adapt those places with a script replacement (`code`). A word in the code can be the same by chance (`Math.min`); the place shows it.
-   `match`: the text also stands inside longer texts of the page (in any case), which the script may take apart - `related` names them. Its translation has to appear in their translations the same way.
-   `free`: the text stands only as a whole string; it can be translated.

The translation page in the backend shows the same hint on the warning sign of such a text (red, amber, blue).

On import, entries edited by hand are kept, entries the file does not name stay as they are, and translations whose numbered marks do not match the source are skipped. Script replacements (`code`) of the file are added to the existing ones; an empty replacement (`"source code": ""`) removes one - for example those the export lists as `code_unused`. Names of terms and texts from the settings are only filled where nothing is set yet. What the importing user may not change is left out and counted (see *Permissions*). The format is described in `includes/exchange.php`.

## Permissions

A translation may not bring anything onto the site that the same user could not write into the content. In a multisite network only super admins have `unfiltered_html`; contributors, authors, editors and the administrators of a site do not.

-   **Translating** a post needs the right to edit it and to publish posts of its type. A contributor's translation would otherwise go online unseen as soon as someone publishes the post.
-   **Script replacements** (`code`) change the scripts of a post: only users with `unfiltered_html` can change them, on the translation page and on import. Others see them read-only; an import names what it did not take over.
-   **Translations of texts the translator does not escape itself** - strings in a script (a script may insert them as HTML), values in shortcodes and fields of a post - go through the HTML filter of posts when a user without `unfiltered_html` changes them and they contain a `<`. Texts of the page and attributes are escaped anyway and stay as typed.
-   **Texts from settings** carry the capability of their setting: a Customizer field that needs `unfiltered_html` (analytics code, custom CSS) does not appear for other users, and saving or importing leaves its translation as it is.
-   **Command line:** `bin/` runs with the rights of whoever runs the server (constant `DJS_ML_CLI`, also WP-CLI).

The rules live in `includes/access.php`.

## Command line

-   `php bin/extract.php <wordpress-dir> [slug] [domain] [language]` prints the same export as the backend.
-   `php bin/import.php <wordpress-dir> <language> <file.json> [domain]` reads translations; entries edited by hand are kept.

## Tests

`php tests/units.php` checks the parts that run without WordPress (what counts as text, the hints on texts a script compares, script replacements without effect, the data of Slider Revolution, the permissions, strings in scripts, the host of a language subdomain); it exits with 1 if a check fails. It only runs on the command line. Everything else is tested in a local single site and multisite network.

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
| filter `djs_ml_hreflang_query_args` | parameters that stay in the hreflang links: WordPress' public query variables plus what a view adds (e.g. `tab` of the toolbox); all others are dropped |
| `djs_ml_register_option_texts()`  | register the text fields of an option for translation                                           |
| `djs_ml_post_types()`             | the translated content types of the site (filter `djs_ml_post_types`)                           |
| `djs_ml_taxonomies()`             | their public taxonomies (filter `djs_ml_taxonomies`)                                            |
| `djs_ml_post_url($post, $lang)`   | address of a post in a language                                                                 |
| `djs_ml_post_content($post)`      | the stored content of a post in the requested language (before blocks and shortcodes)           |
| `djs_ml_post_description($post, $words, $more)` | the description of a post in the requested language as plain text: summary of the translation or start of the translated content |
| `djs_ml_url_post_id($url)`        | the post of an address of the main language; out-of-date addresses are resolved like WordPress |
| filter `djs_ml_foreign_url`       | the version of an address outside this site in a language (tools of other sites of the network) |
| filter `djs_ml_post_fields`       | the fields of the translation page of a post (title, address, summary ...)                      |
| query var `djs_ml_all`            | a query that shall also find posts without a version in the requested language                 |
| `djs_ml_frame_text($text)`        | a single text in the requested language, from the dictionary of menus and widgets               |
| filter `djs_ml_frame_sources`     | add texts to that dictionary (groups with `title` and `texts`)                                   |
| filter `djs_ml_block_attributes`  | names of block attributes that hold visible text (blocks in widgets)                            |
| filter `djs_ml_widget_html_fields` | fields of a classic widget that hold HTML                                                      |
| filter `djs_ml_home_available`    | whether the start page exists in a language                                                     |
| filter `djs_ml_shortcode_attributes` | names of shortcode attributes that hold visible text                                         |
| filter `djs_ml_meta_keys`         | the text fields (post meta) of a content type; without it every public field that holds text    |
| filter `djs_ml_plain_meta_keys`   | those of them that hold plain text, never HTML: a `<` in them is a character                     |
| filter `djs_ml_optional_meta_keys` | those that may stay in the main language without leaving the translation incomplete (names)     |
| filter `djs_ml_known_languages`   | languages offered in the settings                                                               |
| action `djs_ml_translation_saved` | after a translation of a post was saved                                                         |

## Known gaps

-   No built-in machine translation; translations are typed in or exchanged as a JSON file.
-   Of the Customizer, only fields of type text or textarea that store into an option or the theme settings can be translated. If a theme or plugin does not register its fields outside the Customizer, they appear after the Customizer has been opened once.
-   The search of a further language looks into the stored translations; it also finds a post by its source text.
-   An entry of Errors & Solutions that was edited and is then turned back into a post: its fields become paragraphs with German labels, which have to be translated again. Without edits the post has its old content and translation back.
-   Sentences a script builds from several strings are still translated string by string.
-   The sitemap of WordPress itself for the main language does not name the other languages; search engines find them through the `hreflang` links of the pages and the sitemap of each language.
