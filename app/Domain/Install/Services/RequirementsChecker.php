<?php

namespace App\Domain\Install\Services;

class RequirementsChecker
{
    /**
     * @return array{
     *     passed: bool,
     *     php: array{current: string, minimum: string, ok: bool},
     *     extensions: list<array{name: string, ok: bool}>,
     *     permissions: list<array{path: string, ok: bool}>
     * }
     */
    public function check(): array
    {
        $minPhp = '8.3.0';
        $phpOk = version_compare(PHP_VERSION, $minPhp, '>=');

        $requiredExtensions = ['pdo', 'mbstring', 'openssl', 'fileinfo', 'zip', 'json', 'ctype', 'tokenizer'];
        $extensions = [];

        foreach ($requiredExtensions as $ext) {
            $extensions[] = [
                'name' => $ext,
                'ok' => extension_loaded($ext),
            ];
        }

        $extensions[] = [
            'name' => 'gd / imagick',
            'ok' => extension_loaded('gd') || extension_loaded('imagick'),
        ];

        $pathsToCheck = [
            'storage' => storage_path(),
            'storage/app' => storage_path('app'),
            'storage/framework' => storage_path('framework'),
            'storage/logs' => storage_path('logs'),
            'bootstrap/cache' => base_path('bootstrap/cache'),
            '.env' => file_exists(base_path('.env')) ? base_path('.env') : base_path(),
        ];

        $permissions = [];
        foreach ($pathsToCheck as $label => $fullPath) {
            $permissions[] = [
                'path' => $label,
                'ok' => is_writable($fullPath),
            ];
        }

        $allExtensionsOk = collect($extensions)->every(fn (array $item) => $item['ok']);
        $allPermissionsOk = collect($permissions)->every(fn (array $item) => $item['ok']);

        return [
            'passed' => $phpOk && $allExtensionsOk && $allPermissionsOk,
            'php' => [
                'current' => PHP_VERSION,
                'minimum' => $minPhp,
                'ok' => $phpOk,
            ],
            'extensions' => $extensions,
            'permissions' => $permissions,
        ];
    }
}
