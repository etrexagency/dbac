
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

// Liegt der aktuelle Zeitpunkt im Zeitfenster? Leere Angaben schränken nicht ein.
// Nicht lesbare Angaben sperren (fail-closed), damit ein Tippfehler nichts freigibt.
if (!function_exists('dbac_is_within_window')) {
    function dbac_is_within_window(?string $publicationDate, ?string $deactivationDate, ?int $now = null): bool
    {
        $now ??= time();

        if (null !== $publicationDate && '' !== trim($publicationDate)) {
            $publication = strtotime($publicationDate);
            if (false === $publication || $now < $publication) {
                return false;
            }
        }
        if (null !== $deactivationDate && '' !== trim($deactivationDate)) {
            $deactivation = strtotime($deactivationDate);
            if (false === $deactivation || $now > $deactivation) {
                return false;
            }
        }

        return true;
    }
}

// Wird zur Laufzeit aus dem generierten Artikel-Cache aufgerufen (siehe registerEP_SLICE_SHOW).
if (!function_exists('dbac_slice_visible')) {
    function dbac_slice_visible(?string $publicationDate, ?string $deactivationDate): bool
    {
        return dbac_is_within_window($publicationDate, $deactivationDate) || dbac_has_backend_session();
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
            $sql = $ep->getParam('sql');
            if (!$sql instanceof rex_sql) {
                return null;
            }

            $prefix = rex::getTablePrefix();
            $input = (string) $sql->getValue($prefix . 'module.input');

            // Nur Module, die beide Felder im Input haben (siehe Codebeispiel in den Einstellungen)
            if (!str_contains($input, 'publication_date') || !str_contains($input, 'deactivation_date')) {
                return null;
            }

            $publicationDate = null;
            $deactivationDate = null;
            for ($i = 1; $i <= 20; ++$i) {
                $decoded = json_decode((string) $sql->getValue($prefix . 'article_slice.value' . $i), true);
                if (!is_array($decoded)) {
                    continue;
                }
                if (!empty($decoded['publication_date']) && is_string($decoded['publication_date'])) {
                    $publicationDate = $decoded['publication_date'];
                }
                if (!empty($decoded['deactivation_date']) && is_string($decoded['deactivation_date'])) {
                    $deactivationDate = $decoded['deactivation_date'];
                }
            }

            if (!$publicationDate && !$deactivationDate) {
                return null;
            }

            $subject = (string) $ep->getSubject();

            // Cache-Generierung: Der Inhalt ist PHP-Code ("require rex_stream::factory(...)") innerhalb von <?php.
            // function_exists: Ist dbac deaktiviert, darf der alte Cache keinen Fatal Error auslösen.
            if (preg_match('/^\s*require rex_stream::factory\(/', $subject)) {
                return "if (!function_exists('dbac_slice_visible') || dbac_slice_visible("
                    . var_export($publicationDate, true) . ', ' . var_export($deactivationDate, true) . ")) {\n"
                    . $subject
                    . "}\n";
            }

            // Sofort ausgewerteter Inhalt
            if (!rex::isBackend()) {
                return dbac_slice_visible($publicationDate, $deactivationDate) ? null : '';
            }

            // Backend-Editor: Hinweise anzeigen, Modul bleibt sichtbar
            $addon = rex_addon::get('dbac');
            $now = time();
            $publicationTimestamp = $publicationDate ? strtotime($publicationDate) : false;
            $deactivationTimestamp = $deactivationDate ? strtotime($deactivationDate) : false;

            $htmlBackend = '';
            if (false !== $publicationTimestamp && $now < $publicationTimestamp) {
                $htmlBackend .= '<div class="alert alert-info">' . rex_escape($addon->i18n('general_modul') . ' ' . $addon->i18n('publication_date')) . ' — <span>' . date('d.m.Y H:i:s', $publicationTimestamp) . '</span></div>';
            }
            if (false !== $deactivationTimestamp && $now > $deactivationTimestamp) {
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
