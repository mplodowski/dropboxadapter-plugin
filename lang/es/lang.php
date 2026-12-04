<?php

return [
    'plugin' => [
        'name' => 'Dropbox Adapter',
        'description' => 'Guarda copias de seguridad y archivos en Dropbox, con tokens de actualización OAuth2 y prueba de conexión.',
    ],
    'permissions' => [
        'tab' => 'Dropbox Adapter',
        'access_settings' => 'Gestionar los ajustes de Dropbox',
    ],
    'settings' => [
        'label' => 'Dropbox Adapter',
        'description' => 'Configura las credenciales de Dropbox que usan los discos del sistema de archivos.',
        'config_notice' => 'Las credenciales definidas en config/filesystems.php tienen prioridad sobre los valores de abajo. Estos ajustes solo se usan en los discos que no definen sus propias credenciales.',
        'auth_mode_refresh' => 'Token de actualización (recomendado)',
        'auth_mode_token' => 'Token de acceso (obsoleto)',
        'test_connection' => 'Probar conexión',
        'connection_ok' => 'Conectado como :account.',
        'invalid_credentials' => 'Dropbox rechazó las credenciales.',
        'connection_failed' => 'No se pudo conectar con Dropbox. Comprueba la conexión a internet del servidor y vuelve a intentarlo.',
        'dropbox_rejected' => 'Dropbox rechazó la solicitud (:reason).',
        'dropbox_unavailable' => 'Dropbox no está disponible en este momento (HTTP :status). Inténtalo más tarde.',
        'dropbox_error' => 'Dropbox devolvió un error (HTTP :status).',
        'missing_fields' => 'Primero completa: :fields.',
        'result_error' => 'Error: :message',
        'unknown_account' => 'cuenta desconocida',
        'refresh_field_required' => 'Completa también este campo o deja vacíos los tres campos del token de actualización.',
        'token_required' => 'Introduce el token de acceso o elige el método con token de actualización.',
    ],
    'field' => [
        'auth_mode' => 'Método de autenticación',
        'app_key' => 'Clave de la app',
        'app_secret' => 'Secreto de la app',
        'refresh_token' => 'Token de actualización',
        'authorization_token' => 'Token de acceso',
    ],
    'comment' => [
        'auth_mode' => 'Dropbox está retirando los tokens de acceso de larga duración. Usa un token de actualización para que el token de acceso se renueve automáticamente.',
        'refresh_token' => 'Se obtiene una sola vez de Dropbox con la clave y el secreto de tu app. El README del plugin explica cómo en "Getting a refresh token".',
        'authorization_token' => 'Un token generado hoy en la Dropbox App Console caduca al cabo de unas cuatro horas. Usa un token de actualización en su lugar.',
        'test_connection' => 'Comprueba las credenciales con la API de Dropbox sin escribir ningún archivo.',
    ],
    'exception' => [
        'missing_credentials' => 'El disco de Dropbox no tiene credenciales. Introdúcelas en Ajustes > Dropbox Adapter o añade [app_key], [app_secret] y [refresh_token] (o un [authorization_token] obsoleto) al disco en config/filesystems.php.',
        'incomplete_credentials' => 'Al disco de Dropbox le faltan datos necesarios para el token de actualización: [:keys]. Complétalos en Ajustes > Dropbox Adapter o en config/filesystems.php.',
        'undecryptable_credentials' => 'No se pueden descifrar las credenciales de Dropbox guardadas en el backend, probablemente porque APP_KEY ha cambiado. Vuelve a introducirlas en Ajustes > Dropbox Adapter.',
        'no_access_token' => 'Dropbox no devolvió un token de acceso para el token de actualización indicado.',
        'refresh_token_rejected' => 'Dropbox rechazó el token de actualización (:reason). Genera un nuevo token de actualización y vuelve a guardarlo.',
        'app_credentials_rejected' => 'Dropbox rechazó las credenciales de la app (:reason). Comprueba la clave y el secreto de la app.',
        'token_request_rejected' => 'Dropbox se negó a emitir un token de acceso (:reason).',
    ],
];
