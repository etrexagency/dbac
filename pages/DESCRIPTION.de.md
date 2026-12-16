# ETX: Date-based Access Controller

## Beschreibung

Mit diesem AddOn kann der Zugriff für Medienpool Dateien, Artikel (Seiten) und Module anhand einer Datumangabe für die Publizierung und Deaktivierung eingeschränkt werden. Der Zugriff für Medienpool Dateien und Artikel (Seiten) kann über die Metainformationen gesteuert werden. Für Module ist dies nicht über Metainformationen möglich, hierfür wird der Code zur Verfügung gestellt, welcher im Input und Output des Developer Addons hinzugefügt werden kann.

### Einschränkung von Medienpool Dateien

Wählt man in den Einstellungen des AddOns Medienpool aus, werden im AddOn **Meta infos** die Felder `med_publication_date` und `med_deactivation_date` unter der Kategorie **Medien** erstellt. Mittels dem Extension Points `MEDIA_MANAGER_BEFORE_SEND` wird beim Aufrufen der Datei geprüft, ob man auf die Datei zugreifen darf oder nicht. Falls nicht, kann die Datei im Frontend nicht aufgerufen werden und ein 404 wird geworfen.

> **Wichtig: Geprüft werden nur Media-Manager-URLs.** Die Prüfung läuft im Extension Point `MEDIA_MANAGER_BEFORE_SEND`, also nur für Dateien, die über den Media Manager ausgeliefert werden (z. B. `/media/<typ>/<datei>` mit Mediatyp oder `index.php?rex_media_type=…&rex_media_file=…`). **Direkte Aufrufe von `/media/<datei>` liefert der Webserver aus, sie werden NICHT geprüft.** Eine gesperrte Datei bleibt auf diesem Weg erreichbar. Gesperrte Dateien nur über Media-Manager-URLs verlinken und bei Bedarf den direkten Zugriff auf `/media/` im Webserver sperren.

Details zur Medien-Prüfung:

- Media-Manager-URLs werden im Frontend **und** im Backend geprüft (`/redaxo/index.php?rex_media_type=…&rex_media_file=…` funktioniert auch ohne Login).
- Angemeldete Backend-Benutzer können gesperrte Dateien weiterhin öffnen (Vorschau); diese Antworten werden mit `Cache-Control: private, no-store` gesendet.
- Dateien mit Deaktivierungsdatum werden mit `Cache-Control: private, no-cache` statt mit `public, max-age=31536000, immutable` des Media Managers ausgeliefert. Browser und Proxys müssen nachfragen, die Datei kommt nach dem Deaktivierungsdatum also nicht mehr aus Caches. Kopien, die mit älteren dbac-Versionen zwischengespeichert wurden, können bis zu ihrem Ablauf bestehen bleiben.
- Ein gesetztes, aber nicht lesbares Datum sperrt den Zugriff (fail-closed).

### Einschränkung von Artikel (Seiten)

Wählt man in den Einstellungen des AddOns **Artikel (Seiten)** aus, werden die Metainformationsfelder `art_publication_date` und `art_deactivation_date` unter der Kategorie **Artikel** erstellt. Mittels dem Extension Points `ART_INIT` wird beim Aufrufen der Datei geprüft, ob man auf den Artikel zugreifen darf oder nicht. Falls nicht, kann die Seite für abgemeldete Benutzer nicht aufgerufen werden und ein 404 wird geworfen.

### Einschränkung von Modulen

In den Einstellungen befindet sich Beispiel Code für den Input (benötigt Developer AddOn) zum kopieren um die Zugriffseinschränkung für Module zu implementieren.

Ob ein Modul eingeschränkt wird, entscheiden allein die **gespeicherten Slice-Werte**: dbac durchsucht die 20 Werte (`REX_VALUE[1]`–`REX_VALUE[20]`) jedes Slices, dekodiert JSON-Werte (z. B. von MForm) und verwendet die Schlüssel `publication_date` und `deactivation_date` der obersten Ebene. Wo der Modulcode liegt, spielt keine Rolle: Klassische Module mit den Feldern im DB-Input funktionieren genauso wie Module, deren Code aus Dateien kommt (z. B. etx_builder). Akzeptiert werden die flatpickr-Formate (`2026-12-15 12:00`, `15.12.2026 12:00`) und alles, was `strtotime()` versteht. Ein leeres oder nicht lesbares Moduldatum gilt als nicht gesetzt (ein Tippfehler versteckt das Modul nicht). Hinweis: Jedes Modul, das diese Schlüssel speichert, wird eingeschränkt; sie sollten also nicht für andere Zwecke verwendet werden. Bei Angabe von Publizierungs- oder Deaktivierungsdatum im Modul wird dies im Editiermodus angezeigt, im Frontend zeigt es die Tags nicht an (im Gegensatz zur Einschränkung von Artikel).

REDAXO legt den generierten Artikelinhalt in einem Cache ab. dbac schreibt deshalb eine Prüfung in diesen Cache, die bei jedem Aufruf läuft. So greifen Publizierung und Deaktivierung zum richtigen Zeitpunkt, egal wer den Cache erzeugt hat. Beim Ändern der Einstellung *Module* sowie bei Installation, Update und Deinstallation werden die generierten Artikelinhalte gelöscht und neu erzeugt.

## Anlegen der Metainfo-Felder

Die Felder werden **nur beim Speichern der Einstellungen** angelegt bzw. entfernt, zusätzlich bei der Installation und beim Update über den Installer. Nicht mehr bei jedem Request.

- Ist ein Feld in `rex_metainfo_field` eingetragen, wird nichts geändert (der Typ wird nicht geprüft).
- Existiert die Spalte in `rex_media` / `rex_article` bereits, fehlt aber der Eintrag in `rex_metainfo_field` (z. B. nach einer DB-Kopie oder manuellem Löschen), wird der Eintrag nachgetragen. Spalte und Daten bleiben erhalten.
- Sonst wird das Feld mit `rex_metainfo_add_field()` angelegt. Fehler stehen im System-Log (**System › Logdateien**) und werden in den Einstellungen angezeigt.
- Beim Abwählen eines Bereichs werden dessen Felder mit `rex_metainfo_delete_field()` entfernt (dabei werden Spalte und Daten gelöscht). Spalten ohne Eintrag in `rex_metainfo_field` bleiben unangetastet.

Fehlen unter **Meta Infos** Felder, genügt es, die dbac-Einstellungen erneut zu speichern.

## Zusammenspiel mit MediaPlace

**Symptom:** Mit [MediaPlace](https://github.com/FriendsOfREDAXO/mediaplace) (ersetzt den Medienpool) erscheinen `med_publication_date` und `med_deactivation_date` im Metainfo-Overlay ohne Kalender (reine Textfelder). In den Artikel-Metainfos funktioniert der Kalender.

**Ursache** (nicht in dbac):

- MediaPlace lädt das Metainfo-Formular per AJAX ins Overlay (`innerHTML`) und löst danach kein `rex:ready` aus.
- `flatpickr_init.js` (AddOn flatpickr 2.2.x) läuft nur einmal pro Seite (globale Sperre `window.__flatpickrInitRan`). Auch ein späteres `rex:ready` würde neue Felder nicht mehr erfassen.

**Übergangslösung in dbac:** Sind MediaPlace und flatpickr verfügbar und ist *Medienpool* in den Einstellungen aktiv, bindet dbac im Backend `assets/js/flatpickr-dynamic.js` inline ein (`OUTPUT_FILTER`, mit `rex_response::getNonce()`, vor `</body>`). Ein `MutationObserver` beobachtet `document.body`. Kommt eines der dbac-Felder uninitialisiert dazu, wird pro Frame einmal `window.__flatpickrInitRan = false` gesetzt und der `rex:ready`-Handler von flatpickr erneut aufgerufen (gefunden über `jQuery._data(document, 'events')['rex:ready']`, erkennbar am Text `__flatpickrInitRan`). flatpickr überspringt bereits initialisierte Felder selbst.

- *Stolperstein:* flatpickr legt pro Feld ein sichtbares Ersatzfeld (`altInput`) mit denselben Klassen an. Ohne Schutz initialisiert der erneute Aufruf auch diese Ersatzfelder → Endlosschleife (im Test über 200 Kalender). Deshalb markiert das Script `altInput`s vor jedem Aufruf mit `data-flatpickr-initialized="1"` und ignoriert sie.
- Nur die dbac-Felder lösen den erneuten Aufruf aus. flatpickr initialisiert dann *alle* noch offenen Datumsfelder der Seite, genau wie bei einem `rex:ready`.
- Ist schon eine allgemeine Variante aktiv (z. B. im project-AddOn), die `window.__flatpickrDynamicBound = true` setzt, tut das dbac-Script nichts. dbac setzt das Flag selbst nicht, damit es eine später geladene allgemeine Variante nie unterdrückt.

**Allgemeine Variante für weitere Felder (Beispiel für das AddOn `project`):** `assets/js/flatpickr-dynamic.js` nach `project/assets/` kopieren, als Auslöser den Selektor `.flatpickr, .a11y_datetime, .flatpickr_range, .a11y_datetime_range` verwenden und am Anfang ergänzen:

```js
if (window.__flatpickrDynamicBound) { return; }
window.__flatpickrDynamicBound = true;
```

Einbinden in `project/boot.php`:

```php
// Übergangslösung: flatpickr auch für nachträglich eingefügte Felder (Metainfo-Overlay von MediaPlace).
// Entfernen, sobald flatpickr bzw. MediaPlace es selbst lösen.
if (rex::isBackend() && rex::getUser() && rex_addon::get('flatpickr')->isAvailable()) {
    rex_extension::register('OUTPUT_FILTER', static function (rex_extension_point $ep) {
        $script = rex_file::get(rex_addon::get('project')->getPath('assets/flatpickr-dynamic.js'));
        if (!$script || !str_contains($ep->getSubject(), '</body>')) {
            return null;
        }
        return str_replace('</body>', '<script nonce="' . rex_response::getNonce() . '">' . $script . '</script></body>', $ep->getSubject());
    });
}
```

dbac registriert sein Script mit `rex_extension::LATE`, es steht also nach dem project-Script und überspringt sich. Ohne Flag laufen beide; das ist unschädlich (der zweite Lauf findet keine offenen Felder mehr).

**Wann kann sie entfernt werden?** Sobald flatpickr die globale Sperre `window.__flatpickrInitRan` nicht mehr hat (die Prüfung pro Feld über `_flatpickr` / `data-flatpickr-initialized` genügt) **und** MediaPlace nach dem Einfügen des Metainfo-Formulars `rex:ready` auf dem Container auslöst. Ist nur MediaPlace behoben, verhindert die flatpickr-Sperre weiterhin die Initialisierung; ist nur flatpickr behoben, löst MediaPlace weiterhin nichts aus. dbac entfernt sein Script dann in einer späteren Version.

## Voraussetzungen

Entwickelt auf:

- Redaxo Version: 5.15.0

Zugriffseinschränkung auf Medienpool und Artikel (Seiten) Ebene:

- mediapool (Redaxo Standard) >= 2.6.0 für den Medienpool
- metainfo (Redaxo Standard) >= 2.6.0 für die Erfassung der Felder für "Publikationsdatum" und "Deaktivierungsdatum"
- [flatpickr](https://github.com/FriendsOfREDAXO/flatpickr) >= 1.1.0 für die visuelle Datumauswahl bei der Angabe des Datums (siehe *Zusammenspiel mit MediaPlace*)

Zugriffseinschränkung auf Modul Ebene (Code Vorlage):

- [blOecks](https://github.com/FriendsOfREDAXO/bloecks) >= 4.0.0 für Modul Code-Injektion in Editiermodus
