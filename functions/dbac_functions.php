
<?php

// Funktion fürs Prüfen ob ein Metainfo Feld existiert oder nicht.
// @deprecated Wird von dbac nicht mehr verwendet (siehe dbac_metainfo); bleibt für Kompatibilität.
if (!function_exists('metainfoFieldExists')) {
    function metainfoFieldExists(string $name, ?string $type = null): bool
    {
        $sql = rex_sql::factory();
        $query = 'SELECT f.id FROM ' . $sql->escapeIdentifier(rex::getTable('metainfo_field')) . ' f'
            . ' LEFT JOIN ' . $sql->escapeIdentifier(rex::getTable('metainfo_type')) . ' t ON f.type_id = t.id'
            . ' WHERE f.name = :name';
        $params = ['name' => $name];
        if (null !== $type) {
            $query .= ' AND t.label = :type';
            $params['type'] = $type;
        }

        return [] !== $sql->getArray($query . ' LIMIT 1', $params);
    }
}

// Prüft, ob eine Backend-Sitzung besteht (Vorschau für Redakteure).
if (!function_exists('dbac_has_backend_session')) {
    function dbac_has_backend_session(): bool
    {
        if (rex::isBackend()) {
            return null !== rex::getUser();
        }

        return rex_backend_login::hasSession();
    }
}

// Wandelt eine Datumsangabe in einen Zeitstempel um. Leer oder nicht lesbar → null.
// Akzeptiert die flatpickr-Formate "2026-12-15 12:00" und "15.12.2026 12:00" (jeweils mit/ohne Sekunden
// bzw. ohne Uhrzeit), sonst alles, was strtotime() versteht.
if (!function_exists('dbac_parse_date')) {
    function dbac_parse_date(mixed $value): ?int
    {
        if (!is_string($value) || '' === ($value = trim($value))) {
            return null;
        }

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'd.m.Y H:i:s', 'd.m.Y H:i', 'd.m.y H:i', '!Y-m-d', '!d.m.Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            // Rückformatieren: nur exakte Treffer (verhindert z. B. "26" als Jahr 0026 bei d.m.Y oder 31.13. → 31.01.)
            if (false !== $date && $date->format(ltrim($format, '!')) === $value) {
                return $date->getTimestamp();
            }
        }

        $timestamp = strtotime($value);

        return false === $timestamp ? null : $timestamp;
    }
}

// Liegt der Zeitpunkt im Zeitfenster? null = nicht gesetzt, schränkt nicht ein.
if (!function_exists('dbac_is_within_timestamps')) {
    function dbac_is_within_timestamps(?int $publication, ?int $deactivation, ?int $now = null): bool
    {
        $now ??= time();

        return (null === $publication || $now >= $publication)
            && (null === $deactivation || $now <= $deactivation);
    }
}

// Zeitfenster für Medien und Artikel. Leere Angaben schränken nicht ein.
// Gesetzte, aber nicht lesbare Angaben sperren (fail-closed).
if (!function_exists('dbac_is_within_window')) {
    function dbac_is_within_window(?string $publicationDate, ?string $deactivationDate, ?int $now = null): bool
    {
        $publication = dbac_parse_date($publicationDate);
        $deactivation = dbac_parse_date($deactivationDate);

        if ((null === $publication && null !== $publicationDate && '' !== trim($publicationDate))
            || (null === $deactivation && null !== $deactivationDate && '' !== trim($deactivationDate))) {
            return false;
        }

        return dbac_is_within_timestamps($publication, $deactivation, $now);
    }
}

// Module: wird zur Laufzeit aus dem generierten Artikel-Cache aufgerufen (siehe registerEP_SLICE_SHOW).
// Erwartet bereits geparste Zeitstempel; nicht lesbare Angaben sind dort schon als "nicht gesetzt" behandelt.
if (!function_exists('dbac_slice_visible')) {
    function dbac_slice_visible(?int $publication, ?int $deactivation): bool
    {
        return dbac_is_within_timestamps($publication, $deactivation) || dbac_has_backend_session();
    }
}

// Löscht die generierten Artikelinhalte, damit sie mit der aktuellen Modul-Prüfung neu erzeugt werden.
if (!function_exists('dbac_clear_article_content_cache')) {
    function dbac_clear_article_content_cache(): void
    {
        foreach (glob(rex_path::addonCache('structure', '*.content')) ?: [] as $file) {
            rex_file::delete($file);
        }
    }
}

if (!function_exists('registerEP_MEDIA_MANAGER_BEFORE_SEND')) {
    /**
     * Prüft Auslieferungen über den Media Manager, im Frontend UND im Backend
     * (index.php?rex_media_type=…&rex_media_file=… funktioniert auch unter /redaxo/ ohne Login).
     * Direkte Aufrufe von /media/<datei> laufen nicht über PHP und werden nicht geprüft.
     */
    function registerEP_MEDIA_MANAGER_BEFORE_SEND(): void
    {
        rex_extension::register('MEDIA_MANAGER_BEFORE_SEND', static function (rex_extension_point $ep) {
            $mediaManager = $ep->getSubject();
            $filename = $mediaManager->getMedia()->getMediaFilename();
            $rexMedia = rex_media::get($filename);

            if (!$rexMedia) {
                // Im Frontend wie bisher 404, im Backend nicht eingreifen (keine Datumsangaben bekannt).
                if (rex::isFrontend()) {
                    dbac_send_media_not_found();
                }
                return;
            }

            $publicationDate = (string) $rexMedia->getValue('med_publication_date');
            $deactivationDate = (string) $rexMedia->getValue('med_deactivation_date');
            if ('' === $publicationDate && '' === $deactivationDate) {
                return;
            }

            $accessAllowed = dbac_is_within_window($publicationDate, $deactivationDate);

            if (!$accessAllowed) {
                if (!dbac_has_backend_session()) {
                    dbac_send_media_not_found();
                }
                // Vorschau für Redakteure: nirgends zwischenspeichern.
                dbac_prevent_media_caching('private, no-store, max-age=0');
                return;
            }

            // Erlaubt, aber mit Deaktivierungsdatum: Caches müssen jedes Mal nachfragen,
            // sonst bleibt die Datei nach dem Deaktivierungsdatum erreichbar.
            if ('' !== $deactivationDate) {
                dbac_prevent_media_caching('private, no-cache, max-age=0, must-revalidate');
            }
        });
    }
}

if (!function_exists('dbac_prevent_media_caching')) {
    function dbac_prevent_media_caching(string $cacheControl): void
    {
        // Ohne "buster" sendet der Media Manager kein "public, max-age=31536000, immutable".
        unset($_GET['buster'], $_REQUEST['buster']);
        rex_response::sendCacheControl($cacheControl);
    }
}

if (!function_exists('dbac_send_media_not_found')) {
    /** @return never */
    function dbac_send_media_not_found(): void
    {
        rex_response::cleanOutputBuffers();
        rex_response::setStatus(rex_response::HTTP_NOT_FOUND);
        rex_response::sendCacheControl('no-store, max-age=0');
        http_response_code(404);
        exit;
    }
}

if (!function_exists('dbac_slice_values')) {
    /**
     * Die 20 Werte (value1–value20) des Slices aus dem SLICE_SHOW-Aufruf.
     * Bevorzugt aus dem sql-Parameter (enthält die Zeile des gerade ausgegebenen Slices, auch bei der
     * Cache-Generierung für andere Sprachen), sonst über rex_article_slice.
     *
     * @return list<mixed>|null
     */
    function dbac_slice_values(rex_extension_point $ep): ?array
    {
        $sql = $ep->getParam('sql');
        if ($sql instanceof rex_sql) {
            $column = rex::getTablePrefix() . 'article_slice.value';
            if ($sql->hasValue($column . '1')) {
                $values = [];
                for ($i = 1; $i <= 20; ++$i) {
                    $values[] = $sql->getValue($column . $i);
                }
                return $values;
            }
        }

        $sliceId = (int) $ep->getParam('slice_id');
        if ($sliceId <= 0) {
            return null;
        }
        $clang = $ep->getParam('clang');
        $slice = rex_article_slice::getArticleSliceById($sliceId, null !== $clang ? (int) $clang : false);
        if (!$slice) {
            return null;
        }

        $values = [];
        for ($i = 1; $i <= 20; ++$i) {
            $values[] = $slice->getValue($i);
        }
        return $values;
    }
}

if (!function_exists('registerEP_SLICE_SHOW')) {
    /**
     * Module mit publication_date/deactivation_date.
     *
     * Im Frontend wird der Artikelinhalt einmal generiert und als Cache-Datei abgelegt; SLICE_SHOW läuft nur
     * dabei. Deshalb wird in diesem Fall nicht sofort entschieden, sondern eine Prüfung in den generierten
     * PHP-Code geschrieben, die bei jedem Aufruf läuft. Nur wenn der Inhalt sofort ausgewertet wird
     * (Backend-Editor, getSlice) wird direkt entschieden.
     */
    function registerEP_SLICE_SHOW(): void
    {
        rex_extension::register('SLICE_SHOW', static function (rex_extension_point $ep) {
            // Entscheidend sind allein die gespeicherten Slice-Werte, nicht der Modul-Code
            // (der kann z. B. bei etx_builder aus Dateien kommen).
            $values = dbac_slice_values($ep);
            if (null === $values) {
                return null;
            }

            $publicationDate = null;
            $deactivationDate = null;
            foreach ($values as $value) {
                if (!is_string($value) || '' === $value) {
                    continue;
                }
                $decoded = json_decode($value, true);
                if (!is_array($decoded)) {
                    continue;
                }
                if (isset($decoded['publication_date']) && is_string($decoded['publication_date']) && '' !== trim($decoded['publication_date'])) {
                    $publicationDate = $decoded['publication_date'];
                }
                if (isset($decoded['deactivation_date']) && is_string($decoded['deactivation_date']) && '' !== trim($decoded['deactivation_date'])) {
                    $deactivationDate = $decoded['deactivation_date'];
                }
            }

            // Nicht lesbare Angaben gelten bei Modulen als nicht gesetzt (keine Sperre wegen Tippfehler).
            $publicationTimestamp = dbac_parse_date($publicationDate);
            $deactivationTimestamp = dbac_parse_date($deactivationDate);
            if (null === $publicationTimestamp && null === $deactivationTimestamp) {
                return null;
            }

            $subject = (string) $ep->getSubject();

            // Cache-Generierung: Der Inhalt ist PHP-Code ("require rex_stream::factory(...)") innerhalb von <?php.
            // function_exists: Ist dbac deaktiviert, darf der alte Cache keinen Fatal Error auslösen.
            if (preg_match('/^\s*require rex_stream::factory\(/', $subject)) {
                return "if (!function_exists('dbac_slice_visible') || dbac_slice_visible("
                    . var_export($publicationTimestamp, true) . ', ' . var_export($deactivationTimestamp, true) . ")) {\n"
                    . $subject
                    . "}\n";
            }

            // Sofort ausgewerteter Inhalt
            if (!rex::isBackend()) {
                return dbac_slice_visible($publicationTimestamp, $deactivationTimestamp) ? null : '';
            }

            // Backend-Editor: Hinweise anzeigen, Modul bleibt sichtbar
            $addon = rex_addon::get('dbac');
            $now = time();

            $htmlBackend = '';
            if (null !== $publicationTimestamp && $now < $publicationTimestamp) {
                $htmlBackend .= '<div class="alert alert-info">' . rex_escape($addon->i18n('general_modul') . ' ' . $addon->i18n('publication_date')) . ' — <span>' . date('d.m.Y H:i:s', $publicationTimestamp) . '</span></div>';
            }
            if (null !== $deactivationTimestamp && $now > $deactivationTimestamp) {
                $htmlBackend .= '<div class="alert alert-danger">' . rex_escape($addon->i18n('general_modul') . ' ' . $addon->i18n('deactivation_date')) . ' — <span>' . date('d.m.Y H:i:s', $deactivationTimestamp) . '</span></div>';
            }
            if ('' === $htmlBackend) {
                return null;
            }

            // Hinweis direkt nach dem Start von panel-body einfügen
            return preg_replace('/(<div class="panel-body">)/i', '$1' . str_replace(['\\', '$'], ['\\\\', '\\$'], $htmlBackend), $subject, 1);
        });
    }
}

if (!function_exists('registerEP_ART_INIT')) {
    function registerEP_ART_INIT(): void
    {
        rex_extension::register('ART_INIT', function (rex_extension_point $ep) {
            $addon = rex_addon::get(addon: 'dbac');
            $showError = false;
            // Publikationsdatum
            $publication_date = (rex_article::getCurrent()->getValue("art_publication_date")) ? rex_article::getCurrent()->getValue("art_publication_date") : null;
            // Deaktivierungsdatum
            $deactivation_date = (rex_article::getCurrent()->getValue("art_deactivation_date")) ? rex_article::getCurrent()->getValue("art_deactivation_date") : null;
            // Wenn das Publication / Deactivation Date gesetzt ist, wandle es in einen Timestamp um
            $publication_timestamp = $publication_date ? strtotime($publication_date) : null;
            $deactivation_timestamp = $deactivation_date ? strtotime($deactivation_date) : null;

            // Ausserhalb des Zeitfensters oder nicht lesbares Datum (fail-closed): nur mit Backend-Sitzung sichtbar
            if (($publication_date || $deactivation_date)
                && !dbac_is_within_window($publication_date, $deactivation_date)
                && !rex_backend_login::hasSession()) {
                rex_response::sendRedirect(rex_getUrl(rex_article::getNotfoundArticleId()));
            }

            // Aktueller Zeitstempel
            $current_timestamp = time();
            // Beide Daten sind gesetzt
            if ($publication_date || $deactivation_date) {
                echo "<div class='dbac_tags'>";
            }
            if ($publication_date && $deactivation_date) {

                // Sinnvolles Zeitfenster prüfen
                if ($publication_timestamp < $deactivation_timestamp) {

                    // Jetziges Datum liegt in Zeitfenster
                    if ($current_timestamp > $publication_timestamp && $deactivation_timestamp > $current_timestamp) {
                        // Nichts unternehmen
                    } else {
                        // Jetziges Datum liegt ausserhalb Zeitfenster
                        if (rex_backend_login::hasSession()) {
                            // Artikel anzeigen mit Hinweis auf zukünftige Veröffentlichung
                            $date = date('d.m.Y H:i:s', $publication_timestamp);
                            echo "<p class='dbac_unpublished-tag'>" . $addon->i18n('general_site') . " " . $addon->i18n('publication_date') . " — <span>" . $date . "</span></p>";
                            $date = date('d.m.Y H:i:s', $deactivation_timestamp);
                            echo "<p class='dbac_deactivated-tag'>" . $addon->i18n('general_site') . " " . $addon->i18n('deactivation_date') . " — <span>" . $date . "</span></p>";
                        } else {
                            $showError = true;
                        }
                    }
                    // Jetziges Datum liegt ausserhalb vom Zeitfenster
                } else {
                    // Zeitfenster ist nicht sinnvoll
                    if (rex_backend_login::hasSession()) {
                        // Artikel anzeigen mit Hinweis auf zukünftige Veröffentlichung
                        $date = date('d.m.Y H:i:s', $publication_timestamp);
                        echo "<p class='dbac_unpublished-tag'>" . $addon->i18n('general_site') . " " . $addon->i18n('publication_date') . " — <span>" . $date . "</span></p>";
                        $date = date('d.m.Y H:i:s', $deactivation_timestamp);
                        echo "<p class='dbac_deactivated-tag'>" . $addon->i18n('general_site') . " " . $addon->i18n('deactivation_date') . " — <span>" . $date . "</span></p>";
                    } else {
                        $showError = true;
                    }
                }
            } else if ($publication_date) {
                // Wenn Veröffentlichkeitsdatum gesetzt ist...

                // Veröffentlichungsdatum liegt in die Zukunft und Benutzer ist nicht eingeloggt
                if ($publication_timestamp > $current_timestamp && !rex_backend_login::hasSession()) {
                    $showError = true;

                    // Veröffentlichungsdatum in der Zukunft und Benutzer ist eingeloggt
                } else if ($publication_timestamp > $current_timestamp && rex_backend_login::hasSession()) {
                    // Artikel anzeigen mit Hinweis auf zukünftige Veröffentlichung
                    $date = date('d.m.Y H:i:s', $publication_timestamp);
                    echo "<p class='dbac_unpublished-tag'>" . $addon->i18n('general_site') . " " . $addon->i18n('publication_date') . " — <span>" . $date . "</span></p>";


                    // Veröffentlichungsdatum ist in der Vergangenheit oder Gegenwart
                } else {
                    // Nichts unternehmen

                }
            } else if ($deactivation_date) {
                // Wenn Deaktivierungsdatum gesetzt ist...

                // Deaktivierungsdatum liegt in die Zukunft und Benutzer ist nicht eingeloggt
                if ($deactivation_timestamp < $current_timestamp && !rex_backend_login::hasSession()) {
                    $showError = true;

                    // Deaktivierungsdatum in der Zukunft und Benutzer ist eingeloggt
                } else if ($deactivation_timestamp < $current_timestamp && rex_backend_login::hasSession()) {
                    // Artikel anzeigen mit Hinweis auf vergangene Veröffentlichung
                    $date = date('d.m.Y H:i:s', $deactivation_timestamp);
                    echo "<p class='dbac_deactivated-tag'>" . $addon->i18n('general_site') . " " . $addon->i18n('deactivation_date') . " — <span>" . $date . "</span></p>";

                    // Deaktivierungsdatum ist in der Zukunft oder Gegenwart
                } else {
                    // Nichts unternehmen
                }
            } else {
                // Wenn kein Veröffentlichungsdatum oder Deaktivierungsdatum gesetzt ist

                // Nichts unternehmen
            }


            if ($publication_date || $deactivation_date) {
                echo "</div>";
            }

            if ($showError) {
                // zu 404 Seite weiterleiten
                rex_response::sendRedirect(rex_getUrl(rex_article::getNotfoundArticleId()));
            }
        });
    }
}
