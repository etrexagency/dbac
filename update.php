<?php

// Die `update.php` wird ausgeführt, wenn eine Aktualisierung über den Installer erfolgt.
// Die `update.php` wird nicht bei einem manuellen Update ausgeführt.
//
// Sie läuft aus dem Verzeichnis der NEUEN Version, deren lib/ aber noch nicht im Autoloader ist.
// Deshalb die Klasse direkt einbinden.

if (!class_exists('dbac_metainfo', false)) {
    require_once __DIR__ . '/lib/dbac_metainfo.php';
}

// Ab 1.2.0 steckt die Modul-Prüfung als Laufzeit-Prüfung im generierten Artikel-Cache. Alte Cache-Dateien
// enthalten noch die beim Generieren getroffene Entscheidung (Sicherheitslücke) und müssen weg.
foreach (glob(rex_path::addonCache('structure', '*.content')) ?: [] as $file) {
    rex_file::delete($file);
}

// Ab 1.1.11 werden die Metainfo-Felder nicht mehr in boot.php angelegt. Einmal abgleichen, damit
// z. B. verwaiste Spalten (Spalte vorhanden, Eintrag in rex_metainfo_field fehlt) nachgetragen werden.
dbac_metainfo::sync();
