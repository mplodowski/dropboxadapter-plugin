<?php

namespace Renatio\DropboxAdapter\Classes;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Spatie\Dropbox\Client;
use Spatie\Dropbox\Exceptions\BadRequest;
use Throwable;

/**
 * Verifies that the configured credentials can actually reach Dropbox.
 *
 * Credentials are checked against the account endpoint rather than a disk write, so a
 * successful test says the account is reachable without leaving files behind.
 */
class ConnectionTester
{
    /**
     * @param  array<string, mixed>  $config
     * @return array{success: bool, message: string}
     */
    public function test(array $config): array
    {
        try {
            $account = $this->client($config)->getAccountInfo();
        } catch (InvalidArgumentException $e) {
            return $this->failure($e->getMessage());
        } catch (BadRequest $e) {
            return $this->failure($this->describeBadRequest($e));
        } catch (ConnectException|RequestException $e) {
            Log::warning($e);

            return $this->failure($this->describeHttpFailure($e));
        } catch (Throwable $e) {
            Log::warning($e);

            return $this->failure($e->getMessage());
        }

        return [
            'success' => true,
            'message' => trans('renatio.dropboxadapter::lang.settings.connection_ok', [
                'account' => $this->accountName($account),
            ]),
        ];
    }

    /**
     * Tests the credentials stored on an existing filesystem disk.
     *
     * @return array{success: bool, message: string}
     */
    public function testDisk(string $disk): array
    {
        $config = config("filesystems.disks.{$disk}");

        if (! is_array($config)) {
            return $this->failure(trans('renatio.dropboxadapter::lang.settings.disk_missing', ['disk' => $disk]));
        }

        return $this->test($config);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function client(array $config): Client
    {
        return new Client(
            (new TokenProviderFactory)->make($config),
            new GuzzleClient(['handler' => RetryHandler::stack()]),
        );
    }

    /**
     * @param  array<string, mixed>  $account
     */
    protected function accountName(array $account): string
    {
        return $account['name']['display_name']
            ?? $account['email']
            ?? trans('renatio.dropboxadapter::lang.settings.unknown_account');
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
        $summary = json_decode((string) $response->getBody(), true)['error_summary'] ?? null;

        return match (true) {
            $status === 429 || $status >= 500 => trans('renatio.dropboxadapter::lang.settings.dropbox_unavailable', ['status' => $status]),
            is_string($summary) && $summary !== '' => trans('renatio.dropboxadapter::lang.settings.dropbox_rejected', ['reason' => rtrim($summary, '/.')]),
            $status === 401 => trans('renatio.dropboxadapter::lang.settings.invalid_credentials'),
            default => trans('renatio.dropboxadapter::lang.settings.dropbox_error', ['status' => $status]),
        };
    }

    /**
     * @return array{success: bool, message: string}
     */
    protected function failure(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }
}
