<?php

// Wird bei der Installation (und Re-Installation) ausgeführt.
// Legt die Metainfo-Felder gemäss Einstellungen an. Beim ersten Install ist default_config noch nicht
// gesetzt; dbac_metainfo::sync() fällt dann auf die Werte aus package.yml zurück.
// Fehler stehen im System-Log; die Installation wird dadurch nicht abgebrochen.

dbac_metainfo::sync();
