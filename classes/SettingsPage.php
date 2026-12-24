<?php

namespace Renatio\DropboxAdapter\Classes;

use Backend\Widgets\Form;
use Illuminate\Http\RedirectResponse;
use October\Rain\Support\Facades\Flash;
use Renatio\DropboxAdapter\Models\Settings;
use Throwable;

class SettingsPage
{
    public function __construct(protected Form $form, protected Settings $settings)
    {
    }

    public function extend(): void
    {
        $controller = $this->form->getController();

        $controller->addJs('/plugins/renatio/dropboxadapter/assets/js/settings-page.js?v=1');

        $controller->addDynamicMethod('onTestDropboxConnection', fn () => $this->onTestDropboxConnection());
        $controller->addDynamicMethod('onConnectDropbox', fn () => $this->onConnectDropbox());
        $controller->addDynamicMethod('onDisconnectDropbox', fn () => $this->onDisconnectDropbox());
    }

    /**
     * @return array<string, string>
     */
    protected function onTestDropboxConnection(): array
    {
        $data = $this->form->getSaveData();

        $authMode = $data['auth_mode'] ?? null;
        $credentials = Settings::credentialsFrom($data);

        $failure = $this->failureMessage($credentials, $authMode);

        $result = $failure === null
            ? app(ConnectionTester::class)->test($credentials + $this->folder($data))
            : ['success' => false, 'message' => $failure];

        return ['#dropboxConnectionResult' => $this->resultHtml($result)];
    }

    /**
     * @return array<string, string>|RedirectResponse
     */
    protected function onConnectDropbox(): array|RedirectResponse
    {
        $code = trim((string) post('dropbox_code'));

        if ($code === '') {
            return $this->connectFailure(trans('renatio.dropboxadapter::lang.settings.code_required'));
        }

        $data = ['auth_mode' => Settings::MODE_REFRESH_TOKEN, 'refresh_token' => $code] + $this->form->getSaveData();
        $credentials = Settings::credentialsFrom($data);
        $failure = $this->failureMessage($credentials, Settings::MODE_REFRESH_TOKEN);

        if ($failure !== null) {
            return $this->connectFailure($failure);
        }

        try {
            $credentials['refresh_token'] = app(AuthorizationCodeExchanger::class)
                ->exchange($credentials['app_key'], $credentials['app_secret'], $code);
        } catch (Throwable $e) {
            return $this->connectFailure((new FailureDescriber)->describe($e));
        }

        foreach ($credentials + $data as $key => $value) {
            $this->settings->{$key} = $value;
        }

        $this->settings->save();

        $result = app(ConnectionTester::class)->test($credentials + $this->folder($data));

        if ($result['success']) {
            Flash::success(trans('renatio.dropboxadapter::lang.settings.connected', ['message' => $result['message']]));
        } else {
            Flash::warning(trans('renatio.dropboxadapter::lang.settings.connected_with_error', ['message' => $result['message']]));
        }

        return redirect()->refresh();
    }

    /**
     * @return array<string, string>|RedirectResponse
     */
    protected function onDisconnectDropbox(): array|RedirectResponse
    {
        try {
            app(DropboxClientFactory::class)->forConnectionTest(Settings::credentials())->revokeToken();
        } catch (Throwable $e) {
            $message = trans('renatio.dropboxadapter::lang.settings.disconnect_failed', [
                'message' => (new FailureDescriber)->describe($e),
            ]);

            return ['#dropboxConnectionResult' => $this->resultHtml(['success' => false, 'message' => $message])];
        }

        $this->settings->forgetCredentials();

        Flash::success(trans('renatio.dropboxadapter::lang.settings.disconnected'));

        return redirect()->refresh();
    }

    /**
     * @return array<string, string>
     */
    protected function connectFailure(string $message): array
    {
        return ['#dropboxConnectResult' => $this->resultHtml(['success' => false, 'message' => $message])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    protected function folder(array $data): array
    {
        return array_filter(['root' => $data['root'] ?? '']);
    }

    /**
     * @param  array<string, string>  $credentials
     */
    protected function failureMessage(#[\SensitiveParameter] array $credentials, mixed $authMode): ?string
    {
        if ($this->settings->lacksDecryptableSecret($credentials, $authMode)) {
            return trans('renatio.dropboxadapter::lang.settings.undecryptable_notice');
        }

        $missing = Settings::missingCredentials($credentials, $authMode);

        if ($missing === []) {
            return null;
        }

        $labels = array_map(fn (string $key) => trans("renatio.dropboxadapter::lang.field.{$key}"), $missing);

        return trans('renatio.dropboxadapter::lang.settings.missing_fields', ['fields' => implode(', ', $labels)]);
    }

    /**
     * @param  array{success: bool, message: string, warnings?: list<string>}  $result
     */
    protected function resultHtml(array $result): string
    {
        $template = '<p class="%s mb-0"><i class="%s" aria-hidden="true"></i> %s</p>';

        if ($result['success']) {
            $html = sprintf($template, 'text-success', 'icon-check-circle', e($result['message']));
        } else {
            $message = trans('renatio.dropboxadapter::lang.settings.result_error', ['message' => $result['message']]);
            $html = sprintf($template, 'text-danger', 'icon-exclamation-circle', e($message));
        }

        foreach ($result['warnings'] ?? [] as $warning) {
            $message = trans('renatio.dropboxadapter::lang.settings.result_warning', ['message' => $warning]);

            $html .= sprintf($template, 'text-warning', 'icon-exclamation-triangle', e($message));
        }

        return $html;
    }
}
