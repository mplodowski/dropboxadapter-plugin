<?php

use Renatio\DropboxAdapter\Plugin;
use System\Classes\SettingsManager;

it('puts its settings into the system settings category', function () {
    expect((new Plugin(app()))->registerSettings()['settings']['category'])
        ->toBe(SettingsManager::CATEGORY_SYSTEM);
});
