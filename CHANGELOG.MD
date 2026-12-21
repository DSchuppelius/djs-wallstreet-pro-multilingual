### Versionhistory

#### Version 0.13.1:
    1. .htaccess: Git data, tests and command line scripts are no longer delivered by Apache (404).
       Before, .git/config could be read where the plugin is a Git working copy, and the tests
       could be run by visitors

#### Version 0.13.0:
    1. Media library (content type of DJS-Wallstreet-Pro Post-Types 1.30.0): title, address, summary
       and search terms per language in overview, catalog, evening programme, suggestions and the
       shared overview of a network; titles and introductions of the overview and of the page with
       the recordings can be translated with the texts of the settings. A translated post keeps its
       translation when it is taken over or turned back, old addresses of a language redirect to it
    2. Tests for the new content type

#### Version 0.12.0:
    1. Guides (content type of DJS-Wallstreet-Pro Post-Types 1.29.0): title, address, summary and
       search terms per language in overview, search, suggestions and the shared overview of a
       network; title and introduction of the overview and the box next to the steps can be
       translated with the texts of the settings. A translated post keeps its translation when it is
       taken over as a guide or turned back, old addresses of a language redirect to it
    2. What Errors & Solutions and Guides have in common moved to includes/catalogs.php; what only
       Errors & Solutions need stays in includes/solutions.php. Nothing changes for existing entries
    3. The notice on the page for taking over posts names the content type that is not translated yet
    4. Tests for the texts of the settings of both content types

#### Version 0.11.0:
    1. Errors & Solutions (content type of DJS-Wallstreet-Pro Post-Types 1.28.1): message, program,
       short solution, cause and notes belong to the dictionary of the entry, search terms to its
       details. Overview, event log, search field, suggestions and the shared overview of a network
       show title, address and fields in the requested language; title and introduction of the
       overview can be translated with the texts of the settings
    2. A translated post keeps its translation when it is taken over into Errors & Solutions. The
       dictionary knows its paragraphs with their labels ("Meldung: ..." / "Message: ..."), the
       fields need the text without them: both are added, hand-made entries win. The old address
       of a language redirects to the entry in that language, also with a translated name
    3. A notice on the page for taking over posts if posts are translated but the new content type
       is not: the entries would be missing in the further languages
    4. Index of entries across a network (DJS_Network_Index): title, address, summary and search
       terms per language for every content type that keeps one (includes/network-index.php)
    5. Fields with plain text (filter djs_ml_plain_meta_keys): "<deb@sury.org>" in a message is no
       markup and survives translating, saving and the HTML filter
    6. Program or service of an entry is usually a name: left untranslated it does not count as a gap
       (filter djs_ml_optional_meta_keys), so "only when complete" keeps the page online
    7. Fields of another content type no longer count as texts of a post (a post that had been
       another type kept them as open texts)
    8. Tools that are no longer translated lose their addresses of the further languages in the
       catalog; these only led back to the main language
    9. Languages as directories in a site that itself lies in a directory (multisite): addresses
       were not found on servers that pass the path as PATH_INFO as well
    10. Tests for the dictionary of posts taken over

#### Version 0.10.2:
    1. hreflang links point to the canonical address of each language: they copied every parameter
       of the requested address, so a visit with ?utm_source=..., a cache buster or the inputs of a
       tool produced alternates no search engine should index. Only WordPress' public query
       variables stay (p, page_id, s, paged ...) and what a page adds through the new filter
       djs_ml_hreflang_query_args (DJS-Wallstreet-Pro 3.60.1: ?tab= and ?view= of the toolbox).
       The language switcher keeps every parameter as before

#### Version 0.10.1:
    1. Font size and colour scheme chosen by the visitor (DJS-Wallstreet-Pro 3.48.7) apply to
       every language: with languages as subdomains the browser kept them per address, so the
       same page could be wider or narrower in one language than in the other. The plugin names
       the domain all languages share (filter djs_prefs_cookie_domain); nothing changes with
       languages as directories

#### Version 0.10.0:
    1. Web app (DJS-Wallstreet-Pro Post-Types 1.25.0): manifest and offline page follow the
       language of the address. Installed from an English page, the app is called by its English
       name, starts in the English toolbox and is a separate app from the German one. The service
       worker stays at the root of the site and serves every language in a directory; a language
       subdomain gets its own (filter djs_app_language_base)

#### Version 0.9.13:
    1. Security: script replacements ("code") changed the scripts of a post for every user who
       could edit it - editors and site administrators without unfiltered_html could bring their
       own JavaScript onto the page this way. Only users with unfiltered_html can change them now,
       on the translation page and on import; others see them read-only, the import counts what it
       left out ("denied")
    2. Security: translations of strings in scripts, of values in shortcodes and of fields went
       onto the page unfiltered. A user without unfiltered_html who changes one that contains a
       "<" now passes it through the HTML filter of posts. A translation in a script also escapes
       backtick, "${" and "<!--", so it can no longer start an expression in a template literal
    3. Security: texts from the settings ignored the capability of their Customizer setting - a
       site administrator could translate the analytics code of the theme (needs unfiltered_html)
       and so put JavaScript on every page of the language. Fields keep their capability now; the
       page, saving, export and import respect it. Fields learned before this version need
       unfiltered_html until the plugin asks the Customizer again (opening the page does)
    4. Translating needs the right to publish posts of the type: a contributor's translation went
       online unseen as soon as someone published the post
    5. Fixed: the language subdomain was not recognised with the default port in the host header
       (en.example.org:443) - the drop-in already ignored it
    6. tests/units.php only runs on the command line (it could be called over HTTP);
       dropin/sunrise.php and the loader it installs stop when called directly. bin/ sets
       DJS_ML_CLI and keeps all rights
    7. New: includes/access.php (who may change what), djs_ml_host_matches()

#### Version 0.9.12:
    1. Script replacements whose source code no longer stands in any script of the content had
       no effect without anyone noticing - for example after a script was changed in the main
       language, or after the scripts of a tool were moved to djs-number.js. The translation
       page now names them in the box "Script replacements", and the export lists them per post
       as "code_unused" (also with "open texts only")
    2. Documented: an empty replacement in the "code" of an import file removes a script
       replacement; the others are kept
    3. New: DJS_ML_Translator::unused_code()

#### Version 0.9.11:
    1. Fixed: the hint "match" missed longer texts that hold the text in other case - scripts
       often compare after toLowerCase() ("zurücksetzen" in a button labelled "Zurücksetzen").
       Longer texts are now found regardless of case; the code is still searched exactly

#### Version 0.9.10:
    1. Texts a script compares or uses as a key (check) now carry a hint in the export and on
       the translation page: "keep" when the text also stands where the translation does not
       reach (code, regular expressions, attributes such as value or data-*, templates with
       ${...}, data) or in a technical place, "match" when it stands inside longer texts of the
       page whose translation has to contain it the same way, "free" otherwise. "related" in
       the export names the places or texts; the backend shows them on the warning sign
    2. New: DJS_ML_Translator::check_hints(); js_tokens() can leave out comments

#### Version 0.9.9:
    1. Fixed: Open Graph (plugin "og") gave translated pages the description of the main
       language (og:description, twitter:description, itemprop="description"), because it reads
       excerpt and content straight from the database. They now hold the summary of the
       translation or the start of the translated content, cut as the plugin cuts them
    2. Fixed: Schema & Structured Data for WP did the same in JSON-LD (description of WebPage,
       BlogPosting ... and articleBody). Both now come from the translation
    3. Fixed: the navigation in the JSON-LD of Schema & Structured Data for WP
       (SiteNavigationElement) showed the names and addresses of the language in which it was
       first built, on the pages of every language - the plugin keeps one copy of the menu for
       all languages. While the site has further languages it is built per request, in its language
    4. Fixed: the related posts of Jetpack showed translated titles with the excerpt of the main
       language. The excerpt below each title now comes from the translation as well
    5. New functions djs_ml_post_content() and djs_ml_post_description() for plugins that read
       the content of a post themselves

#### Version 0.9.8:
    1. Fixed: the texts of a Slider Revolution slider (front page) stayed in the main language and
       were missing from the export. They are now listed under Translations > Settings, menus and
       widgets and in the export, as "Sliders", and appear translated in the HTML of the page, in
       the data of the slider script and in the slides it loads later
    2. Fixed: an embedded post of this site kept the title, link and preview of the main language
       on translated pages. Title, link and preview now follow the language of the page
    3. Fixed: links to an out-of-date address of this site (a page moved under another page, a
       changed slug) stayed in the main language on translated pages. They are resolved like
       WordPress resolves them when called and lead to the translated version. WordPress also
       finds the post of such an address again when it renews an embed
    4. Fixed: the embed view of a translated page (/page/embed/) under its translated address
       led to the main language
    5. A bare address or e-mail address on its own is no longer a text to translate (export,
       state of the translation), and an entry for one in an older dictionary is not applied.
       The state of all translations is recounted on the next visit to the backend
    6. Fixed: in directory mode, scripts that load data over REST got a broken address, because
       the language was a parameter of the REST base and they append their path to it (Slider
       Revolution loads its further slides that way). REST now carries the language at the
       front of the path like the pages (example.org/en/wp-json/...); the parameter still works
    7. Tests for the parts that run without WordPress: php tests/units.php

#### Version 0.9.7:
    1. Fixed: the biographical info of the authors (user profile) stayed in the main language in
       the author box below posts and on the author page, and the export did not contain it. It
       is now listed under Translations > Settings, menus and widgets and in the export, as
       "Authors"

#### Version 0.9.6:
    1. Fixed: wrong numbers in translated tools. Scripts that go on working with a formatted
       number expected the German notation: charts that read the displayed values drew wrong
       curves (198 instead of 19.8), and cutting off trailing zeros could turn 92,420 into
       92,42. Amounts typed with a decimal point (12.50) were read as 1250 in some tools, and
       thousands separators set by hand stayed German (3.480 instead of 3,480). These places
       are now adapted to the decimal point; empty decimals disappear as in the source (500 cm
       instead of 500.0 cm)
    2. The look module of the building calculators (Post-Types 1.23.2 or later) receives the
       source text of each translation, so check marks, tiles, gauge and tabs also appear on
       translated tools

#### Version 0.9.5:
    1. Fixed: links to a comment (list of the latest comments, links in contents) led to the
       requested language even if the comment belongs to another one and does not appear there

#### Version 0.9.4:
    1. Fixed: sentences with a link or other markup in widgets stayed in the main language,
       because saving damaged the markers of the translation. Translations already stored are
       repaired when they are read
    2. Fixed: a single emoji in a text could make the database refuse the whole translation of
       a post without a message (tables with the older character set utf8mb3)
    3. Widgets: text fields of classic widgets (e.g. the list of post formats), labels of blocks
       (e.g. search) and texts inside shortcodes can be translated
    4. Top posts of Jetpack show the translated titles
    5. Latest comments: only comments of the requested language, those of the main language as
       long as there are none. The link of a comment leads to the language it was written in

#### Version 0.9.3:
    1. Fixed: shortcodes inside a translated sentence lost their quotation marks; a shortcode
       that relies on its attributes ([age begin="..."]) could stop the whole page with an error
    2. Fixed: a sentence that shares its text block with a shortcode title stayed untranslated
       as soon as that title was translated
    3. Fixed: top-level pages with a translated address were not found when the permalinks
       start with the category
    4. Fixed: in a further language, the second and all following pages of a page (list of
       posts, split content, comments) led back to the first one
    5. Site title, tagline and the texts of the Customizer appear for translation and in the
       export without opening the Customizer first

#### Version 0.9.2:
    1. Links to tools of other sites of the network lead to their version in the requested
       language if there is one - in contents, menus and widgets, and for tool entries with an
       external address (needs DJS-Wallstreet-Pro Post-Types 1.23.1)
    2. Fixed: the address of a tool entry with an external address led to the backend in a
       further language
    3. Fixed: the sitemap of a further language listed such entries with their address on the
       other website
    4. New filter djs_ml_foreign_url

#### Version 0.9.1:
    1. Fixed: sections of a page (projects, services, testimonials, latest posts ...) showed the
       placeholders of the theme ("Lorem ipsum") in a further language when their content type
       was chosen for translation but nothing of it was translated yet. They now show the
       entries of the main language until the first one is translated. Archives, search, feeds
       and sitemaps still list only what is online in the language

#### Version 0.9.0:
    1. Fixed: the text fields of the Customizer that lie in the theme options (headings of the
       front page, meta description of the front page, notice on third-party scripts, contact
       line ...) never appeared for translation, because the toolbox already used that option.
       An option can now have several groups of texts
    2. Shortcodes: attributes with visible text (title, label, caption, x-title, y-title,
       labels ...) belong to the dictionary of the post - e.g. the titles of charts
    3. Images: the alt text of the featured image belongs to the dictionary of the post; alt
       texts of other images from the media library follow that dictionary or the one of menus
       and widgets
    4. The stored states are recomputed, because posts now count more texts

#### Version 0.8.1:
    1. Jetpack: the robots.txt of a further language no longer names the news sitemap, which
       does not exist there

#### Version 0.8.0:
    1. Own sitemap per language: sitemap.xml under the address of a further language lists
       start page, overviews, posts and terms of that language with their versions in the other
       languages (hreflang). It works whoever serves the sitemap of the main language - with
       Jetpack the address of a language showed the sitemap of the main language before
    2. Jetpack: the addresses of all further languages are added to its sitemap as well
    3. Cookie notice of the plugin GDPR Framework: heading, message, buttons and link text get
       a translation per language under "Settings, menus and widgets"
    4. That page groups options with the same title into one box (site title and tagline,
       the texts of the cookie notice)

#### Version 0.7.0:
    1. Fields of the content types (post meta): their texts belong to the dictionary of the
       post - on the translation page, in the state and in export and import. For the types of
       DJS-Wallstreet-Pro Post-Types (slider, service, portfolio, testimonial, team) the text
       fields are named; other types offer every public field that holds text
    2. Addresses of this site in such fields (button of a slider, link of a service) lead to
       the language version
    3. Forms of Contact Form 7: labels, placeholders, button and messages, translated under
       "Settings, menus and widgets"
    4. A shortcode standing alone in the content no longer counts as text to translate; the
       stored states are recomputed
    5. Fixed: links in the content led to the address of the main language under the language
       (one redirect more) since 0.6.0

#### Version 0.6.0:
    1. The frame of the site: site title, tagline and the text fields of the Customizer (theme
       and plugins) get a translation per language. The plugin notes the text fields when the
       Customizer is opened
    2. Menus: translated labels; items that point to a post or term follow its translation,
       custom links to this site lead to the language version
    3. Widgets: translated titles and texts (text, HTML and block widgets), links included
    4. Logo and search form lead to the start page of the language; the feed of a language
       carries the translated site title
    5. "Texts from the settings" became "Settings, menus and widgets"; export and import
       carry the dictionary of menus and widgets ("@strings")
    6. An option read in a further language and saved again keeps its texts of the main
       language in the database

#### Version 0.5.1:
    1. Subdomains in a network: Network Admin > Settings > Languages shows the state of the
       drop-in and installs it with one button (a loader in wp-content/sunrise.php, never over
       an existing file). The settings name the one step that is left, the line in wp-config.php

#### Version 0.5.0:
    1. Translation of any content type: Settings > Languages (site and network) choose the types
       to translate - posts, pages, the types of DJS-Wallstreet-Pro Post-Types. Per type a
       translation can be held back until it is complete (title and every text of the content);
       until then visitors of that language are led to the main language
    2. Posts and pages under the address of a language: translated title, address, content and
       excerpt. Sub-pages carry the translated addresses of their parents. Lists, archives,
       search, feeds and the navigation between posts show only what is online in the language;
       the search looks into the translations. Links in the content lead to the language version
    3. Categories, tags and other terms of the translated types: translated name and description
    4. Comments per language: a comment appears only under the language version it was written
       under; the comment count follows
    5. "Translations" in the menu of every translated type; export and import carry all types
       (key "type/path", tools keep their bare address) and the terms of every taxonomy
    6. Whether a translation is online is stored at the post (title, completeness) and
       recomputed when the settings change
    7. Sitemap of a language: translated types and terms only, start page under the language

#### Version 0.4.0:
    1. Settings for the whole network: Network Admin > Settings > Languages sets the further
       languages and the place of the language in the address for all sites. A site follows them
       until it chooses its own settings (Settings > Languages). The page lists all sites with
       their languages and the source of their settings
    2. Changing the settings of the network rebuilds the tool catalog of every site

#### Version 0.3.0:
    1. Export and import in the backend (Toolbox > Translations): one JSON file per site and
       language with the texts of all tools, the areas and the texts from the settings; with
       "open texts only" just what is still missing. The import keeps entries edited by hand and
       skips translations whose numbered marks do not match the source
    2. bin/extract.php and bin/import.php use the same format
    3. Translations page rebuilt: figures with progress for tools, texts, areas and texts from
       the settings; search and filter by state; progress and state per tool. The page of a tool
       shows main language and translation side by side, counts the open texts while typing and
       keeps the save button in view. Styles and script moved to assets/admin.css and admin.js
    4. The state of a tool is cached at the post, so that the overview stays fast with many tools

#### Version 0.2.0:
    1. Structure of the DJS-Wallstreet-Pro plugins (DJS_Base), German language file
    2. Settings > Languages: further languages and the place of the language in the address,
       per site. The main language follows the site language
    3. Tool catalog: translated titles, addresses and area names are stored in the catalog index
       of DJS-Wallstreet-Pro Post-Types (1.23.0 or newer) - translated tools of other sites of a
       network appear in the requested language, each with the address form of its site
    4. Areas of the toolbox: translated name and description on the edit screen of the area
    5. Translations page: tabs per language, state "title missing", script replacements are
       checked before saving
    6. Permalinks of translated tools carry the language everywhere (canonical, structured data)
    7. Subdomains: stylesheets, scripts and fonts are served from the language subdomain
    8. Language switcher: djs_ml_switcher() lists the languages of the site with the address of the
       current view; a view without a version leads to the toolbox of that language (filter
       djs_ml_language_home). The theme DJS-Wallstreet-Pro shows the switcher from 3.40.0
    9. Directory mode: requests in the background (REST, admin-ajax.php) carry the language as
       parameter djs_lang, so that search suggestions and the tool menu answer in the language
       of the page
   10. Sentences with formatting or a link inside are one entry with numbered marks
       (<1>...</1>) instead of fragments; entries for the single parts keep working. A
       translation whose marks do not match is ignored and marked on the translations page
   11. Texts from the toolbox settings (titles, introductions, notice below the tools) can be
       translated: Toolbox > Translations > Texts from the settings. The shared toolbox of a
       network shows its translated title on the other sites
   12. Sitemap of WordPress per language (/en/wp-sitemap.xml or en.example.org/wp-sitemap.xml)
       with the translated tools and the areas; robots.txt names the sitemaps of all languages

#### Version 0.1.0:
    1. Prototype
       1. Language in the address as directory (/en/) or subdomain (en.example.org), per site,
          multisite included (dropin/sunrise.php for subdomains in a network)
       2. Tools: one dictionary per tool and language, applied to HTML text and to the string
          literals of inline scripts; number format follows the language
       3. Script replacements for patterns over labels and endings appended in code
       4. Translated title, address, summary and search terms in the tool catalog
       5. hreflang, canonical, redirect to the main language where no translation exists
       6. Backend page to edit translations by hand; such entries survive machine runs
