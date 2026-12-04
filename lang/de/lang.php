<?php

return [
    'plugin' => [
        'name' => 'Dropbox Adapter',
        'description' => 'Sicherungen und Dateien in Dropbox speichern, mit OAuth2-Refresh-Tokens und Verbindungstest.',
    ],
    'permissions' => [
        'tab' => 'Dropbox Adapter',
        'access_settings' => 'Dropbox-Einstellungen verwalten',
    ],
    'settings' => [
        'label' => 'Dropbox Adapter',
        'description' => 'Dropbox-Zugangsdaten für die Speicherorte des Dateisystems konfigurieren.',
        'config_notice' => 'In config/filesystems.php definierte Zugangsdaten haben Vorrang vor den Werten unten. Diese Einstellungen gelten nur für Speicherorte ohne eigene Zugangsdaten.',
        'auth_mode_refresh' => 'Refresh-Token (empfohlen)',
        'auth_mode_token' => 'Zugriffstoken (veraltet)',
        'test_connection' => 'Verbindung testen',
        'connection_ok' => 'Verbunden als :account.',
        'invalid_credentials' => 'Dropbox hat die Zugangsdaten abgelehnt.',
        'connection_failed' => 'Dropbox ist nicht erreichbar. Prüfen Sie die Internetverbindung des Servers und versuchen Sie es erneut.',
        'dropbox_rejected' => 'Dropbox hat die Anfrage abgelehnt (:reason).',
        'dropbox_unavailable' => 'Dropbox ist derzeit nicht verfügbar (HTTP :status). Versuchen Sie es später erneut.',
        'dropbox_error' => 'Dropbox hat einen Fehler zurückgegeben (HTTP :status).',
        'missing_fields' => 'Füllen Sie zuerst aus: :fields.',
        'result_error' => 'Fehler: :message',
        'unknown_account' => 'unbekanntes Konto',
        'refresh_field_required' => 'Füllen Sie auch dieses Feld aus oder lassen Sie alle drei Refresh-Token-Felder leer.',
        'token_required' => 'Geben Sie das Zugriffstoken ein oder wählen Sie die Methode mit Refresh-Token.',
    ],
    'field' => [
        'auth_mode' => 'Authentifizierungsmethode',
        'app_key' => 'App-Schlüssel',
        'app_secret' => 'App-Geheimnis',
        'refresh_token' => 'Refresh-Token',
        'authorization_token' => 'Zugriffstoken',
    ],
    'comment' => [
        'auth_mode' => 'Dropbox stellt langlebige Zugriffstokens schrittweise ein. Verwenden Sie ein Refresh-Token, damit sich das Zugriffstoken automatisch erneuert.',
        'refresh_token' => 'Wird einmalig mit App-Schlüssel und App-Geheimnis bei Dropbox abgerufen. Wie das geht, erklärt die README des Plugins im Abschnitt "Getting a refresh token".',
        'authorization_token' => 'Ein heute in der Dropbox App Console erzeugtes Token läuft nach etwa vier Stunden ab. Verwenden Sie stattdessen ein Refresh-Token.',
        'test_connection' => 'Prüft die Zugangsdaten über die Dropbox-API, ohne Dateien zu schreiben.',
    ],
    'exception' => [
        'missing_credentials' => 'Für den Dropbox-Speicherort sind keine Zugangsdaten hinterlegt. Geben Sie sie unter Einstellungen > Dropbox Adapter ein oder ergänzen Sie [app_key], [app_secret] und [refresh_token] (oder ein veraltetes [authorization_token]) beim Speicherort in config/filesystems.php.',
        'incomplete_credentials' => 'Für den Dropbox-Speicherort fehlen Angaben, die für ein Refresh-Token nötig sind: [:keys]. Ergänzen Sie sie unter Einstellungen > Dropbox Adapter oder in config/filesystems.php.',
        'undecryptable_credentials' => 'Die im Backend gespeicherten Dropbox-Zugangsdaten lassen sich nicht entschlüsseln, vermutlich weil sich APP_KEY geändert hat. Geben Sie sie unter Einstellungen > Dropbox Adapter erneut ein.',
        'no_access_token' => 'Dropbox hat für das angegebene Refresh-Token kein Zugriffstoken zurückgegeben.',
        'refresh_token_rejected' => 'Dropbox hat das Refresh-Token abgelehnt (:reason). Erzeugen Sie ein neues Refresh-Token und speichern Sie es erneut.',
        'app_credentials_rejected' => 'Dropbox hat die App-Zugangsdaten abgelehnt (:reason). Prüfen Sie App-Schlüssel und App-Geheimnis.',
        'token_request_rejected' => 'Dropbox hat die Ausgabe eines Zugriffstokens verweigert (:reason).',
    ],
];
