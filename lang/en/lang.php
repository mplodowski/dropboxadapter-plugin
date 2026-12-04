<?php

return [
    'plugin' => [
        'name' => 'Dropbox Adapter',
        'description' => 'Store backups and files on Dropbox, with OAuth2 refresh tokens and a connection test.',
    ],
    'permissions' => [
        'tab' => 'Dropbox Adapter',
        'access_settings' => 'Manage Dropbox settings',
    ],
    'settings' => [
        'label' => 'Dropbox Adapter',
        'description' => 'Configure Dropbox credentials used by filesystem disks.',
        'config_notice' => 'Credentials defined in config/filesystems.php take precedence over the values below. These settings are only used for disks that do not define their own credentials.',
        'auth_mode_refresh' => 'Refresh token (recommended)',
        'auth_mode_token' => 'Access token (legacy)',
        'test_connection' => 'Test connection',
        'connection_ok' => 'Connected as :account.',
        'invalid_credentials' => 'Dropbox rejected the credentials.',
        'connection_failed' => 'Could not reach Dropbox. Check the server\'s internet connection and try again.',
        'dropbox_rejected' => 'Dropbox rejected the request (:reason).',
        'dropbox_unavailable' => 'Dropbox is unavailable right now (HTTP :status). Try again later.',
        'dropbox_error' => 'Dropbox returned an error (HTTP :status).',
        'missing_fields' => 'Fill in :fields first.',
        'result_error' => 'Error: :message',
        'unknown_account' => 'unknown account',
        'refresh_field_required' => 'Fill this in too, or leave all three refresh token fields empty.',
        'token_required' => 'Enter the access token, or choose the refresh token method.',
    ],
    'field' => [
        'auth_mode' => 'Authentication method',
        'app_key' => 'App key',
        'app_secret' => 'App secret',
        'refresh_token' => 'Refresh token',
        'authorization_token' => 'Access token',
    ],
    'comment' => [
        'auth_mode' => 'Dropbox is phasing out long-lived access tokens. Use a refresh token so the access token renews automatically.',
        'refresh_token' => 'Obtained once from Dropbox with your app key and secret. The plugin README explains how, in "Getting a refresh token".',
        'authorization_token' => 'A token generated in the Dropbox App Console today expires after about four hours. Use a refresh token instead.',
        'test_connection' => 'Verifies the credentials against the Dropbox API without writing any files.',
    ],
    'exception' => [
        'missing_credentials' => 'The Dropbox disk has no credentials. Enter them in Settings > Dropbox Adapter, or add [app_key], [app_secret] and [refresh_token] (or a legacy [authorization_token]) to the disk in config/filesystems.php.',
        'incomplete_credentials' => 'The Dropbox disk is missing [:keys], needed for a refresh token. Complete them in Settings > Dropbox Adapter or in config/filesystems.php.',
        'undecryptable_credentials' => 'The Dropbox credentials saved in the backend cannot be decrypted, probably because APP_KEY has changed. Enter them again in Settings > Dropbox Adapter.',
        'no_access_token' => 'Dropbox did not return an access token for the given refresh token.',
        'refresh_token_rejected' => 'Dropbox rejected the refresh token (:reason). Generate a new refresh token and save it again.',
        'app_credentials_rejected' => 'Dropbox rejected the app credentials (:reason). Check the app key and app secret.',
        'token_request_rejected' => 'Dropbox refused to issue an access token (:reason).',
    ],
];
