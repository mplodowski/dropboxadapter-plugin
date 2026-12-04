<?php

return [
    'plugin' => [
        'name' => 'Dropbox Adapter',
        'description' => 'Armazene backups e arquivos no Dropbox, com tokens de atualização OAuth2 e teste de conexão.',
    ],
    'permissions' => [
        'tab' => 'Dropbox Adapter',
        'access_settings' => 'Gerenciar configurações do Dropbox',
    ],
    'settings' => [
        'label' => 'Dropbox Adapter',
        'description' => 'Configure as credenciais do Dropbox usadas pelos discos do sistema de arquivos.',
        'config_notice' => 'As credenciais definidas em config/filesystems.php têm prioridade sobre os valores abaixo. Estas configurações só são usadas por discos que não definem as próprias credenciais.',
        'auth_mode_refresh' => 'Token de atualização (recomendado)',
        'auth_mode_token' => 'Token de acesso (obsoleto)',
        'test_connection' => 'Testar conexão',
        'connection_ok' => 'Conectado como :account.',
        'invalid_credentials' => 'O Dropbox rejeitou as credenciais.',
        'connection_failed' => 'Não foi possível acessar o Dropbox. Verifique a conexão do servidor com a internet e tente novamente.',
        'dropbox_rejected' => 'O Dropbox rejeitou a solicitação (:reason).',
        'dropbox_unavailable' => 'O Dropbox está indisponível no momento (HTTP :status). Tente novamente mais tarde.',
        'dropbox_error' => 'O Dropbox retornou um erro (HTTP :status).',
        'missing_fields' => 'Preencha primeiro: :fields.',
        'result_error' => 'Erro: :message',
        'unknown_account' => 'conta desconhecida',
        'refresh_field_required' => 'Preencha também este campo ou deixe vazios os três campos do token de atualização.',
        'token_required' => 'Informe o token de acesso ou escolha o método com token de atualização.',
    ],
    'field' => [
        'auth_mode' => 'Método de autenticação',
        'app_key' => 'Chave do app',
        'app_secret' => 'Segredo do app',
        'refresh_token' => 'Token de atualização',
        'authorization_token' => 'Token de acesso',
    ],
    'comment' => [
        'auth_mode' => 'O Dropbox está descontinuando os tokens de acesso de longa duração. Use um token de atualização para que o token de acesso seja renovado automaticamente.',
        'refresh_token' => 'Obtido uma única vez no Dropbox com a chave e o segredo do seu app. O README do plugin explica como, na seção "Getting a refresh token".',
        'authorization_token' => 'Um token gerado hoje no Dropbox App Console expira após cerca de quatro horas. Use um token de atualização no lugar dele.',
        'test_connection' => 'Verifica as credenciais na API do Dropbox sem gravar nenhum arquivo.',
    ],
    'exception' => [
        'missing_credentials' => 'O disco do Dropbox não tem credenciais. Informe-as em Configurações > Dropbox Adapter ou adicione [app_key], [app_secret] e [refresh_token] (ou um [authorization_token] obsoleto) ao disco em config/filesystems.php.',
        'incomplete_credentials' => 'Faltam no disco do Dropbox dados necessários para o token de atualização: [:keys]. Complete-os em Configurações > Dropbox Adapter ou em config/filesystems.php.',
        'undecryptable_credentials' => 'Não é possível descriptografar as credenciais do Dropbox salvas no backend, provavelmente porque a APP_KEY mudou. Informe-as novamente em Configurações > Dropbox Adapter.',
        'no_access_token' => 'O Dropbox não retornou um token de acesso para o token de atualização informado.',
        'refresh_token_rejected' => 'O Dropbox rejeitou o token de atualização (:reason). Gere um novo token de atualização e salve-o novamente.',
        'app_credentials_rejected' => 'O Dropbox rejeitou as credenciais do app (:reason). Verifique a chave e o segredo do app.',
        'token_request_rejected' => 'O Dropbox se recusou a emitir um token de acesso (:reason).',
    ],
];
