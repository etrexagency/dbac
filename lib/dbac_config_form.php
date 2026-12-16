<?php

/**
 * Einstellungsformular von dbac: speichert wie rex_config_form und gleicht danach die Metainfo-Felder ab.
 */
class dbac_config_form extends rex_config_form
{
    protected function save()
    {
        $result = parent::save();
        if (true !== $result) {
            return $result;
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
