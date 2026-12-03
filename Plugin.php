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
    public function pluginDetails(): array
    {
        return [
            'name' => 'renatio.dropboxadapter::lang.plugin.name',
            'description' => 'renatio.dropboxadapter::lang.plugin.description',
            'author' => 'Renatio',
            'icon' => 'octo-icon-dropbox',
            'homepage' => 'http://octobercms.com/plugin/renatio-dropboxadapter',
        ];
    }

    public function boot(): void
    {
        $this->app->register(DropboxServiceProvider::class);

        $this->extendSettingsForm();
    }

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
                'permissions' => ['renatio.dropboxadapter.access_settings'],
            ],
        ];
    }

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

            $form->getController()->addDynamicMethod(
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
        $credentials = Settings::credentialsFrom($data);

        $failure = $settings->decryptionFailure($credentials, $data['auth_mode'] ?? null);

        $result = $failure === null
            ? app(ConnectionTester::class)->test($credentials)
            : ['success' => false, 'message' => $failure];

        $cssClass = $result['success'] ? 'text-success' : 'text-danger';

        return [
            'result' => sprintf('<span class="%s">%s</span>', $cssClass, e($result['message'])),
        ];
    }
}
