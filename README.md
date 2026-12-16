# ETX: Date-based Access Controller

## Description

This add-on allows you to restrict access to media pool files, articles (pages), and modules based on a date specified for publication and deactivation. Access to media pool files and articles (pages) can be controlled via meta information. For modules, this is not possible via meta information. For this purpose, code is provided that can be added to the input and output of the developer add-on.

### Restriction of media pool files

If you select Media Pool in the add-on settings, the fields `med_publication_date` and `med_deactivation_date` are created in the add-on **Meta info** under the category **Media**. Using the extension point `MEDIA_MANAGER_BEFORE_SEND`, the system checks whether you are authorized to access the file when you call it up. If not, the file cannot be accessed in the frontend and a 404 error is thrown.

> **Important: only Media Manager URLs are checked.** The check runs in `MEDIA_MANAGER_BEFORE_SEND`, i.e. only for files delivered through the Media Manager (e.g. `/media/<type>/<file>` with a media type, or `index.php?rex_media_type=…&rex_media_file=…`). **Direct requests to `/media/<file>` are served by the web server and are NOT checked** – a restricted file stays reachable that way. Link restricted files only via Media Manager URLs and, if necessary, block direct access to `/media/` on the web server.

Details of the media check:

- Media Manager URLs are checked in the frontend **and** in the backend (`/redaxo/index.php?rex_media_type=…&rex_media_file=…` works without login as well).
- Logged-in backend users can still open restricted files (preview); these responses are sent with `Cache-Control: private, no-store`.
- Files with a deactivation date are sent with `Cache-Control: private, no-cache` instead of the Media Manager's `public, max-age=31536000, immutable`. Browsers and proxies must revalidate, so the file is no longer delivered from caches after the deactivation date. Copies cached by older versions of dbac may persist until they expire.
- A date that is set but cannot be parsed blocks access (fail-closed).

### Restriction of articles (pages)

If you select **Articles (pages)** in the add-on settings, the meta information fields `art_publication_date` and `art_deactivation_date` are created under the **Articles** category. When the file is called up, the extension point `ART_INIT` checks whether the article can be accessed or not. If not, the page cannot be accessed by logged-out users and a 404 error is thrown.

### Restriction of modules

The settings contain sample code for the input (requires Developer AddOn) to copy in order to implement access restrictions for modules.

A module is restricted based on its **stored slice values** only: dbac looks at the 20 values (`REX_VALUE[1]`–`REX_VALUE[20]`) of each slice, decodes JSON values (e.g. from MForm) and uses the top-level keys `publication_date` and `deactivation_date`. Where the module code lives does not matter – classic modules with the fields in the database input work the same as modules whose code comes from files (e.g. etx_builder). Accepted formats are those of flatpickr (`2026-12-15 12:00`, `15.12.2026 12:00`) and anything `strtotime()` understands. An empty or unreadable module date is treated as not set (a typo does not hide the module). Note: any module that stores these keys is restricted, so do not use them for other purposes. If a publication or deactivation date is specified in the module, this is displayed in edit mode, but the tags are not displayed in the frontend (compared to restriction of articles).

REDAXO caches the generated article content. dbac therefore writes a check into this cache that runs on every request, so publication and deactivation take effect at the right time regardless of who generated the cache. When the *Modules* setting is changed, and on install, update and uninstall, the generated article content is deleted and regenerated.

## Creation of the meta info fields

The fields are created or removed **only when the add-on settings are saved**, and additionally during installation and updates via the installer – no longer on every request.

- If a field is already registered in `rex_metainfo_field`, nothing is changed (its type is not checked).
- If the column already exists in `rex_media` / `rex_article` but the entry in `rex_metainfo_field` is missing (e.g. after a database copy or manual deletion), the entry is added again. The column and its data are kept.
- Otherwise the field is created with `rex_metainfo_add_field()`. Errors are written to the system log (**System › Log files**) and shown in the settings.
- When an area is deselected, its fields are removed with `rex_metainfo_delete_field()` (this deletes the column and its data). Columns without an entry in `rex_metainfo_field` are left untouched.

If fields are missing under **Meta infos**, simply save the dbac settings again.

## Working with MediaPlace

**Symptom:** With [MediaPlace](https://github.com/FriendsOfREDAXO/mediaplace) (replaces the media pool), `med_publication_date` and `med_deactivation_date` appear in the meta info overlay without a date picker (plain text fields). In the article meta infos the date picker works.

**Cause** (not in dbac):

- MediaPlace loads the meta info form via AJAX into the overlay (`innerHTML`) and does not trigger `rex:ready` afterwards.
- `flatpickr_init.js` (add-on flatpickr 2.2.x) runs only once per page (global lock `window.__flatpickrInitRan`). Even a later `rex:ready` would not pick up new fields.

**Workaround shipped with dbac:** If MediaPlace and flatpickr are available and *Media pool* is active in the settings, dbac adds `assets/js/flatpickr-dynamic.js` inline to the backend (`OUTPUT_FILTER`, with `rex_response::getNonce()`, before `</body>`). A `MutationObserver` watches `document.body`. When one of the dbac fields is added without being initialised, it resets `window.__flatpickrInitRan` once per frame and calls flatpickr's `rex:ready` handler again (found via `jQuery._data(document, 'events')['rex:ready']`, recognised by the text `__flatpickrInitRan`). flatpickr skips fields that are already initialised.

- *Pitfall:* flatpickr creates a visible replacement field (`altInput`) with the same classes for every field. Without protection, the re-run initialises these replacement fields as well → endless loop (more than 200 date pickers in testing). The script therefore marks `altInput`s with `data-flatpickr-initialized="1"` before every call and ignores them.
- Only the dbac fields trigger the re-run. flatpickr then initialises *all* pending date fields on the page – exactly what a `rex:ready` would do.
- If a general version of the workaround is already active (e.g. in a project add-on) and sets `window.__flatpickrDynamicBound = true`, the dbac script does nothing. dbac does not set this flag itself, so that it never suppresses a general version that loads later.

**General version for other fields (example for the `project` add-on):** Copy `assets/js/flatpickr-dynamic.js` to `project/assets/`, use the selector `.flatpickr, .a11y_datetime, .flatpickr_range, .a11y_datetime_range` as trigger and add at the beginning:

```js
if (window.__flatpickrDynamicBound) { return; }
window.__flatpickrDynamicBound = true;
```

Include it in `project/boot.php`:

```php
// Workaround: flatpickr for fields inserted later (MediaPlace meta info overlay).
// Remove once flatpickr or MediaPlace fix it themselves.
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

dbac registers its script with `rex_extension::LATE`, so it comes after the project script and skips itself. Without the flag both run; this is harmless (the second run finds no pending fields).

**When can it be removed?** As soon as flatpickr drops the global lock `window.__flatpickrInitRan` (the per-field check with `_flatpickr` / `data-flatpickr-initialized` is sufficient) **and** MediaPlace triggers `rex:ready` on the container after inserting the meta info form. If only MediaPlace is fixed, the flatpickr lock still prevents initialisation; if only flatpickr is fixed, MediaPlace still triggers nothing. dbac's script will then be removed in a later version.

## Requirements

Developed on:

- Redaxo version: 5.15.0

Access restriction at media pool and article (page) level:

- mediapool (Redaxo Standard) >= 2.6.0 for the media pool
- metainfo (Redaxo Standard) >= 2.6.0 for entering the fields for “publication date” and “deactivation date”
- [flatpickr](https://github.com/FriendsOfREDAXO/flatpickr) >= 1.1.0 for visual date selection when entering the date (see *Working with MediaPlace*)

Access restriction at module level (code template):

- [blOecks](https://github.com/FriendsOfREDAXO/bloecks) >= 4.0.0 for module code-injection in editor mode
