<?php

namespace Renatio\DropboxAdapter\Classes;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Spatie\Dropbox\Exceptions\BadRequest;
use Throwable;

/**
 * Turns a failed Dropbox call into a message for the settings page and the console.
 */
class FailureDescriber
{
    public function describe(Throwable $exception): string
    {
        if ($exception instanceof InvalidArgumentException) {
            return $exception->getMessage();
        }

        if ($exception instanceof BadRequest) {
            return $this->describeBadRequest($exception);
        }

        Log::warning($exception);

        return $exception instanceof ConnectException || $exception instanceof RequestException
            ? $this->describeHttpFailure($exception)
            : $exception->getMessage();
    }

    protected function describeBadRequest(BadRequest $exception): string
    {
        return $exception->getMessage() !== ''
            ? $exception->getMessage()
            : trans('renatio.dropboxadapter::lang.settings.invalid_credentials');
    }

    /**
     * The raw message holds the endpoint URL and response fragments, so it only goes to the log.
     */
    protected function describeHttpFailure(ConnectException|RequestException $exception): string
    {
        $response = $exception instanceof RequestException ? $exception->getResponse() : null;

        if ($response === null) {
            return trans('renatio.dropboxadapter::lang.settings.connection_failed');
        }

        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);
        $summary = $body['error_summary'] ?? null;
        $scope = $body['error']['required_scope'] ?? null;

        return match (true) {
            $status === 401 && is_string($scope) && $scope !== '' => trans('renatio.dropboxadapter::lang.settings.missing_scope', ['scope' => $scope]),
            $status === 429 || $status >= 500 => trans('renatio.dropboxadapter::lang.settings.dropbox_unavailable', ['status' => $status]),
            is_string($summary) && $summary !== '' => trans('renatio.dropboxadapter::lang.settings.dropbox_rejected', ['reason' => rtrim($summary, '/.')]),
            $status === 401 => trans('renatio.dropboxadapter::lang.settings.invalid_credentials'),
            default => trans('renatio.dropboxadapter::lang.settings.dropbox_error', ['status' => $status]),
        };
    }
}
