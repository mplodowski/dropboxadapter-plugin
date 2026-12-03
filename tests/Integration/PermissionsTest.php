<?php

use Backend\Classes\RoleManager;
use Backend\Models\UserRole;

it('grants the settings permission to developers but not to publishers', function () {
    $roles = RoleManager::instance();

    expect($roles->listPermissionsForRole(UserRole::CODE_DEVELOPER))
        ->toHaveKey('renatio.dropboxadapter.access_settings')
        ->and($roles->listPermissionsForRole(UserRole::CODE_PUBLISHER))
        ->not->toHaveKey('renatio.dropboxadapter.access_settings');
});
