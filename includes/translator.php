<?php
/*
 * Created on   : Wed Dec 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : translator.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

// Uebersetzt Inhalte anhand eines Woerterbuchs [Quelltext => Uebersetzung], ohne den Aufbau
// anzufassen: Textknoten, Saetze mit Auszeichnung und einige Attribute im HTML, Zeichenketten im
// JavaScript.
// Dieselbe Zerlegung liefert auch die Liste der uebersetzbaren Texte (candidates), damit
// Auslesen und Ersetzen nie auseinanderlaufen.
final class DJS_ML_Translator {
    const ATTRIBUTES = ["placeholder", "title", "alt", "aria-label", "data-title", "data-label"];
    const SKIP_TEXT_IN = ["code", "pre", "kbd", "samp", "textarea"];
    // Ein Kurzcode im Text, oeffnend oder schliessend
    const SHORTCODE = '~(\[/?[a-zA-Z0-9][\w-]*(?:\s[^\[\]<>]*)?/?\])~';
    // Auszeichnung im Fliesstext: Ein Satz mit solchen Elementen bleibt ein Eintrag (siehe units).
    const INLINE = ["a", "abbr", "b", "bdi", "cite", "code", "dfn", "em", "i", "kbd", "mark", "q", "s", "samp", "small", "span", "strong", "sub", "sup", "u", "var"];
    // Aufrufe, deren Zeichenkette nie sichtbarer Text ist.
    const JS_TECH_CALLS = "getElementById|querySelector|querySelectorAll|addEventListener|removeEventListener|createElement|createElementNS|createEvent|getAttribute|setAttribute|removeAttribute|hasAttribute|closest|matches|getContext|getElementsByClassName|getElementsByTagName|classList\\.(?:add|remove|toggle|contains)|getItem|setItem|removeItem|getPropertyValue|setProperty|dispatchEvent|CustomEvent|Event|require|split|join|padStart|padEnd|RegExp|toFixed|charAt|substr|substring|slice";
    const JS_TECH_WORDS = ["div", "span", "p", "a", "button", "input", "select", "option", "label", "form", "table", "thead", "tbody", "tfoot", "tr", "th", "td", "pre", "strong", "em", "ul", "ol", "li", "svg", "path", "g", "rect", "line", "circle", "text", "canvas", "figure", "img", "small", "sup", "sub", "br", "hr", "h2", "h3", "h4", "fieldset", "legend", "textarea", "polyline", "polygon", "title", "tspan", "defs", "use", "click", "change", "submit", "keydown", "keyup", "keypress", "focus", "blur", "load", "resize", "scroll", "none", "block", "flex", "grid", "inline", "hidden", "visible", "number", "string", "object", "function", "undefined", "boolean", "checkbox", "radio", "range", "color", "type", "class", "style", "id", "name", "value", "href", "src", "role", "true", "false", "null", "ok", "warn", "error", "info", "start", "end", "middle", "left", "right", "center", "top", "bottom", "auto", "px", "em", "rem", "copy", "data", "for", "tabindex", "disabled", "checked", "selected", "width", "height", "fill", "stroke", "transform", "viewBox", "points", "use strict", "utf-8", "text/csv", "text/plain", "application/json", "download", "polite", "bold", "normal", "italic", "round", "butt", "square", "currentColor", "transparent", "evenodd", "nonzero", "POST", "GET", "json", "row", "col", "list", "bar", "pie", "doughnut", "radar"];

    // ---------- Zerlegung HTML ----------

    private static function tag_end(string $html, int $from, int $n): int {
        $quote = "";
        for ($i = $from + 1; $i < $n; $i++) {
            $ch = $html[$i];
            if ($quote !== "") {
                if ($ch === $quote) {
                    $quote = "";
                }
            } elseif ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === ">") {
                return $i + 1;
            }
        }
        return $n;
    }

    // Liste aus ["text", roh] | ["tag", roh, name, schliessend] | ["script"|"style", auf, inhalt, zu] | ["raw", roh]
    public static function segments(string $html): array {
        $out = [];
        $n = strlen($html);
        $i = 0;
        while ($i < $n) {
            $lt = strpos($html, "<", $i);
            if ($lt === false) {
                $out[] = ["text", substr($html, $i)];
                break;
            }
            if ($lt > $i) {
                $out[] = ["text", substr($html, $i, $lt - $i)];
            }
            if (substr_compare($html, "<!--", $lt, 4) === 0) {
                $e = strpos($html, "-->", $lt + 4);
                $e = $e === false ? $n : $e + 3;
                $out[] = ["raw", substr($html, $lt, $e - $lt)];
                $i = $e;
                continue;
            }
            if (!preg_match('~\G<(/?)([a-zA-Z][a-zA-Z0-9-]*)~', $html, $m, 0, $lt)) {
                $out[] = ["raw", "<"];
                $i = $lt + 1;
                continue;
            }
            $name = strtolower($m[2]);
            $e = self::tag_end($html, $lt, $n);
            $tag = substr($html, $lt, $e - $lt);
            $i = $e;
            if ($m[1] === "" && ($name === "script" || $name === "style")) {
                $c = stripos($html, "</" . $name, $i);
                if ($c === false) {
                    $c = $n;
                }
                $ce = $c < $n ? self::tag_end($html, $c, $n) : $n;
                $out[] = [$name, $tag, substr($html, $i, $c - $i), substr($html, $c, $ce - $c)];
                $i = $ce;
                continue;
            }
            $out[] = ["tag", $tag, $name, $m[1] === "/"];
        }
        return $out;
    }

    // Fasst Text mit Auszeichnung mittendrin zu einem Satz zusammen. Aus
    //   <strong>Hinweis:</strong> Der Wert gilt <em>pro Jahr</em>.
    // wird der Eintrag "<1>Hinweis:</1> Der Wert gilt <2>pro Jahr</2>." - die Elemente stehen als
    // nummerierte Platzhalter im Text, ihre Attribute bleiben draussen. Die Uebersetzung darf die
    // Platzhalter umstellen, muss aber jeden genau einmal enthalten.
    // Ergebnis: die Liste aus segments, Saetze darin als ["phrase", eintrag, rand vorn, rand hinten, tags, teile]
    // mit tags = [nummer => [oeffnend roh, schliessend roh]].
    public static function units(array $segments): array {
        $out = [];
        $run = [];
        $block = 0;
        $flush = static function () use (&$out, &$run): void {
            if ($run) {
                $phrase = self::phrase($run);
                if ($phrase) {
                    $out[] = $phrase;
                } else {
                    array_push($out, ...$run);
                }
                $run = [];
            }
        };
        foreach ($segments as $seg) {
            if ($seg[0] === "tag" && ($seg[2] === "pre" || $seg[2] === "textarea")) {
                $block = max(0, $block + ($seg[3] ? -1 : 1));
            }
            if ($block === 0 && ($seg[0] === "text" || ($seg[0] === "tag" && in_array($seg[2], self::INLINE, true)))) {
                $run[] = $seg;
            } else {
                $flush();
                $out[] = $seg;
            }
        }
        $flush();
        return $out;
    }

    // Ein Satz ist es nur, wenn Text ausserhalb der Auszeichnung steht - zwei Knoepfe oder zwei
    // Spalten nebeneinander (<span>Breite</span><span>Hoehe</span>) bleiben einzelne Eintraege.
    private static function phrase(array $run): ?array {
        $key = "";
        $tags = [];
        $stack = [];
        $number = 0;
        $outside = false;
        $inside = false;
        foreach ($run as $seg) {
            if ($seg[0] === "text") {
                $text = html_entity_decode($seg[1], ENT_QUOTES | ENT_HTML5, "UTF-8");
                if (preg_match('~</?\d+>~', $text)) {
                    return null;
                }
                if (self::has_words($text)) {
                    $outside = $outside || !$stack;
                }
                $inside = $inside || ($stack && trim($text) !== "");
                $key .= $text;
            } elseif (!$seg[3]) {
                if (substr($seg[1], -2) === "/>") {
                    return null;
                }
                $stack[] = [++$number, $seg[2]];
                $tags[$number] = [$seg[1], ""];
                $key .= "<" . $number . ">";
            } else {
                $open = array_pop($stack);
                if (!$open || $open[1] !== $seg[2]) {
                    return null;
                }
                $tags[$open[0]][1] = $seg[1];
                $key .= "</" . $open[0] . ">";
            }
        }
        if ($stack || !$tags || !$outside || !$inside) {
            return null;
        }
        preg_match('~^(\s*)(.*?)(\s*)$~su', $key, $m);
        return ["phrase", (string) preg_replace('~\s+~u', " ", $m[2]), $m[1], $m[3], $tags, $run];
    }

    // Enthaelt die Uebersetzung eines Satzes dieselben Platzhalter wie die Quelle, jeden einmal und
    // richtig geschachtelt? Texte ohne Platzhalter in der Quelle sind immer in Ordnung.
    public static function placeholders_match(string $source, string $translation): bool {
        preg_match_all('~<(/?)(\d+)>~', $source, $a);
        if (!$a[0]) {
            return true;
        }
        preg_match_all('~<(/?)(\d+)>~', $translation, $b, PREG_SET_ORDER);
        $want = $a[0];
        $have = array_column($b, 0);
        sort($want);
        sort($have);
        if ($want !== $have) {
            return false;
        }
        $stack = [];
        foreach ($b as $tag) {
            if ($tag[1] === "") {
                $stack[] = $tag[2];
            } elseif (array_pop($stack) !== $tag[2]) {
                return false;
            }
        }
        return !$stack;
    }

    private static function is_js(string $open_tag): bool {
        if (!preg_match('~\stype\s*=\s*["\']?([^"\'\s>]+)~i', $open_tag, $m)) {
            return true;
        }
        return (bool) preg_match('~^(text|application)/(java|ecma)script$|^module$~i', $m[1]);
    }

    // ---------- Zerlegung JavaScript ----------

    // Liste aus ["code", roh] | ["str", anfuehrungszeichen, inhalt roh]. Ohne $comments fehlen die
    // Kommentare im Code (ein Blockkommentar wird zu einem Leerzeichen) - zum Suchen, nicht zum Ausgeben.
    public static function js_tokens(string $js, bool $comments = true): array {
        $tokens = [];
        $n = strlen($js);
        $i = 0;
        $code = "";
        $last = "";
        while ($i < $n) {
            $ch = $js[$i];
            if ($ch === "/" && $i + 1 < $n) {
                $next = $js[$i + 1];
                if ($next === "/") {
                    $e = strpos($js, "\n", $i);
                    $e = $e === false ? $n : $e;
                    $code .= $comments ? substr($js, $i, $e - $i) : "";
                    $i = $e;
                    continue;
                }
                if ($next === "*") {
                    $e = strpos($js, "*/", $i + 2);
                    $e = $e === false ? $n : $e + 2;
                    $code .= $comments ? substr($js, $i, $e - $i) : " ";
                    $i = $e;
                    continue;
                }
                $regex_ok = $last === "" || strpos("(,=:[!&|?{};+-*%<>~^", $last) !== false
                    || preg_match('~\b(return|typeof|case|do|else|in|of|void)\s*$~', substr($code, -12));
                if ($regex_ok) {
                    $j = $i + 1;
                    $in_class = false;
                    $found = false;
                    while ($j < $n) {
                        $c = $js[$j];
                        if ($c === "\\") {
                            $j += 2;
                            continue;
                        }
                        if ($c === "\n") {
                            break;
                        }
                        if ($c === "[") {
                            $in_class = true;
                        } elseif ($c === "]") {
                            $in_class = false;
                        } elseif ($c === "/" && !$in_class) {
                            $found = true;
                            break;
                        }
                        $j++;
                    }
                    if ($found) {
                        $code .= substr($js, $i, $j + 1 - $i);
                        $i = $j + 1;
                        $last = "x";
                        continue;
                    }
                }
            }
            if ($ch === '"' || $ch === "'" || $ch === "`") {
                $j = $i + 1;
                while ($j < $n && $js[$j] !== $ch) {
                    if ($js[$j] === "\\") {
                        $j++;
                    }
                    $j++;
                }
                if ($code !== "") {
                    $tokens[] = ["code", $code];
                    $code = "";
                }
                $tokens[] = ["str", $ch, (string) substr($js, $i + 1, max(0, $j - $i - 1))];
                $i = $j + 1;
                $last = "x";
                continue;
            }
            $code .= $ch;
            if (!ctype_space($ch)) {
                $last = $ch;
            }
            $i++;
        }
        if ($code !== "") {
            $tokens[] = ["code", $code];
        }
        return $tokens;
    }

    public static function js_unescape(string $raw): string {
        if (strpos($raw, "\\") === false) {
            return $raw;
        }
        // Ersatzpaare zuerst, dann einzelne Kuerzel.
        $raw = preg_replace_callback('~\\\\u([dD][89abAB][0-9a-fA-F]{2})\\\\u([dD][c-fC-F][0-9a-fA-F]{2})~', static function ($m) {
            $code = 0x10000 + ((hexdec($m[1]) - 0xD800) << 10) + (hexdec($m[2]) - 0xDC00);
            return mb_chr($code, "UTF-8");
        }, $raw);
        return preg_replace_callback('~\\\\(u\{[0-9a-fA-F]+\}|u[0-9a-fA-F]{4}|x[0-9a-fA-F]{2}|.)~su', static function ($m) {
            $e = $m[1];
            if ($e[0] === "u" && strlen($e) > 1) {
                return mb_chr(hexdec(trim(substr($e, 1), "{}")), "UTF-8");
            }
            if ($e[0] === "x" && strlen($e) === 3) {
                return mb_chr(hexdec(substr($e, 1)), "UTF-8");
            }
            $map = ["n" => "\n", "t" => "\t", "r" => "\r", "b" => "\x08", "f" => "\f", "v" => "\v", "0" => "\0"];
            return $map[$e] ?? $e;
        }, $raw);
    }

    // Text als Inhalt einer Zeichenkette in Anfuehrungszeichen $quote. Backtick und "${" auch in den
    // anderen Arten: Eine Uebersetzung darf in einer Vorlage (`...`) keinen Ausdruck beginnen. "</" und
    // "<!--" stehen so im Script, ohne dass der Browser das Script-Element anders liest.
    public static function js_escape(string $text, string $quote): string {
        return strtr($text, ["\\" => "\\\\", $quote => "\\" . $quote, "`" => "\\`", "\${" => "\\\${", "\n" => "\\n", "\r" => "\\r", "</" => "<\\/", "<!--" => "\\x3C!--", "\u{2028}" => "\\u2028", "\u{2029}" => "\\u2029"]);
    }

    private static function has_words(string $text): bool {
        // Reine Kurzcodes ([contact-form-7 id="5"]) sind kein Text, eine Adresse allein auch nicht.
        return preg_match('~\p{L}{2,}~u', $text) && !preg_match('~^\s*(\[/?[a-zA-Z][\w-]*(\s[^\]]*)?\]\s*)+$~', $text) && !self::is_address($text);
    }

    // Eine Web- oder E-Mail-Adresse allein: Sie steht z. B. fuer einen eingebetteten Beitrag und muss
    // bleiben, wie sie ist - auch wenn ein aelteres Woerterbuch sie fuehrt (Sprache: content.php).
    private static function is_address(string $text): bool {
        return (bool) preg_match('~^\s*(?:https?://|www\.)\S+\s*$|^\s*[^\s@]+@[^\s@]+\.[a-z]{2,}\s*$~i', $text);
    }

    // Ist die Zeichenkette aus dem Script wahrscheinlich sichtbarer Text? Liefert "" (nein),
    // "text" (ja) oder "check" (wird im Script auch verglichen oder als Schluessel benutzt).
    private static function js_role(string $text, string $before, string $after): string {
        $plain = trim($text);
        if ($plain === "" || !self::has_words($plain)) {
            return "";
        }
        if (in_array($plain, self::JS_TECH_WORDS, true) || in_array(strtolower($plain), ["de-de", "en-us"], true)) {
            return "";
        }
        // Klassen, Selektoren, Kennungen, Farben, Adressen, Masse im CSS
        // (deutsche Zusammensetzungen wie "E-Mail" oder "Windows-Fernaufrufe" haben Grossbuchstaben und bleiben)
        if (preg_match('~^[#.]?[a-z0-9]+(?:[-_:.]+[a-z0-9]+)+$~', $plain) && preg_match('~[-_]~', $plain)) {
            return "";
        }
        if (preg_match('~^(?:[#.\[][\w\-\[\]="\' >:.,#()*+]+|https?://\S+|#[0-9a-fA-F]{3,8}|rgba?\(.*\)|[\d.]+(?:px|rem|em|%)|[a-z]+\([^)]*\))$~', $plain)) {
            return "";
        }
        // Klassenlisten: "btn btn-primary btn-sm"
        if (preg_match('~^[a-z0-9_-]+(?: [a-z0-9_-]+)*$~', $plain) && preg_match('~[a-z0-9]-[a-z0-9]|__~', $plain)) {
            return "";
        }
        if (preg_match('~(?:djs-|__|--)~', $plain) && !preg_match('~\s~', $plain)) {
            return "";
        }
        if (preg_match('~^[a-z]+(?:[A-Z][a-z0-9]*)+$~', $plain)) {
            return "";
        }
        $tail = substr($before, -60);
        if (preg_match('~(?:' . self::JS_TECH_CALLS . ')\(\s*$~', $tail)) {
            return "";
        }
        // Vergleich, Objektschluessel {"a": ...} oder Zugriff x["a"]
        if (preg_match('~(?:[=!]==?|\bcase|\b(?:indexOf|lastIndexOf|startsWith|endsWith|includes|replace)\()\s*$~', $tail) || preg_match('~^\s*[=!]==?~', $after)
            || (preg_match('~[{,]\s*$~', $tail) && preg_match('~^\s*:~', $after))
            || (preg_match('~[\w)\]]\[\s*$~', $tail) && preg_match('~^\s*\]~', $after))) {
            return "check";
        }
        return "text";
    }

    // ---------- Auslesen ----------

    // Alle uebersetzbaren Texte: [text => ["where" => [...], "check" => bool, "context" => string]]
    public static function candidates(string $html): array {
        $found = [];
        $add = static function (string $text, string $where, string $context = "", bool $check = false) use (&$found): void {
            if (!isset($found[$text])) {
                $found[$text] = ["where" => [], "check" => false, "context" => $context];
            }
            if (!in_array($where, $found[$text]["where"], true)) {
                $found[$text]["where"][] = $where;
            }
            $found[$text]["check"] = $found[$text]["check"] || $check;
        };
        $skip = 0;
        foreach (self::units(self::segments($html)) as $seg) {
            if ($seg[0] === "phrase") {
                $add($seg[1], "html");
                foreach ($seg[4] as $pair) {
                    foreach (self::attributes($pair[0]) as $attr) {
                        $text = trim(html_entity_decode($attr[2], ENT_QUOTES | ENT_HTML5, "UTF-8"));
                        if (self::has_words($text)) {
                            $add($text, "attr");
                        }
                    }
                }
            } elseif ($seg[0] === "text") {
                $text = trim(html_entity_decode($seg[1], ENT_QUOTES | ENT_HTML5, "UTF-8"));
                if ($skip === 0 && self::has_words($text)) {
                    $add($text, "html");
                }
            } elseif ($seg[0] === "tag") {
                if (in_array($seg[2], self::SKIP_TEXT_IN, true)) {
                    $skip = max(0, $skip + ($seg[3] ? -1 : 1));
                }
                foreach (self::attributes($seg[1]) as $attr) {
                    $text = trim(html_entity_decode($attr[2], ENT_QUOTES | ENT_HTML5, "UTF-8"));
                    if (self::has_words($text)) {
                        $add($text, "attr");
                    }
                }
            } elseif ($seg[0] === "script" && self::is_js($seg[1])) {
                $tokens = self::js_tokens($seg[2]);
                foreach ($tokens as $k => $tok) {
                    if ($tok[0] !== "str" || ($tok[1] === "`" && strpos($tok[2], '${') !== false)) {
                        continue;
                    }
                    $before = $k > 0 && $tokens[$k - 1][0] === "code" ? $tokens[$k - 1][1] : "";
                    $after = isset($tokens[$k + 1]) && $tokens[$k + 1][0] === "code" ? $tokens[$k + 1][1] : "";
                    $text = self::js_unescape($tok[2]);
                    $role = self::js_role($text, $before, $after);
                    if ($role !== "") {
                        $add($text, "js", substr($before, -40) . "…" . substr($after, 0, 25), $role === "check");
                    }
                }
            }
        }
        return $found;
    }

    // Hinweise zu den Eintraegen, die ein Script vergleicht oder als Schluessel nutzt ("check" aus
    // candidates): [text => ["hint" => ..., "related" => [...]]]. Die Uebersetzung erreicht einen Text
    // ueberall, wo er als Zeichenkette im Script oder als Text der Seite steht - auch an technischen
    // Stellen (classList.add("...")), aber nicht im Code selbst (Namen, regulaere Ausdruecke), in
    // Attributen wie value oder data-*, in Vorlagen mit ${...} und in Daten (JSON). Darauf beruht er:
    //   "keep"  steht auch dort oder an einer technischen Stelle: bleibt in der Hauptsprache, solange
    //           das Tool nicht angepasst ist ("related": die Stellen)
    //   "match" steht in laengeren Texten der Seite, die das Script zerlegen kann: Die Uebersetzung muss
    //           dort genauso vorkommen ("related": die Texte)
    //   "free"  nur als ganze Zeichenkette: frei zu uebersetzen
    // Ein Wort im Code kann zufaellig gleich lauten (Math.min) - die Stelle steht deshalb dabei.
    public static function check_hints(string $html, array $candidates): array {
        $checks = array_keys(array_filter($candidates, static fn($info) => !empty($info["check"])));
        if (!$checks) {
            return [];
        }
        // Wo die Uebersetzung nicht hinkommt (oder Technik trifft), je Art in einem Stueck
        $unreached = ["code" => [], "attribute" => [], "template" => [], "data" => [], "technical" => []];
        $other_attributes = static function (string $tag) use (&$unreached): void {
            if (preg_match_all('~\s([a-zA-Z_:][-\w:.]*)\s*=\s*(["\'])(.*?)\2~s', $tag, $m, PREG_SET_ORDER)) {
                foreach ($m as $x) {
                    if (!in_array(strtolower($x[1]), self::ATTRIBUTES, true)) {
                        $unreached["attribute"][] = $x[1] . '="' . html_entity_decode($x[3], ENT_QUOTES | ENT_HTML5, "UTF-8") . '"';
                    }
                }
            }
        };
        foreach (self::units(self::segments($html)) as $seg) {
            if ($seg[0] === "phrase") {
                foreach ($seg[4] as $pair) {
                    $other_attributes($pair[0]);
                }
            } elseif ($seg[0] === "tag") {
                $other_attributes($seg[1]);
            } elseif ($seg[0] === "script" && self::is_js($seg[1])) {
                $tokens = self::js_tokens($seg[2], false);
                foreach ($tokens as $k => $tok) {
                    if ($tok[0] === "code") {
                        $unreached["code"][] = $tok[1];
                        continue;
                    }
                    if ($tok[1] === "`" && strpos($tok[2], '${') !== false) {
                        $unreached["template"][] = $tok[1] . $tok[2] . $tok[1];
                        continue;
                    }
                    $before = $k > 0 && $tokens[$k - 1][0] === "code" ? $tokens[$k - 1][1] : "";
                    $after = isset($tokens[$k + 1]) && $tokens[$k + 1][0] === "code" ? $tokens[$k + 1][1] : "";
                    $text = self::js_unescape($tok[2]);
                    if (self::js_role($text, $before, $after) === "") {
                        $unreached["technical"][] = substr($before, -30) . $tok[1] . $text . $tok[1] . substr($after, 0, 10);
                    }
                }
            } elseif ($seg[0] === "script") {
                $unreached["data"][] = $seg[2];
            }
        }
        $unreached = array_map(static fn(array $list) => implode("\n", $list), $unreached);
        $texts = array_map("strval", array_keys($candidates));
        $hints = [];
        foreach ($checks as $text) {
            $text = (string) $text;
            $word = trim($text);
            $pattern = '~(?<![\p{L}\p{N}_$])' . preg_quote($word, "~") . '(?![\p{L}\p{N}_$])~u';
            $keep = [];
            foreach ($unreached as $kind => $all) {
                if ($all !== "" && preg_match_all($pattern, $all, $m, PREG_OFFSET_CAPTURE) && $m[0]) {
                    foreach (array_slice($m[0], 0, 3) as $hit) {
                        $keep[] = $kind . ": " . self::snippet($all, $hit[1], strlen($word));
                    }
                }
            }
            // Laengere Texte ohne Ruecksicht auf Gross- und Kleinschreibung: Scripts vergleichen oft
            // nach toLowerCase() ("zuruecksetzen" in der Beschriftung "Zuruecksetzen").
            $parts = $keep ? [] : array_values(array_filter($texts, static fn($other) => trim($other) !== $word && preg_match($pattern . "i", $other)));
            $hints[$text] = ["hint" => $keep ? "keep" : ($parts ? "match" : "free"), "related" => array_slice(array_values(array_unique($keep ?: $parts)), 0, 5)];
        }
        return $hints;
    }

    // Sonderersetzungen ($code wie bei translate()), deren Quellcode in keinem Script der Seite steht.
    // Sie bewirken nichts mehr, meist weil das Script in der Hauptsprache geaendert wurde - was sie
    // anpassen sollten, zeigt die Seite dann wieder wie in der Hauptsprache.
    public static function unused_code(string $html, array $code): array {
        $scripts = [];
        foreach ($code ? self::segments($html) : [] as $seg) {
            if ($seg[0] === "script" && self::is_js($seg[1])) {
                $scripts[] = $seg[2];
            }
        }
        $unused = [];
        foreach (array_keys($code) as $source) {
            $source = (string) $source;
            $found = false;
            foreach ($source !== "" ? $scripts : [] as $js) {
                if (strpos($js, $source) !== false) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $unused[] = $source;
            }
        }
        return $unused;
    }

    // Eine Fundstelle mit etwas Umgebung, auf einer Zeile
    private static function snippet(string $all, int $at, int $length): string {
        $start = max(0, $at - 30);
        $line_start = strrpos(substr($all, 0, $at), "\n");
        $start = $line_start !== false && $line_start + 1 > $start ? $line_start + 1 : $start;
        $end = strpos($all, "\n", $at + $length);
        $end = min($end === false ? strlen($all) : $end, $at + $length + 30);
        $piece = mb_convert_encoding(substr($all, $start, $end - $start), "UTF-8", "UTF-8");
        return trim((string) preg_replace('~\s+~u', " ", $piece));
    }

    private static function attributes(string $tag): array {
        if (!preg_match_all('~\s(' . implode("|", self::ATTRIBUTES) . ')\s*=\s*(["\'])(.*?)\2~si', $tag, $m, PREG_SET_ORDER)) {
            return [];
        }
        return array_map(static fn($x) => [$x[0], strtolower($x[1]), $x[3], $x[2]], $m);
    }

    // ---------- Ersetzen ----------

    private static function lookup(array $dict, string $text): ?string {
        if (isset($dict[$text]) && $dict[$text] !== "") {
            return (string) $dict[$text];
        }
        // Umgebender Leerraum gehoert nicht zum Eintrag ("Jahre" gilt auch fuer " Jahre").
        $core = trim($text);
        if ($core !== $text && $core !== "" && isset($dict[$core]) && $dict[$core] !== "") {
            preg_match('~^(\s*).*?(\s*)$~su', $text, $m);
            return $m[1] . $dict[$core] . $m[2];
        }
        return null;
    }

    // Uebersetzten Text maskieren, Kurzcodes darin aber ausfuehrbar lassen: Aus [age begin="1995-02-01"]
    // wuerde sonst [age begin=&quot;1995-02-01&quot;]. Kurzcodes der Quelle kommen so zurueck, wie sie dort stehen.
    private static function escape(string $text, string $source): string {
        if (strpos($text, "[") === false) {
            return esc_html($text);
        }
        $known = [];
        preg_match_all(self::SHORTCODE, $source, $m);
        foreach ($m[0] as $raw) {
            $known[html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, "UTF-8")] = $raw;
        }
        $out = "";
        foreach (preg_split(self::SHORTCODE, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text] as $k => $part) {
            $out .= $k % 2 === 0 ? esc_html($part) : ($known[$part] ?? htmlspecialchars($part, ENT_NOQUOTES, "UTF-8", false));
        }
        return $out;
    }

    // $code: Sonderersetzungen im Script [Quellcode => Ersatz], angewandt vor dem Woerterbuch. Fuer die
    // wenigen Stellen, an denen ein Script sichtbaren Text nicht als Zeichenkette fuehrt - regulaere
    // Ausdruecke ueber Beschriftungen (/^(Steigung|Neigung)/) oder angehaengte Endungen ("Podest"+"e").
    public static function translate(string $html, array $dict, string $from_tag = "de-DE", string $to_tag = "en-US", array $code = []): string {
        $out = "";
        $skip = 0;
        $tag = static function (string $tag) use ($dict): string {
            foreach (self::attributes($tag) as $attr) {
                $value = html_entity_decode($attr[2], ENT_QUOTES | ENT_HTML5, "UTF-8");
                $hit = self::is_address($value) ? null : self::lookup($dict, $value);
                if ($hit !== null) {
                    $tag = str_replace($attr[0], " " . $attr[1] . "=" . $attr[3] . esc_attr($hit) . $attr[3], $tag);
                }
            }
            return $tag;
        };
        $units = [];
        foreach (self::units(self::segments($html)) as $unit) {
            if ($unit[0] !== "phrase") {
                $units[] = $unit;
                continue;
            }
            $hit = isset($dict[$unit[1]]) && $dict[$unit[1]] !== "" ? (string) $dict[$unit[1]] : null;
            if ($hit === null || !self::placeholders_match($unit[1], $hit)) {
                // Ohne Eintrag fuer den Satz gelten die Eintraege seiner Teile (aeltere Woerterbuecher).
                array_push($units, ...$unit[5]);
                continue;
            }
            $text = "";
            $source = implode("", array_column($unit[5], 1));
            foreach (preg_split('~(</?\d+>)~', $hit, -1, PREG_SPLIT_DELIM_CAPTURE) as $k => $part) {
                if ($k % 2 === 0) {
                    $text .= self::escape($part, $source);
                } else {
                    $pair = $unit[4][(int) trim($part, "</>")];
                    $text .= $part[1] === "/" ? $pair[1] : $tag($pair[0]);
                }
            }
            $units[] = ["raw", $unit[2] . $text . $unit[3]];
        }
        foreach ($units as $seg) {
            if ($seg[0] === "text") {
                $core = trim($seg[1]);
                $plain = html_entity_decode($core, ENT_QUOTES | ENT_HTML5, "UTF-8");
                $hit = $skip === 0 && $core !== "" && !self::is_address($plain) ? self::lookup($dict, $plain) : null;
                $out .= $hit === null ? $seg[1] : str_replace($core, self::escape($hit, $core), $seg[1]);
            } elseif ($seg[0] === "tag") {
                if (in_array($seg[2], self::SKIP_TEXT_IN, true)) {
                    $skip = max(0, $skip + ($seg[3] ? -1 : 1));
                }
                $out .= $tag($seg[1]);
            } elseif ($seg[0] === "script") {
                $out .= $seg[1] . (self::is_js($seg[1]) ? self::translate_js($code ? strtr($seg[2], $code) : $seg[2], $dict, $from_tag, $to_tag) : $seg[2]) . $seg[3];
            } elseif ($seg[0] === "style") {
                $out .= $seg[1] . $seg[2] . $seg[3];
            } else {
                $out .= $seg[1];
            }
        }
        return $out;
    }

    // Zahlen, die ein Script nach dem Formatieren weiterverarbeitet. toLocaleString() liefert in der
    // Zielsprache 1,234.50 statt 1.234,50 - wer dann am Komma Nullen abschneidet oder die Anzeige wieder
    // einliest (Kurven), kaeme auf falsche Werte: aus 92,420 wuerde 92,42, aus 19.8 wuerde 198.
    private static function js_numbers(string $js): string {
        $none = '(?:""|\'\')';
        $zero = '0+\+?\$/';
        $rules = [
            // Einlesen: .replace(/\./g, "").replace(",", ".") - auch Eingaben, also 1,234.50 wie 34,90 und 0,125:
            // Tausender trennt nur ein Komma vor genau drei Ziffern, jedes andere bleibt ein Dezimalkomma.
            '~(?:\.replace\(\s*/\\\\\./g\s*,\s*' . $none . '\s*\)|\.split\(\s*["\']\.["\']\s*\)\s*\.join\(\s*' . $none . '\s*\))(\s*\.replace\(\s*(?:","|\',\'|/,/g?)\s*,\s*(?:"\."|\'\.\')\s*\))~' => '.replace(/^(\\\\D*0),/,"\\$1.").replace(/,(?=\\\\d{3}(?!\\\\d))/g,"")$1',
            // Tausenderpunkte der Eingabe: if (/^\d{1,3}(\.\d{3})+$/.test(t)) { t = t.replace(/\./g, "") - 0,125 ist keine
            '~(?:\\\\d|\[0-9\])\{1,3\}(\((?:\?:)?)\\\\\.((?:\\\\d|\[0-9\])\{3\}\)\+\$/\.test\((\w+)\)\s*\)\s*\{\s*(?:\3\s*=\s*|return\s+Number\(\s*)\3\.replace\(\s*/)\\\\\.(/g)~' => '[1-9]\\\\d{0,2}$1,$2,$4',
            // Komma von Hand gesetzt: .replace(/\./g, ",")
            '~(\.replace\(\s*/\\\\\./g?\s*,\s*["\']),(["\']\s*\))~' => '$1.$2',
            // Zahl im Text suchen: \d[\d.]*(?:,\d+)?
            '~\[\\\\d\.\]([*+])\(\?:,\\\\d([*+])\)\?~' => '[\\\\d,]$1(?:\\\\.\\\\d$2)?',
            // Nullen nur hinter dem Komma: if (s.indexOf(",") >= 0) { s = s.replace(/0+$/, "")
            '~(\.indexOf\(\s*["\']),(["\']\s*\)[^;{}"\']{0,12}\{?\s*(?:return\s+)?[\w.=\s]{1,40}\.replace\(\s*/' . $zero . ')~' => '$1.$2',
            // ... und das Komma selbst, wenn nichts mehr dahinter steht
            '~(' . $zero . '\s*,\s*(?:"[^"]*"|\'[^\']*\')\s*\)\s*\.replace\(\s*/),(\$/)~' => '$1\\\\.$2',
            // Leere Nachkommastellen: .replace(/,0$/, ""), /,?0+$/, /(,\d*?)0+$/, /(,[0-9]*[1-9])0+$/, /,(\d*?)0+$/
            '~(\.replace\(\s*/\(?),(\??\(?(?:(?:\[0-9\]|\\\\d)\*\??)?(?:\[1-9\])?\)?' . $zero . '\s*,\s*(?:["\'](?!,)|function))~' => '$1\\\\.$2',
            '~(\.replace\(\s*/),(\((?:\[0-9\]|\\\\d)\*\??\)' . $zero . '\s*,\s*["\']),(\$1["\'])~' => '$1\\\\.$2.$3',
            '~(\.replace\(\s*["\']),(0+["\']\s*,\s*' . $none . '\s*\))~' => '$1.$2',
            '~(/\\\\\.\?' . $zero . '\s*,\s*function\s*\((\w+)\)\s*\{\s*return\s+\2\.charAt\(0\)\s*===\s*["\']),~' => '$1.',
        ];
        // Tausenderpunkte von Hand: .replace(/\B(?=(\d{3})+(?!\d))/g, "."). Setzt das Script auch das Dezimalkomma
        // selbst (","+t.slice(...), q += ","), bliebe 1,234,5 - dann gehoeren beide in die Sonderersetzungen.
        if (!preg_match('~["\'],["\']\s*\+\s*\w+\.(?:slice|split|substr)|\+=\s*["\'],["\']~', $js)) {
            $rules['~(\.replace\(\s*/\\\\B\(\?=\(\\\\d\{3\}\)\+(?:\(\?!\\\\d\)|\$)\)/g\s*,\s*["\'])\.(["\']\s*\))~'] = '$1,$2';
        }
        return preg_replace(array_keys($rules), array_values($rules), $js) ?? $js;
    }

    public static function translate_js(string $js, array $dict, string $from_tag, string $to_tag): string {
        // Dezimalkomma -> Dezimalpunkt; die uebrigen bekannten Sprachen schreiben das Komma wie das Deutsche.
        $point = $from_tag === "de-DE" && str_starts_with($to_tag, "en");
        $tokens = self::js_tokens($point ? self::js_numbers($js) : $js);
        $out = "";
        foreach ($tokens as $k => $tok) {
            if ($tok[0] === "code") {
                $out .= $tok[1];
                continue;
            }
            [, $q, $raw] = $tok;
            if ($q === "`" && strpos($raw, '${') !== false) {
                $out .= $q . $raw . $q;
                continue;
            }
            $text = self::js_unescape($raw);
            if ($text === $from_tag) {
                // Zahlen- und Datumsformat: toLocaleString("de-DE") -> Zielsprache
                $out .= $q . $to_tag . $q;
                continue;
            }
            // Von Hand gesetztes Dezimalkomma: x.toFixed(2).replace(".", ",") -> Punkt bleibt Punkt
            if ($text === "," && $point && $k >= 3 && $tokens[$k - 1][0] === "code" && trim($tokens[$k - 1][1]) === ","
                && $tokens[$k - 2][0] === "str" && self::js_unescape($tokens[$k - 2][2]) === "."
                && $tokens[$k - 3][0] === "code" && preg_match('~\.replace\(\s*$~', $tokens[$k - 3][1])
                && isset($tokens[$k + 1]) && preg_match('~^\s*\)~', $tokens[$k + 1][1])) {
                $out .= $q . "." . $q;
                continue;
            }
            $hit = self::lookup($dict, $text);
            $out .= $q . ($hit === null ? $raw : self::js_escape($hit, $q)) . $q;
        }
        return $out;
    }
}
