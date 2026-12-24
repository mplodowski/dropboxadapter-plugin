<?php

namespace Renatio\DropboxAdapter\Classes;

use GuzzleHttp\Exception\ClientException;
use RuntimeException;

class AuthorizationCodeExchanger
{
    /**
     * Returns the refresh token Dropbox issues for a code from its authorization page.
     */
    public function exchange(string $appKey, #[\SensitiveParameter] string $appSecret, #[\SensitiveParameter] string $code): string
    {
        try {
            $response = app(HttpClientFactory::class)->forConnectionTest()->request('POST', RefreshTokenProvider::TOKEN_ENDPOINT, [
                'auth' => [$appKey, $appSecret],
                'form_params' => [
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                ],
            ]);
        } catch (ClientException $exception) {
            $rejection = OAuthRejection::fromException($exception);

            throw $rejection === null ? $exception : $this->rejectionException($rejection);
        }

        $payload = json_decode((string) $response->getBody(), true);
        $refreshToken = $payload['refresh_token'] ?? null;

        if (! is_string($refreshToken) || $refreshToken === '') {
            throw new RuntimeException(trans('renatio.dropboxadapter::lang.exception.no_refresh_token'));
        }

        return $refreshToken;
    }

    protected function rejectionException(OAuthRejection $rejection): RuntimeException
    {
        $key = in_array($rejection->error, ['invalid_client', 'unauthorized_client'], true)
            ? 'app_credentials_rejected'
            : 'code_rejected';

        return new RuntimeException(trans("renatio.dropboxadapter::lang.exception.{$key}", ['reason' => $rejection->reason]));
    }
}
