<?php

return [
    'plugin' => [
        'name' => 'Dropbox Adapter',
        'description' => 'Хранение резервных копий и файлов в Dropbox с токенами обновления OAuth2 и проверкой подключения.',
    ],
    'permissions' => [
        'tab' => 'Dropbox Adapter',
        'access_settings' => 'Управление настройками Dropbox',
    ],
    'settings' => [
        'label' => 'Dropbox Adapter',
        'description' => 'Настройка учётных данных Dropbox для дисков файловой системы.',
        'config_notice' => 'Учётные данные, заданные в config/filesystems.php, имеют приоритет над значениями ниже. Эти настройки используются только для дисков без собственных учётных данных.',
        'auth_mode_refresh' => 'Токен обновления (рекомендуется)',
        'auth_mode_token' => 'Токен доступа (устаревший способ)',
        'test_connection' => 'Проверить подключение',
        'connection_ok' => 'Подключено как :account.',
        'invalid_credentials' => 'Dropbox отклонил учётные данные.',
        'connection_failed' => 'Не удалось подключиться к Dropbox. Проверьте подключение сервера к интернету и повторите попытку.',
        'dropbox_rejected' => 'Dropbox отклонил запрос (:reason).',
        'dropbox_unavailable' => 'Dropbox сейчас недоступен (HTTP :status). Повторите попытку позже.',
        'dropbox_error' => 'Dropbox вернул ошибку (HTTP :status).',
        'missing_fields' => 'Сначала заполните: :fields.',
        'result_error' => 'Ошибка: :message',
        'unknown_account' => 'неизвестная учётная запись',
        'refresh_field_required' => 'Заполните и это поле или оставьте пустыми все три поля токена обновления.',
        'token_required' => 'Введите токен доступа или выберите способ с токеном обновления.',
    ],
    'field' => [
        'auth_mode' => 'Способ аутентификации',
        'app_key' => 'Ключ приложения',
        'app_secret' => 'Секрет приложения',
        'refresh_token' => 'Токен обновления',
        'authorization_token' => 'Токен доступа',
    ],
    'comment' => [
        'auth_mode' => 'Dropbox постепенно отказывается от долгоживущих токенов доступа. Используйте токен обновления, чтобы токен доступа обновлялся автоматически.',
        'refresh_token' => 'Получается один раз в Dropbox с помощью ключа и секрета приложения. Как это сделать, описано в README плагина, в разделе «Getting a refresh token».',
        'authorization_token' => 'Токен, созданный сегодня в Dropbox App Console, истекает примерно через четыре часа. Используйте вместо него токен обновления.',
        'test_connection' => 'Проверяет учётные данные через API Dropbox, не записывая никаких файлов.',
    ],
    'exception' => [
        'missing_credentials' => 'У диска Dropbox нет учётных данных. Введите их в разделе «Настройки > Dropbox Adapter» или добавьте [app_key], [app_secret] и [refresh_token] (или [authorization_token] для устаревшего способа) к диску в config/filesystems.php.',
        'incomplete_credentials' => 'Для диска Dropbox не хватает данных, нужных для токена обновления: [:keys]. Дополните их в разделе «Настройки > Dropbox Adapter» или в config/filesystems.php.',
        'undecryptable_credentials' => 'Не удаётся расшифровать учётные данные Dropbox, сохранённые в административной панели, вероятно, из-за изменения APP_KEY. Введите их заново в разделе «Настройки > Dropbox Adapter».',
        'no_access_token' => 'Dropbox не вернул токен доступа для указанного токена обновления.',
        'refresh_token_rejected' => 'Dropbox отклонил токен обновления (:reason). Создайте новый токен обновления и сохраните его снова.',
        'app_credentials_rejected' => 'Dropbox отклонил учётные данные приложения (:reason). Проверьте ключ и секрет приложения.',
        'token_request_rejected' => 'Dropbox отказался выдать токен доступа (:reason).',
    ],
];
