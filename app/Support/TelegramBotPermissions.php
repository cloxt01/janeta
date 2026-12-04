<?php

namespace App\Support;

use App\Models\User;

final class TelegramBotPermissions
{
    public static function forCommand(string $command): array
    {
        return match ($command) {
            '/check', '/checksn', '/findportont' => ['ont.lookup'],
            '/findport' => ['tools.port-monitor'],
            '/deactive' => ['ont.lookup', 'ont.deactivate'],
            '/active' => ['ont.lookup', 'ont.activate'],
            '/list', '/list_admin' => ['telegram.whitelist.view'],
            '/add', '/delete' => ['telegram.whitelist.manage'],
            '/add_admin', '/delete_admin' => ['access.manage'],
            default => [],
        };
    }

    public static function forOperation(string $operation): array
    {
        return match ($operation) {
            'ont.lookup', 'ont.version', 'ont.serial', 'ont.find', 'ont.description' => ['ont.lookup'],
            'ont.port_scan' => ['tools.port-monitor'],
            'ont.restart' => ['ont.restart'],
            'ont.activate' => ['ont.activate'],
            'ont.deactivate' => ['ont.deactivate'],
            'ont.wlan' => ['ont.control'],
            default => [],
        };
    }

    public static function allows(User $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (! $user->hasPermission($permission)) {
                return false;
            }
        }

        return true;
    }
}
