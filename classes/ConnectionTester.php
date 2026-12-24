<?php

namespace Renatio\DropboxAdapter\Classes;

use Illuminate\Support\Facades\Log;
use Renatio\DropboxAdapter\Models\Settings;
use RuntimeException;
use Spatie\Dropbox\Client;
use Spatie\Dropbox\Exceptions\BadRequest;
use Throwable;

/**
 * Probes the permissions with calls that create no files, so a test leaves nothing behind.
 */
class ConnectionTester
{
    protected const SPACE_WARNING_RATIO = 0.9;

    protected const MISSING_FILE = '/renatio-dropboxadapter-permission-probe';

    /**
     * @param  array<string, mixed>  $config
     * @return array{success: bool, message: string, warnings?: list<string>}
     */
    public function test(#[\SensitiveParameter] array $config): array
    {
        try {
            $client = $this->client($config);
            $account = $client->getAccountInfo();
            $this->probePermissions($client, $config['root'] ?? '');
        } catch (Throwable $e) {
            return ['success' => false, 'message' => (new FailureDescriber)->describe($e)];
        }

        return $this->success($client, $account, $config);
    }

    /**
     * @param  array<string, mixed>  $account
     * @param  array<string, mixed>  $config
     * @return array{success: bool, message: string, warnings?: list<string>}
     */
    protected function success(Client $client, array $account, #[\SensitiveParameter] array $config): array
    {
        $warnings = [];

        if (Settings::isShortLivedToken($config['authorization_token'] ?? null) && ! isset($config['refresh_token'])) {
            $warnings[] = trans('renatio.dropboxadapter::lang.settings.short_lived_token');
        }

        $replace = ['account' => rtrim($this->accountName($account), '.')];
        $usage = $this->spaceUsage($client);

        if ($usage === null) {
            return [
                'success' => true,
                'message' => trans('renatio.dropboxadapter::lang.settings.connection_ok', $replace),
                'warnings' => $warnings,
            ];
        }

        [$used, $allocated] = $usage;
        $ratio = $used / $allocated;

        if ($ratio > self::SPACE_WARNING_RATIO) {
            $warnings[] = trans('renatio.dropboxadapter::lang.settings.space_almost_full', [
                'percent' => (int) floor($ratio * 100),
            ]);
        }

        return [
            'success' => true,
            'message' => trans('renatio.dropboxadapter::lang.settings.connection_ok_usage', $replace + [
                'used' => $this->formatBytes($used),
                'allocated' => $this->formatBytes($allocated),
            ]),
            'warnings' => $warnings,
        ];
    }

    /**
     * A folder cursor needs files.metadata.read, and a closed empty upload session needs
     * files.content.write without ever becoming a file. A link needs files.content.read,
     * which Dropbox checks before it looks for the file.
     */
    protected function probePermissions(Client $client, string $root): void
    {
        $this->probeFolder($client, trim($root, '/ '));

        $client->uploadSessionStart('', true);

        try {
            $client->getTemporaryLink(self::MISSING_FILE);
        } catch (BadRequest $e) {
            if ($e->dropboxCode !== 'path') {
                throw $e;
            }
        }
    }

    /**
     * A missing folder is fine, because the first upload creates it.
     */
    protected function probeFolder(Client $client, string $folder): void
    {
        $path = $folder === '' ? '' : "/{$folder}";

        try {
            $client->rpcEndpointRequest('files/list_folder/get_latest_cursor', ['path' => $path]);
        } catch (BadRequest $e) {
            if (! str_starts_with($e->getMessage(), 'path/not_found')) {
                throw new RuntimeException(trans('renatio.dropboxadapter::lang.exception.unusable_folder', [
                    'folder' => $path,
                    'reason' => rtrim($e->getMessage(), '/.') ?: 'HTTP ' . $e->response->getStatusCode(),
                ]));
            }
        }
    }

    /**
     * A team member's usage counts against the team's space, and also against their own
     * quota if it actually stops uploads; an alert_only quota only notifies.
     *
     * @return array{int, int}|null
     */
    protected function spaceUsage(Client $client): ?array
    {
        try {
            $usage = $client->rpcEndpointRequest('users/get_space_usage');
        } catch (Throwable $e) {
            Log::warning($e);

            return null;
        }

        $allocation = $usage['allocation'] ?? [];
        $used = $usage['used'] ?? null;

        if (($allocation['.tag'] ?? null) !== 'team') {
            return $this->usagePair($used, $allocation['allocated'] ?? null);
        }

        $team = $this->usagePair($allocation['used'] ?? null, $allocation['allocated'] ?? null);
        $limitType = $allocation['user_within_team_space_limit_type']['.tag'] ?? null;
        $member = $limitType === 'stop_sync'
            ? $this->usagePair($used, $allocation['user_within_team_space_allocated'] ?? null)
            : null;

        if ($team === null || $member === null) {
            return $member ?? $team;
        }

        return $member[0] / $member[1] >= $team[0] / $team[1] ? $member : $team;
    }

    /**
     * @return array{int, int}|null
     */
    protected function usagePair(mixed $used, mixed $allocated): ?array
    {
        return is_int($used) && is_int($allocated) && $allocated > 0 ? [$used, $allocated] : null;
    }

    protected function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $power = 0;

        while (round($bytes / 1024 ** $power, 1) >= 1024 && $power < count($units) - 1) {
            $power++;
        }

        return round($bytes / 1024 ** $power, 1) . ' ' . $units[$power];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function client(#[\SensitiveParameter] array $config): Client
    {
        return app(DropboxClientFactory::class)->forConnectionTest($config);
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
}
