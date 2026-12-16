<?php

// Diese Datei ist keine Pflichdatei mehr.
// Die `boot.php` wird bei jeder Aktion in REDAXO ausgeführt (Frontend und Backend). Hier können beliebige Befehle ausgeführt werden.
// Dokumentation AddOn Aufbau und Struktur https://redaxo.org/doku/master/addon-struktur

$addon = rex_addon::get('dbac');

// Eigene PHP-Funktionen im Backend und Frontend einbinden
$addon->includeFile('functions/dbac_functions.php');

// AddOn-Rechte (permissions) registieren
// Hinweis: In der `de_de.lang`-Datei sind Text-Einträge für das Backend vorhanden (z.B. perm_general_demo_addon[])
if (rex::isBackend() && is_object(rex::getUser())) {
    rex_perm::register('dbac[]');
}


// Hinweis: Die Metainfo-Felder werden nicht mehr hier angelegt/entfernt, sondern nur beim Speichern
// der Einstellungen sowie in install.php und update.php (siehe lib/dbac_metainfo.php).

// Checkbox Werte auslesen
$activateInMediapool = rex_config::get('dbac', 'mediapool');
$activateInPages = rex_config::get('dbac', 'page');
$activateInModules = rex_config::get('dbac', 'module');

// CSS im Frontend einbinden wenn in den Einstellungen Seiten aktiviert
if ($activateInPages && rex::isFrontend()) {
    rex_extension::register('OUTPUT_FILTER', function (rex_extension_point $ep) use ($addon) {
        $cssUrl = rex::getServer() . 'assets/addons/dbac/css/style.css?v=' . time();
        $cssTag = '<link rel="stylesheet" href="' . $cssUrl . '">' . PHP_EOL;

        // Stylesheet korrekt im <head> einfügen
        return str_replace('</head>', $cssTag . '</head>', $ep->getSubject());
    });
}


/**  MODULE **/
if ($activateInModules) {
    registerEP_SLICE_SHOW();
}

/**  MEDIENPOOL **/
// Gilt nur für Auslieferungen über den Media Manager (MEDIA_MANAGER_BEFORE_SEND), im Frontend und im
// Backend (der Media Manager liefert auch unter /redaxo/index.php?rex_media_type=… ohne Login aus).
// Direkte Aufrufe von /media/<datei> werden NICHT geprüft.
if ($activateInMediapool) {
    registerEP_MEDIA_MANAGER_BEFORE_SEND();

    // Übergangslösung: flatpickr für die dbac-Datumsfelder im Metainfo-Overlay von MediaPlace.
    // Details in assets/js/flatpickr-dynamic.js und im README (Zusammenspiel mit MediaPlace).
    if (rex::isBackend() && rex::getUser()
        && rex_addon::get('mediaplace')->isAvailable()
        && rex_addon::get('flatpickr')->isAvailable()) {
        rex_extension::register('OUTPUT_FILTER', static function (rex_extension_point $ep) use ($addon) {
            $subject = $ep->getSubject();
            $script = rex_file::get($addon->getPath('assets/js/flatpickr-dynamic.js'));
            if (!$script || !str_contains($subject, '</body>')) {
                return null;
            }

            return str_replace(
                '</body>',
                '<script nonce="' . rex_response::getNonce() . '">' . $script . '</script></body>',
                $subject,
            );
        }, rex_extension::LATE);
    }
}

/**  ARTIKEL **/
if ($activateInPages && rex::isFrontend()) {
    registerEP_ART_INIT();
}
