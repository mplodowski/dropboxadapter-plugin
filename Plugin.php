<?php

namespace Renatio\DropboxAdapter;

use Backend\Models\UserRole;
use Backend\Widgets\Form;
use Illuminate\Support\Facades\Event;
use Renatio\DropboxAdapter\Classes\SettingsPage;
use Renatio\DropboxAdapter\Console\TestConnection;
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

    public function register(): void
    {
        $this->app->register(DropboxServiceProvider::class);

        $this->registerConsoleCommand('dropbox.test', TestConnection::class);
    }

    public function boot(): void
    {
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

    protected function extendSettingsForm(): void
    {
        Event::listen('backend.form.extendFields', function (Form $form) {
            if ($form->model instanceof Settings && ! $form->isNested) {
                (new SettingsPage($form, $form->model))->extend();
            }
        });
    }
}
