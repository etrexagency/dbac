<?php

/**
 * Legt die Metainfo-Felder von dbac an bzw. entfernt sie.
 *
 * Wird nur beim Speichern der Einstellungen (dbac_config_form), in install.php und in update.php
 * aufgerufen, nicht bei jedem Request.
 */
class dbac_metainfo
{
    /** Typ-Labels aus rex_metainfo_type */
    private const TYPE_TEXT = 'text';
    private const TYPE_LEGEND = 'legend';

    /**
     * Gleicht die Felder mit den Einstellungen ab: aktivierte Bereiche erhalten ihre Felder,
     * abgewählte verlieren sie.
     *
     * @param array<string, mixed>|null $config Werte für `mediapool` und `page`; null = aus rex_config
     *                                          (Fallback auf default_config aus package.yml)
     *
     * @return list<string> Fehlermeldungen (leer = alles in Ordnung); jede ist bereits geloggt
     */
    public static function sync(?array $config = null): array
    {
        $addon = rex_addon::get('dbac');

        if (!rex_addon::get('metainfo')->isAvailable()) {
            return [self::logError('Metainfo-AddOn ist nicht verfügbar, Felder können nicht angelegt werden.')];
        }

        require_once rex_path::addon('metainfo', 'functions/function_metainfo.php');
        self::ensureMetaTables();

        $defaults = (array) $addon->getProperty('default_config', []);
        $isActive = static function (string $key) use ($config, $addon, $defaults): bool {
            if (null !== $config && array_key_exists($key, $config)) {
                return (bool) $config[$key];
            }
            return (bool) $addon->getConfig($key, $defaults[$key] ?? false);
        };

        $errors = [];
        foreach (['mediapool' => 'med_', 'page' => 'art_'] as $configKey => $prefix) {
            $fields = self::fieldDefinitions($prefix);

            if ($isActive($configKey)) {
                foreach ($fields as $field) {
                    $typeId = self::getTypeId($field['type']);
                    if (null === $typeId) {
                        $errors[] = self::logError(sprintf('Feld "%s": Metainfo-Typ "%s" nicht gefunden.', $field['name'], $field['type']));
                        continue;
                    }
                    $error = self::ensureField($field['name'], $field['title'], $field['priority'], $field['attributes'], $typeId);
                    if (null !== $error) {
                        $errors[] = $error;
                    }
                }
            } else {
                foreach ($fields as $field) {
                    $error = self::removeField($field['name']);
                    if (null !== $error) {
                        $errors[] = $error;
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Stellt sicher, dass ein Metainfo-Feld existiert.
     *
     * - Eintrag in rex_metainfo_field vorhanden: nichts tun (Typ ist keine Bedingung).
     * - Spalte vorhanden, Eintrag fehlt (z. B. nach DB-Kopie): Eintrag nachtragen, Spalte und Daten bleiben.
     * - sonst: rex_metainfo_add_field() und dessen Rückgabe prüfen.
     *
     * @return string|null Fehlermeldung (bereits geloggt) oder null bei Erfolg
     */
    public static function ensureField(string $name, string $title, int $priority, string $attributes, int $typeId): ?string
    {
        try {
            if (self::fieldEntryExists($name)) {
                if (!self::columnExists($name)) {
                    // Nicht reparieren (Vorgabe: nichts tun), aber sichtbar machen.
                    self::logError(sprintf('Feld "%s": Eintrag in %s vorhanden, Spalte in %s fehlt.', $name, rex::getTable('metainfo_field'), (string) self::metaTable($name)));
                }
                return null;
            }

            if (self::columnExists($name)) {
                self::restoreFieldEntry($name, $title, $priority, $attributes, $typeId);
                return null;
            }

            $result = rex_metainfo_add_field($title, $name, $priority, $attributes, $typeId, '', '', '', '', '');
        } catch (Throwable $e) {
            return self::logError(sprintf('Feld "%s" konnte nicht angelegt werden: %s', $name, $e->getMessage()));
        }

        if (true !== $result) {
            $message = is_string($result) && '' !== $result ? $result : 'unbekannter Fehler';
            return self::logError(sprintf('Feld "%s" konnte nicht angelegt werden: %s', $name, $message));
        }

        return null;
    }

    /**
     * Entfernt ein Feld über rex_metainfo_delete_field(), sofern es in rex_metainfo_field eingetragen ist.
     * Verwaiste Spalten (ohne Eintrag) bleiben unangetastet, damit keine Daten verloren gehen.
     *
     * @return string|null Fehlermeldung (bereits geloggt) oder null bei Erfolg / nichts zu tun
     */
    public static function removeField(string $name): ?string
    {
        try {
            if (!self::fieldEntryExists($name)) {
                return null;
            }
            $result = rex_metainfo_delete_field($name);
        } catch (Throwable $e) {
            return self::logError(sprintf('Feld "%s" konnte nicht entfernt werden: %s', $name, $e->getMessage()));
        }

        if (true !== $result) {
            $message = is_string($result) && '' !== $result ? $result : 'unbekannter Fehler';
            return self::logError(sprintf('Feld "%s" konnte nicht entfernt werden: %s', $name, $message));
        }

        return null;
    }

    /**
     * ID eines Metainfo-Typs anhand seines Labels (z. B. "text", "legend").
     */
    public static function getTypeId(string $label): ?int
    {
        $sql = rex_sql::factory();
        $sql->setQuery('SELECT id FROM ' . $sql->escapeIdentifier(rex::getTable('metainfo_type')) . ' WHERE label = :label LIMIT 1', ['label' => $label]);

        return $sql->getRows() > 0 ? (int) $sql->getValue('id') : null;
    }

    public static function fieldEntryExists(string $name): bool
    {
        $sql = rex_sql::factory();
        $sql->setQuery('SELECT id FROM ' . $sql->escapeIdentifier(rex::getTable('metainfo_field')) . ' WHERE name = :name LIMIT 1', ['name' => $name]);

        return $sql->getRows() > 0;
    }

    public static function columnExists(string $name): bool
    {
        $table = self::metaTable($name);
        if (!$table) {
            return false;
        }

        // Instanz-Cache leeren, damit Änderungen aus demselben Request sichtbar sind.
        rex_sql_table::clearInstance($table);

        return rex_sql_table::get($table)->hasColumn($name);
    }

    /**
     * Definition der dbac-Felder für ein Präfix (`med_` oder `art_`).
     *
     * @return list<array{name: string, title: string, priority: int, attributes: string, type: string}>
     */
    public static function fieldDefinitions(string $prefix): array
    {
        $addon = rex_addon::get('dbac');
        $locale = str_contains(rex_i18n::getLocale(), 'en') ? 'en' : 'de';
        $dateAttributes = 'class="form-control flatpickr" data-enableTime=true data-locale=' . $locale;

        return [
            ['name' => $prefix . 'legend_access_control', 'title' => $addon->i18n('visibility'), 'priority' => 0, 'attributes' => '', 'type' => self::TYPE_LEGEND],
            ['name' => $prefix . 'publication_date', 'title' => $addon->i18n('publication_date'), 'priority' => 1, 'attributes' => $dateAttributes, 'type' => self::TYPE_TEXT],
            ['name' => $prefix . 'deactivation_date', 'title' => $addon->i18n('deactivation_date'), 'priority' => 2, 'attributes' => $dateAttributes, 'type' => self::TYPE_TEXT],
        ];
    }

    /**
     * Trägt ein Feld in rex_metainfo_field nach, dessen Spalte schon existiert.
     * Entspricht dem Insert in rex_metainfo_add_field(), ohne die Spalte anzulegen.
     */
    private static function restoreFieldEntry(string $name, string $title, int $priority, string $attributes, int $typeId): void
    {
        $table = rex::getTable('metainfo_field');

        $sql = rex_sql::factory();
        $sql->setTable($table);
        $sql->setValue('title', $title);
        $sql->setValue('name', $name);
        $sql->setValue('priority', $priority);
        $sql->setValue('attributes', $attributes);
        $sql->setValue('type_id', $typeId);
        $sql->setValue('default', '');
        $sql->setValue('params', '');
        $sql->setValue('validate', '');
        $sql->setValue('restrictions', '');
        $sql->setValue('callback', '');
        $sql->addGlobalUpdateFields();
        $sql->addGlobalCreateFields();
        $sql->insert();

        $prefix = rex_metainfo_meta_prefix($name);
        rex_sql_util::organizePriorities($table, 'priority', 'name LIKE ' . $sql->escape($sql->escapeLikeWildcards($prefix) . '%'), 'priority, updatedate');

        rex_logger::factory()->log('info', sprintf('dbac: Eintrag für bestehende Spalte "%s" in %s nachgetragen (Daten bleiben erhalten).', $name, $table));
    }

    private static function metaTable(string $name): ?string
    {
        $table = rex_metainfo_meta_table(rex_metainfo_meta_prefix($name));

        return is_string($table) && '' !== $table ? $table : null;
    }

    /**
     * Metainfo setzt die Property in seiner boot.php; Fallback für frühe Aufrufe (Install/Update).
     */
    private static function ensureMetaTables(): void
    {
        $metainfo = rex_addon::get('metainfo');
        if ($metainfo->hasProperty('metaTables')) {
            return;
        }
        $metainfo->setProperty('metaTables', [
            'art_' => rex::getTable('article'),
            'cat_' => rex::getTable('article'),
            'med_' => rex::getTable('media'),
            'clang_' => rex::getTable('clang'),
        ]);
    }

    private static function logError(string $message): string
    {
        $message = 'dbac: ' . $message;
        rex_logger::logError(E_USER_WARNING, $message, __FILE__, __LINE__);

        return $message;
    }
}
