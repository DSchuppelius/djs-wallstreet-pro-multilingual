### Versionhistory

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
