<?php

// Diese Datei ist keine Pflichtdatei mehr.

// AddOn-Objekt bereitstellen und Data-Verzeichnis löschen (redaxo/data/addons/dbac/)
// Im AddOn-Kontext wäre auch $this->getDataPath() möglich

$addon = rex_addon::get('dbac');

rex_dir::delete($addon->getDataPath());

// Generierte Artikelinhalte enthalten Aufrufe von dbac_slice_visible(): neu erzeugen lassen.
foreach (glob(rex_path::addonCache('structure', '*.content')) ?: [] as $file) {
    rex_file::delete($file);
}

// SQL-Anweisungen können auch weiterhin über die `uninstall.sql` ausgeführt werden.
// Empfohlen wird aber die SQL-Anweisungen in der `uninstall.php` auszuführen
// Siehe auch https://redaxo.org/doku/master/datenbank-tabellen
// Die Tabelle des Demo-AddOns wird hier gelöscht
rex_sql_table::get(rex::getTable('dbac'))->drop();

// Mit einer rex_functional_exception kann die Deistallation mit einer Fehlermeldung abgebrochen werden.
$somethingIsWrong = false;
if ($somethingIsWrong) {
    throw new rex_functional_exception('Something is wrong');
}

// Alternativ kann ähnlich wie in R4 mit den Properties `install` und `installmsg` die Deinstallation als nicht erfolgreich markiert werden.
// Im Gegensatz zu R4 muss für eine erfolgreiche Deinstallation keine Property mehr gesetzt werden.
if ($somethingIsWrong) {
    $addon->setProperty('installmsg', 'Something is wrong');
    $addon->setProperty('install', true);
}
