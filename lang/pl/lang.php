<?php

return [
    'plugin' => [
        'name' => 'Dropbox Adapter',
        'description' => 'Przechowuj kopie zapasowe i pliki w Dropboxie, z tokenami odświeżania OAuth2 i testem połączenia.',
    ],
    'permissions' => [
        'tab' => 'Dropbox Adapter',
        'access_settings' => 'Zarządzanie ustawieniami Dropboxa',
    ],
    'settings' => [
        'label' => 'Dropbox Adapter',
        'description' => 'Skonfiguruj dane dostępowe Dropboxa używane przez dyski systemu plików.',
        'config_notice' => 'Dane dostępowe zdefiniowane w config/filesystems.php mają pierwszeństwo przed poniższymi wartościami. Te ustawienia są używane tylko dla dysków, które nie mają własnych danych dostępowych.',
        'auth_mode_refresh' => 'Token odświeżania (zalecany)',
        'auth_mode_token' => 'Token dostępu (przestarzały)',
        'test_connection' => 'Sprawdź połączenie',
        'connection_ok' => 'Połączono jako :account.',
        'invalid_credentials' => 'Dropbox odrzucił dane dostępowe.',
        'connection_failed' => 'Nie udało się połączyć z Dropboxem. Sprawdź połączenie serwera z internetem i spróbuj ponownie.',
        'dropbox_rejected' => 'Dropbox odrzucił żądanie (:reason).',
        'dropbox_unavailable' => 'Dropbox jest teraz niedostępny (HTTP :status). Spróbuj ponownie później.',
        'dropbox_error' => 'Dropbox zwrócił błąd (HTTP :status).',
        'missing_fields' => 'Najpierw uzupełnij: :fields.',
        'result_error' => 'Błąd: :message',
        'unknown_account' => 'nieznane konto',
        'refresh_field_required' => 'Uzupełnij również to pole albo pozostaw puste wszystkie trzy pola tokenu odświeżania.',
        'token_required' => 'Wpisz token dostępu albo wybierz metodę z tokenem odświeżania.',
    ],
    'field' => [
        'auth_mode' => 'Metoda uwierzytelniania',
        'app_key' => 'Klucz aplikacji',
        'app_secret' => 'Sekret aplikacji',
        'refresh_token' => 'Token odświeżania',
        'authorization_token' => 'Token dostępu',
    ],
    'comment' => [
        'auth_mode' => 'Dropbox wycofuje długoterminowe tokeny dostępu. Użyj tokenu odświeżania, aby token dostępu odnawiał się automatycznie.',
        'refresh_token' => 'Uzyskasz go jednorazowo z Dropboxa za pomocą klucza i sekretu aplikacji. Jak to zrobić, opisuje README wtyczki w sekcji „Getting a refresh token”.',
        'authorization_token' => 'Token wygenerowany dziś w Dropbox App Console wygasa po około czterech godzinach. Zamiast niego użyj tokenu odświeżania.',
        'test_connection' => 'Sprawdza dane dostępowe w API Dropboxa bez zapisywania żadnych plików.',
    ],
    'exception' => [
        'missing_credentials' => 'Dysk Dropbox nie ma danych dostępowych. Wprowadź je w sekcji Ustawienia > Dropbox Adapter albo dodaj [app_key], [app_secret] i [refresh_token] (lub przestarzały [authorization_token]) do konfiguracji dysku w config/filesystems.php.',
        'incomplete_credentials' => 'W konfiguracji dysku Dropbox brakuje danych potrzebnych do tokenu odświeżania: [:keys]. Uzupełnij je w sekcji Ustawienia > Dropbox Adapter lub w config/filesystems.php.',
        'undecryptable_credentials' => 'Nie można odszyfrować danych dostępowych Dropboxa zapisanych w panelu, prawdopodobnie dlatego, że zmienił się APP_KEY. Wprowadź je ponownie w sekcji Ustawienia > Dropbox Adapter.',
        'no_access_token' => 'Dropbox nie zwrócił tokenu dostępu dla podanego tokenu odświeżania.',
        'refresh_token_rejected' => 'Dropbox odrzucił token odświeżania (:reason). Wygeneruj nowy token odświeżania i zapisz go ponownie.',
        'app_credentials_rejected' => 'Dropbox odrzucił dane dostępowe aplikacji (:reason). Sprawdź klucz i sekret aplikacji.',
        'token_request_rejected' => 'Dropbox odmówił wydania tokenu dostępu (:reason).',
    ],
];
