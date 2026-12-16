<?php

/**
 * Einstellungsformular von dbac: speichert wie rex_config_form und gleicht danach die Metainfo-Felder ab.
 */
class dbac_config_form extends rex_config_form
{
    protected function save()
    {
        $moduleBefore = (bool) rex_config::get('dbac', 'module');

        $result = parent::save();
        if (true !== $result) {
            return $result;
        }

        // Die Modul-Prüfung steckt im generierten Artikel-Cache: bei Änderung neu erzeugen lassen.
        if ($moduleBefore !== (bool) rex_config::get('dbac', 'module')) {
            dbac_clear_article_content_cache();
        }

        $errors = dbac_metainfo::sync();
        if ([] === $errors) {
            return true;
        }

        // Rückgabe als String: rex_form zeigt sie als Warnung an (Einstellungen sind bereits gespeichert).
        $addon = rex_addon::get('dbac');

        return $addon->i18n('config_metainfo_error') . '<br>' . implode('<br>', array_map('rex_escape', $errors));
    }
}
