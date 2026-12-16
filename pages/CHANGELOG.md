# Changelog

## Versionen

### 1.2.0

**Sicherheitsupdate – Aktualisierung empfohlen.**

- Module: Die Sichtbarkeit wurde nur beim Generieren des Artikel-Caches entschieden. Rief eine angemeldete Person die Seite zuerst auf, war das Modul danach für alle sichtbar, auch vor dem Publizierungs- bzw. nach dem Deaktivierungsdatum. Jetzt steckt eine Prüfung im Cache, die bei jedem Aufruf läuft. Module in weiteren Sprachen werden jetzt ebenfalls geschützt.
- Medien: Media-Manager-URLs unter `/redaxo/index.php?rex_media_type=…` wurden nicht geprüft (ohne Login erreichbar). Die Prüfung läuft jetzt auch im Backend; angemeldete Backend-Benutzer behalten die Vorschau.
- Medien: Dateien mit Deaktivierungsdatum werden nicht mehr mit `public, max-age=31536000, immutable` ausgeliefert, sondern mit `private, no-cache`; die Vorschau gesperrter Dateien mit `private, no-store`.
- Module: Erkennung allein über die gespeicherten Slice-Werte `publication_date`/`deactivation_date`, nicht mehr über den Modul-Input. Damit funktionieren auch Module, deren Code aus Dateien kommt (z. B. etx_builder); keine zusätzliche DB-Abfrage pro Slice mehr, keine Warnings bei fehlenden Schlüsseln oder Nicht-JSON-Werten
- Datumsangaben in den flatpickr-Formaten `2026-12-15 12:00` und `15.12.2026 12:00` werden zuverlässig gelesen
- Nicht lesbare Datumsangaben: Bei Medien und Artikeln sperren sie (fail-closed), bei Modulen gelten sie als nicht gesetzt
- Frontend-Hinweise (`.dbac_tags`) liegen mit höchstem z-index über allen Seitenelementen und blockieren mit `pointer-events: none` keine Klicks
- Generierte Artikelinhalte werden bei Update, Installation, Deinstallation und beim Ändern der Einstellung *Module* gelöscht.

### 1.1.11

- Metainfo-Felder werden nur noch beim Speichern der Einstellungen sowie in `install.php`/`update.php` angelegt bzw. entfernt, nicht mehr bei jedem Request in `boot.php`
- Neue Klasse `dbac_metainfo` mit `ensureField()`: bestehende Einträge bleiben unverändert (Typ keine Bedingung), verwaiste Spalten (Spalte da, Eintrag in `rex_metainfo_field` fehlt) werden ohne Datenverlust nachgetragen
- Rückgaben von `rex_metainfo_add_field()`/`rex_metainfo_delete_field()` werden geprüft; Fehler stehen im System-Log und werden in den Einstellungen angezeigt
- Typ-IDs (`text`, `legend`) werden per Label ermittelt statt hart codiert; alle SQL-Abfragen verwenden `rex::getTable()`
- Übergangslösung: Kalender für die dbac-Datumsfelder im Metainfo-Overlay von MediaPlace (`assets/js/flatpickr-dynamic.js`)
- Doku: Media-Teil gilt nur für Media-Manager-URLs, direkte Aufrufe von `/media/<datei>` werden nicht geprüft; Abschnitt „Zusammenspiel mit MediaPlace“

### 1.1.10

- Removed metainfo callback

### 1.1.9

- Package Dependency Bug behoben (@artofproduction)

### 1.1.4 - 1.1.8

Kleine Bugs gefixt

### 1.1.3

Übersetzungen Bug gefixxt, de_de und en_gb funktionieren einwandfrei

### 1.1.2

Übersetzungen hinzugefügt

### 1.1.1

Unnötig hohe Voraussetzungen heruntergesetzt und Markdown Dateien angepasst

### 1.1.0

Ermöglicht das Hinzufügen und Entfernen der Metainfo-Felder bei Medienpool und Artikel (Seiten) durch die Einstellungen. Falls eines der beiden Einstellungen aktiv ist, wird der Zugriff beim Aufrufen geprüft. Zusätzlich findet sich in den Einstellungen ein Codebeispiel, mit welchem die Zugriffseinschränkung für Module ermöglicht wird. Zugriffsbeschränkte Seiten sowie Module sind für den angemeldeten Benutzer ersichtlich und gekennzeichnet.

### 1.0.0

Schränkt Medienpool Zugriff durch Deaktivierungsdatum ein. Das Metainfo-Feld muss selbstständig hinzugefügt werden.

---

### Semantische Versionisierung (MAJOR.MINOR.PATCH)

- MAJOR wird erhöht, wenn grundlegende API-Änderungen vorgenommen werden.
- MINOR wird erhöht, wenn eine neue Funktionen hinzugefügt wird, ohne die bestehende API (exportierte Funktionen) oder Funktionen zu beeinträchtigen, d. h. wenn es sich um eine nicht bahnbrechende Änderung handelt.
- PATCH wird erhöht, wenn eine rückwärtskompatible Fehlerbehebungen vorgenommen wird. Eine Patch-Änderung sollte keine Änderungen an der API beinhalten.
