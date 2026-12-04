<?php

namespace Renatio\DropboxAdapter;

use Backend\Models\UserRole;
use Backend\Widgets\Form;
use Illuminate\Support\Facades\Event;
use Renatio\DropboxAdapter\Classes\ConnectionTester;
use Renatio\DropboxAdapter\Models\Settings;
use Renatio\DropboxAdapter\Providers\DropboxServiceProvider;
use System\Classes\PluginBase;
use System\Classes\SettingsManager;

class Plugin extends PluginBase
{
    /**
     * @return array<string, string>
     */
    public function pluginDetails(): array
    {
        return [
            'name' => 'renatio.dropboxadapter::lang.plugin.name',
            'description' => 'renatio.dropboxadapter::lang.plugin.description',
            'author' => 'Renatio',
            'icon' => 'octo-icon-dropbox',
            'homepage' => 'https://octobercms.com/plugin/renatio-dropboxadapter',
        ];
    }

    public function boot(): void
    {
        $this->app->register(DropboxServiceProvider::class);

        $this->extendSettingsForm();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function registerSettings(): array
    {
        return [
            'settings' => [
                'label' => 'renatio.dropboxadapter::lang.settings.label',
                'description' => 'renatio.dropboxadapter::lang.settings.description',
                'category' => SettingsManager::CATEGORY_SYSTEM,
                'icon' => 'octo-icon-dropbox',
                'class' => Settings::class,
                'order' => 500,
                'keywords' => 'dropbox storage backup',
                'size' => 'small',
                'permissions' => ['renatio.dropboxadapter.access_settings'],
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function registerPermissions(): array
    {
        return [
            'renatio.dropboxadapter.access_settings' => [
                'label' => 'renatio.dropboxadapter::lang.permissions.access_settings',
                'tab' => 'renatio.dropboxadapter::lang.permissions.tab',
                'roles' => [UserRole::CODE_DEVELOPER],
            ],
        ];
    }

    /**
     * Adds the connection test handler to the settings form, so the button in the
     * settings partial has somewhere to send its AJAX request.
     */
    protected function extendSettingsForm(): void
    {
        Event::listen('backend.form.extendFields', function (Form $form) {
            if (! $form->model instanceof Settings || $form->isNested) {
                return;
            }

            $controller = $form->getController();

            $controller->addJs('/plugins/renatio/dropboxadapter/assets/js/connection-test.js?v=1');

            $controller->addDynamicMethod(
                'onTestDropboxConnection',
                fn () => $this->renderConnectionTest($form->model, $form->getSaveData()),
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    protected function renderConnectionTest(Settings $settings, array $data): array
    {
        $authMode = $data['auth_mode'] ?? null;
        $credentials = Settings::credentialsFrom($data);

        $failure = $settings->decryptionFailure($credentials, $authMode)
            ?? $this->missingFieldsMessage(Settings::missingCredentials($credentials, $authMode));

        $result = $failure === null
            ? app(ConnectionTester::class)->test($credentials)
            : ['success' => false, 'message' => $failure];

        return ['#dropboxConnectionResult' => $this->connectionResultHtml($result)];
    }

    /**
     * @param  list<string>  $missing
     */
    protected function missingFieldsMessage(array $missing): ?string
    {
        if ($missing === []) {
            return null;
        }

        $labels = array_map(fn (string $key) => trans("renatio.dropboxadapter::lang.field.{$key}"), $missing);

        return trans('renatio.dropboxadapter::lang.settings.missing_fields', ['fields' => implode(', ', $labels)]);
    }

    /**
     * @param  array{success: bool, message: string}  $result
     */
    protected function connectionResultHtml(array $result): string
    {
        $template = '<p class="%s mb-0"><i class="%s" aria-hidden="true"></i> %s</p>';

        if ($result['success']) {
            return sprintf($template, 'text-success', 'icon-check-circle', e($result['message']));
        }

        $message = trans('renatio.dropboxadapter::lang.settings.result_error', ['message' => $result['message']]);

        return sprintf($template, 'text-danger', 'icon-exclamation-circle', e($message));
    }
}
