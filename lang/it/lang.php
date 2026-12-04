<?php

return [
    'plugin' => [
        'name' => 'Dropbox Adapter',
        'description' => 'Archivia backup e file su Dropbox, con token di aggiornamento OAuth2 e test della connessione.',
    ],
    'permissions' => [
        'tab' => 'Dropbox Adapter',
        'access_settings' => 'Gestire le impostazioni di Dropbox',
    ],
    'settings' => [
        'label' => 'Dropbox Adapter',
        'description' => 'Configura le credenziali Dropbox usate dai dischi del filesystem.',
        'config_notice' => 'Le credenziali definite in config/filesystems.php hanno la precedenza sui valori qui sotto. Queste impostazioni valgono solo per i dischi che non definiscono credenziali proprie.',
        'auth_mode_refresh' => 'Token di aggiornamento (consigliato)',
        'auth_mode_token' => 'Token di accesso (obsoleto)',
        'test_connection' => 'Verifica connessione',
        'connection_ok' => 'Connesso come :account.',
        'invalid_credentials' => 'Dropbox ha rifiutato le credenziali.',
        'connection_failed' => 'Impossibile raggiungere Dropbox. Controlla la connessione a internet del server e riprova.',
        'dropbox_rejected' => 'Dropbox ha rifiutato la richiesta (:reason).',
        'dropbox_unavailable' => 'Dropbox non è disponibile al momento (HTTP :status). Riprova più tardi.',
        'dropbox_error' => 'Dropbox ha restituito un errore (HTTP :status).',
        'missing_fields' => 'Compila prima: :fields.',
        'result_error' => 'Errore: :message',
        'unknown_account' => 'account sconosciuto',
        'refresh_field_required' => 'Compila anche questo campo oppure lascia vuoti tutti e tre i campi del token di aggiornamento.',
        'token_required' => 'Inserisci il token di accesso oppure scegli il metodo con token di aggiornamento.',
    ],
    'field' => [
        'auth_mode' => 'Metodo di autenticazione',
        'app_key' => 'Chiave dell\'app',
        'app_secret' => 'Segreto dell\'app',
        'refresh_token' => 'Token di aggiornamento',
        'authorization_token' => 'Token di accesso',
    ],
    'comment' => [
        'auth_mode' => 'Dropbox sta dismettendo i token di accesso a lunga durata. Usa un token di aggiornamento, così il token di accesso si rinnova automaticamente.',
        'refresh_token' => 'Si ottiene una sola volta da Dropbox con la chiave e il segreto della tua app. Il README del plugin spiega come nella sezione "Getting a refresh token".',
        'authorization_token' => 'Un token generato oggi nella Dropbox App Console scade dopo circa quattro ore. Usa invece un token di aggiornamento.',
        'test_connection' => 'Verifica le credenziali tramite l\'API di Dropbox senza scrivere alcun file.',
    ],
    'exception' => [
        'missing_credentials' => 'Il disco Dropbox non ha credenziali. Inseriscile in Impostazioni > Dropbox Adapter oppure aggiungi [app_key], [app_secret] e [refresh_token] (o un [authorization_token] obsoleto) al disco in config/filesystems.php.',
        'incomplete_credentials' => 'Al disco Dropbox mancano dati necessari per il token di aggiornamento: [:keys]. Completali in Impostazioni > Dropbox Adapter o in config/filesystems.php.',
        'undecryptable_credentials' => 'Le credenziali Dropbox salvate nel backend non possono essere decifrate, probabilmente perché APP_KEY è cambiata. Inseriscile di nuovo in Impostazioni > Dropbox Adapter.',
        'no_access_token' => 'Dropbox non ha restituito un token di accesso per il token di aggiornamento indicato.',
        'refresh_token_rejected' => 'Dropbox ha rifiutato il token di aggiornamento (:reason). Genera un nuovo token di aggiornamento e salvalo di nuovo.',
        'app_credentials_rejected' => 'Dropbox ha rifiutato le credenziali dell\'app (:reason). Controlla la chiave e il segreto dell\'app.',
        'token_request_rejected' => 'Dropbox si è rifiutato di emettere un token di accesso (:reason).',
    ],
];
