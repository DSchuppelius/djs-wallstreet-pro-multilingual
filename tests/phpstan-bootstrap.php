<?php
/*
 * Created on   : Wed Dec 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : phpstan-bootstrap.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
// Nur fuer PHPStan (phpstan.neon.dist): Konstanten, die erst zur Laufzeit feststehen, weil WordPress
// den Ordner des Plugins liefert. Ohne sie haelt die Analyse jede Verwendung fuer einen Fehler.
if (PHP_SAPI !== "cli") {
    exit;
}

define("WPINC", "wp-includes");
