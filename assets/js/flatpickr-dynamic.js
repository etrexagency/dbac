/*
 * dbac – Übergangslösung: flatpickr für die dbac-Datumsfelder im Metainfo-Overlay von MediaPlace.
 *
 * Wird von boot.php nur im Backend eingebunden, wenn MediaPlace und flatpickr verfügbar sind und
 * "Medienpool" in den dbac-Einstellungen aktiv ist.
 *
 * Problem: MediaPlace lädt das Metainfo-Formular per AJAX (innerHTML) und löst danach kein rex:ready aus.
 * flatpickr_init.js (flatpickr 2.2.x) läuft zudem nur einmal pro Seite (window.__flatpickrInitRan).
 *
 * Lösung: Ein MutationObserver beobachtet document.body. Kommt ein noch nicht initialisiertes Feld
 * med_publication_date / med_deactivation_date dazu, wird pro Frame einmal die Sperre zurückgesetzt und
 * der rex:ready-Handler von flatpickr erneut aufgerufen. Der überspringt bereits initialisierte Felder.
 *
 * Doppelter Lauf: Gibt es schon eine allgemeine Variante (z. B. im project-AddOn), die
 * window.__flatpickrDynamicBound setzt, tut dieses Script nichts. Es setzt das Flag selbst nicht, damit
 * eine allgemeine Variante, die später lädt, nicht unterdrückt wird (dbac reagiert nur auf seine Felder).
 *
 * Entfernen, sobald flatpickr die globale Sperre nicht mehr hat bzw. MediaPlace rex:ready auslöst.
 */
(function ($) {
  if (window.__flatpickrDynamicBound || window.__dbacFlatpickrDynamicBound) {
    return;
  }
  if (!$ || !$._data || !window.MutationObserver || !document.body) {
    return;
  }
  window.__dbacFlatpickrDynamicBound = true;

  // Alle flatpickr-Felder (für den altInput-Schutz) ...
  var flatpickrSelector =
    ".flatpickr, .a11y_datetime, .flatpickr_range, .a11y_datetime_range";
  // ... aber nur die dbac-Felder lösen eine Initialisierung aus.
  var triggerSelector = [
    '[name="med_publication_date"]',
    '[name="med_deactivation_date"]',
    '[id$="med_publication_date"]',
    '[id$="med_deactivation_date"]',
  ].join(", ");
  var scheduled = false;

  function flatpickrHandler() {
    var events = ($._data(document, "events") || {})["rex:ready"] || [];
    for (var i = 0; i < events.length; i++) {
      if (String(events[i].handler).indexOf("__flatpickrInitRan") !== -1) {
        return events[i].handler;
      }
    }
    return null;
  }

  // flatpickr legt pro Feld ein sichtbares Ersatzfeld (altInput) mit denselben Klassen an. Es darf
  // nicht selbst initialisiert werden, sonst entstehen endlos neue Kalender.
  function isAltInput(element) {
    var original = element.previousElementSibling;
    return !!(
      original &&
      original._flatpickr &&
      original._flatpickr.altInput === element
    );
  }

  function isPending(element) {
    return (
      element.matches(flatpickrSelector) &&
      !element._flatpickr &&
      element.getAttribute("data-flatpickr-initialized") !== "1" &&
      !isAltInput(element)
    );
  }

  function markAltInputs() {
    var fields = document.querySelectorAll(flatpickrSelector);
    for (var i = 0; i < fields.length; i++) {
      var instance = fields[i]._flatpickr;
      if (instance && instance.altInput) {
        instance.altInput.setAttribute("data-flatpickr-initialized", "1");
      }
    }
  }

  function hasPendingField(node) {
    if (node.nodeType !== 1) {
      return false;
    }
    if (node.matches(triggerSelector) && isPending(node)) {
      return true;
    }
    var fields = node.querySelectorAll(triggerSelector);
    for (var i = 0; i < fields.length; i++) {
      if (isPending(fields[i])) {
        return true;
      }
    }
    return false;
  }

  function run() {
    scheduled = false;
    var handler = flatpickrHandler();
    if (!handler) {
      return;
    }
    markAltInputs();
    window.__flatpickrInitRan = false;
    handler();
    // Ersatzfelder der eben initialisierten Felder sofort markieren.
    markAltInputs();
  }

  new MutationObserver(function (records) {
    if (scheduled) {
      return;
    }
    for (var r = 0; r < records.length; r++) {
      var added = records[r].addedNodes;
      for (var n = 0; n < added.length; n++) {
        if (hasPendingField(added[n])) {
          scheduled = true;
          window.requestAnimationFrame(run);
          return;
        }
      }
    }
  }).observe(document.body, { childList: true, subtree: true });
})(window.jQuery);
