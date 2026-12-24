<?php

namespace Renatio\DropboxAdapter\Classes;

use Backend\Widgets\Form;
use Renatio\DropboxAdapter\Models\Settings;

class SettingsPage
{
    public function __construct(protected Form $form, protected Settings $settings)
    {
    }

    public function extend(): void
    {
        $controller = $this->form->getController();

        $controller->addJs('/plugins/renatio/dropboxadapter/assets/js/connection-test.js?v=1');

        $controller->addDynamicMethod('onTestDropboxConnection', fn () => $this->onTestDropboxConnection());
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
