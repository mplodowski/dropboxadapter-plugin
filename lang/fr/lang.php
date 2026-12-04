<?php

return [
    'plugin' => [
        'name' => 'Dropbox Adapter',
        'description' => 'Stockez les sauvegardes et les fichiers sur Dropbox, avec des jetons d\'actualisation OAuth2 et un test de connexion.',
    ],
    'permissions' => [
        'tab' => 'Dropbox Adapter',
        'access_settings' => 'Gérer les paramètres Dropbox',
    ],
    'settings' => [
        'label' => 'Dropbox Adapter',
        'description' => 'Configurer les identifiants Dropbox utilisés par les disques du système de fichiers.',
        'config_notice' => 'Les identifiants définis dans config/filesystems.php ont priorité sur les valeurs ci-dessous. Ces paramètres ne servent qu\'aux disques qui ne définissent pas leurs propres identifiants.',
        'auth_mode_refresh' => 'Jeton d\'actualisation (recommandé)',
        'auth_mode_token' => 'Jeton d\'accès (ancienne méthode)',
        'test_connection' => 'Tester la connexion',
        'connection_ok' => 'Connecté en tant que :account.',
        'invalid_credentials' => 'Dropbox a refusé les identifiants.',
        'connection_failed' => 'Impossible de joindre Dropbox. Vérifiez la connexion internet du serveur et réessayez.',
        'dropbox_rejected' => 'Dropbox a refusé la requête (:reason).',
        'dropbox_unavailable' => 'Dropbox est indisponible pour le moment (HTTP :status). Réessayez plus tard.',
        'dropbox_error' => 'Dropbox a renvoyé une erreur (HTTP :status).',
        'missing_fields' => 'Renseignez d\'abord : :fields.',
        'result_error' => 'Erreur : :message',
        'unknown_account' => 'compte inconnu',
        'refresh_field_required' => 'Renseignez aussi ce champ, ou laissez vides les trois champs du jeton d\'actualisation.',
        'token_required' => 'Saisissez le jeton d\'accès ou choisissez la méthode par jeton d\'actualisation.',
    ],
    'field' => [
        'auth_mode' => 'Méthode d\'authentification',
        'app_key' => 'Clé de l\'application',
        'app_secret' => 'Secret de l\'application',
        'refresh_token' => 'Jeton d\'actualisation',
        'authorization_token' => 'Jeton d\'accès',
    ],
    'comment' => [
        'auth_mode' => 'Dropbox abandonne progressivement les jetons d\'accès de longue durée. Utilisez un jeton d\'actualisation pour que le jeton d\'accès se renouvelle automatiquement.',
        'refresh_token' => 'S\'obtient une seule fois auprès de Dropbox avec la clé et le secret de votre application. Le README du plugin explique comment dans la section « Getting a refresh token ».',
        'authorization_token' => 'Un jeton généré aujourd\'hui dans la Dropbox App Console expire au bout d\'environ quatre heures. Utilisez plutôt un jeton d\'actualisation.',
        'test_connection' => 'Vérifie les identifiants auprès de l\'API Dropbox sans écrire aucun fichier.',
    ],
    'exception' => [
        'missing_credentials' => 'Le disque Dropbox n\'a pas d\'identifiants. Saisissez-les dans Paramètres > Dropbox Adapter, ou ajoutez [app_key], [app_secret] et [refresh_token] (ou, avec l\'ancienne méthode, [authorization_token]) au disque dans config/filesystems.php.',
        'incomplete_credentials' => 'Il manque au disque Dropbox des données nécessaires au jeton d\'actualisation : [:keys]. Complétez-les dans Paramètres > Dropbox Adapter ou dans config/filesystems.php.',
        'undecryptable_credentials' => 'Les identifiants Dropbox enregistrés dans le backend ne peuvent pas être déchiffrés, probablement parce que APP_KEY a changé. Saisissez-les à nouveau dans Paramètres > Dropbox Adapter.',
        'no_access_token' => 'Dropbox n\'a pas renvoyé de jeton d\'accès pour le jeton d\'actualisation fourni.',
        'refresh_token_rejected' => 'Dropbox a refusé le jeton d\'actualisation (:reason). Générez un nouveau jeton d\'actualisation et enregistrez-le à nouveau.',
        'app_credentials_rejected' => 'Dropbox a refusé les identifiants de l\'application (:reason). Vérifiez la clé et le secret de l\'application.',
        'token_request_rejected' => 'Dropbox a refusé d\'émettre un jeton d\'accès (:reason).',
    ],
];
