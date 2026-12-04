<?php

return [
    'plugin' => [
        'name' => 'Dropbox Adapter',
        'description' => 'Ukládejte zálohy a soubory do Dropboxu, s obnovovacími tokeny OAuth2 a testem připojení.',
    ],
    'permissions' => [
        'tab' => 'Dropbox Adapter',
        'access_settings' => 'Spravovat nastavení Dropboxu',
    ],
    'settings' => [
        'label' => 'Dropbox Adapter',
        'description' => 'Nastavte přihlašovací údaje Dropboxu, které používají disky souborového systému.',
        'config_notice' => 'Přihlašovací údaje definované v config/filesystems.php mají přednost před hodnotami níže. Tato nastavení se použijí jen pro disky, které nemají vlastní přihlašovací údaje.',
        'auth_mode_refresh' => 'Obnovovací token (doporučený)',
        'auth_mode_token' => 'Přístupový token (zastaralý)',
        'test_connection' => 'Otestovat připojení',
        'connection_ok' => 'Připojeno jako :account.',
        'invalid_credentials' => 'Dropbox odmítl přihlašovací údaje.',
        'connection_failed' => 'Nepodařilo se spojit s Dropboxem. Zkontrolujte připojení serveru k internetu a zkuste to znovu.',
        'dropbox_rejected' => 'Dropbox odmítl požadavek (:reason).',
        'dropbox_unavailable' => 'Dropbox je momentálně nedostupný (HTTP :status). Zkuste to později.',
        'dropbox_error' => 'Dropbox vrátil chybu (HTTP :status).',
        'missing_fields' => 'Nejprve vyplňte: :fields.',
        'result_error' => 'Chyba: :message',
        'unknown_account' => 'neznámý účet',
        'refresh_field_required' => 'Vyplňte i toto pole, nebo nechte všechna tři pole obnovovacího tokenu prázdná.',
        'token_required' => 'Zadejte přístupový token, nebo zvolte metodu s obnovovacím tokenem.',
    ],
    'field' => [
        'auth_mode' => 'Metoda ověření',
        'app_key' => 'Klíč aplikace',
        'app_secret' => 'Tajný klíč aplikace',
        'refresh_token' => 'Obnovovací token',
        'authorization_token' => 'Přístupový token',
    ],
    'comment' => [
        'auth_mode' => 'Dropbox postupně ruší dlouhodobé přístupové tokeny. Použijte obnovovací token, aby se přístupový token obnovoval automaticky.',
        'refresh_token' => 'Získáte jej jednou od Dropboxu pomocí klíče a tajného klíče aplikace. Postup popisuje README pluginu v části "Getting a refresh token".',
        'authorization_token' => 'Token vygenerovaný dnes v Dropbox App Console vyprší přibližně po čtyřech hodinách. Použijte místo něj obnovovací token.',
        'test_connection' => 'Ověří přihlašovací údaje přes API Dropboxu, aniž by zapisoval jakékoli soubory.',
    ],
    'exception' => [
        'missing_credentials' => 'Disk Dropbox nemá přihlašovací údaje. Zadejte je v Nastavení > Dropbox Adapter, nebo přidejte [app_key], [app_secret] a [refresh_token] (nebo zastaralý [authorization_token]) k disku v config/filesystems.php.',
        'incomplete_credentials' => 'Disku Dropbox chybí údaje potřebné pro obnovovací token: [:keys]. Doplňte je v Nastavení > Dropbox Adapter nebo v config/filesystems.php.',
        'undecryptable_credentials' => 'Přihlašovací údaje Dropboxu uložené v backendu nelze dešifrovat, pravděpodobně proto, že se změnil APP_KEY. Zadejte je znovu v Nastavení > Dropbox Adapter.',
        'no_access_token' => 'Dropbox pro zadaný obnovovací token nevrátil přístupový token.',
        'refresh_token_rejected' => 'Dropbox odmítl obnovovací token (:reason). Vygenerujte nový obnovovací token a znovu jej uložte.',
        'app_credentials_rejected' => 'Dropbox odmítl přihlašovací údaje aplikace (:reason). Zkontrolujte klíč a tajný klíč aplikace.',
        'token_request_rejected' => 'Dropbox odmítl vydat přístupový token (:reason).',
    ],
];
