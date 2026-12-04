<?php

return [
    'plugin' => [
        'name' => 'Dropbox Adapter',
        'description' => 'Sla back-ups en bestanden op in Dropbox, met OAuth2-refreshtokens en een verbindingstest.',
    ],
    'permissions' => [
        'tab' => 'Dropbox Adapter',
        'access_settings' => 'Dropbox-instellingen beheren',
    ],
    'settings' => [
        'label' => 'Dropbox Adapter',
        'description' => 'Configureer de Dropbox-inloggegevens die de schijven van het bestandssysteem gebruiken.',
        'config_notice' => 'Inloggegevens in config/filesystems.php gaan voor op de waarden hieronder. Deze instellingen worden alleen gebruikt voor schijven zonder eigen inloggegevens.',
        'auth_mode_refresh' => 'Refreshtoken (aanbevolen)',
        'auth_mode_token' => 'Toegangstoken (verouderd)',
        'test_connection' => 'Verbinding testen',
        'connection_ok' => 'Verbonden als :account.',
        'invalid_credentials' => 'Dropbox heeft de inloggegevens geweigerd.',
        'connection_failed' => 'Dropbox is niet bereikbaar. Controleer de internetverbinding van de server en probeer het opnieuw.',
        'dropbox_rejected' => 'Dropbox heeft het verzoek geweigerd (:reason).',
        'dropbox_unavailable' => 'Dropbox is momenteel niet beschikbaar (HTTP :status). Probeer het later opnieuw.',
        'dropbox_error' => 'Dropbox gaf een fout terug (HTTP :status).',
        'missing_fields' => 'Vul eerst in: :fields.',
        'result_error' => 'Fout: :message',
        'unknown_account' => 'onbekend account',
        'refresh_field_required' => 'Vul ook dit veld in, of laat alle drie de refreshtokenvelden leeg.',
        'token_required' => 'Voer het toegangstoken in of kies de methode met refreshtoken.',
    ],
    'field' => [
        'auth_mode' => 'Authenticatiemethode',
        'app_key' => 'App-sleutel',
        'app_secret' => 'App-geheim',
        'refresh_token' => 'Refreshtoken',
        'authorization_token' => 'Toegangstoken',
    ],
    'comment' => [
        'auth_mode' => 'Dropbox schaft langlevende toegangstokens geleidelijk af. Gebruik een refreshtoken, zodat het toegangstoken automatisch wordt vernieuwd.',
        'refresh_token' => 'Haal je eenmalig op bij Dropbox met je app-sleutel en app-geheim. De README van de plugin legt uit hoe, in "Getting a refresh token".',
        'authorization_token' => 'Een token dat je nu in de Dropbox App Console genereert, verloopt na ongeveer vier uur. Gebruik in plaats daarvan een refreshtoken.',
        'test_connection' => 'Controleert de inloggegevens via de Dropbox-API zonder bestanden te schrijven.',
    ],
    'exception' => [
        'missing_credentials' => 'De Dropbox-schijf heeft geen inloggegevens. Vul ze in bij Instellingen > Dropbox Adapter, of voeg [app_key], [app_secret] en [refresh_token] (of een verouderd [authorization_token]) toe aan de schijf in config/filesystems.php.',
        'incomplete_credentials' => 'De Dropbox-schijf mist gegevens die nodig zijn voor een refreshtoken: [:keys]. Vul ze aan bij Instellingen > Dropbox Adapter of in config/filesystems.php.',
        'undecryptable_credentials' => 'De in de backend opgeslagen Dropbox-inloggegevens kunnen niet worden ontsleuteld, waarschijnlijk omdat APP_KEY is gewijzigd. Vul ze opnieuw in bij Instellingen > Dropbox Adapter.',
        'no_access_token' => 'Dropbox gaf geen toegangstoken terug voor het opgegeven refreshtoken.',
        'refresh_token_rejected' => 'Dropbox heeft het refreshtoken geweigerd (:reason). Genereer een nieuw refreshtoken en sla het opnieuw op.',
        'app_credentials_rejected' => 'Dropbox heeft de app-gegevens geweigerd (:reason). Controleer de app-sleutel en het app-geheim.',
        'token_request_rejected' => 'Dropbox weigerde een toegangstoken uit te geven (:reason).',
    ],
];
