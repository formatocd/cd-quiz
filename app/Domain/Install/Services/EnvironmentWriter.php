<?php

namespace App\Domain\Install\Services;

use RuntimeException;

class EnvironmentWriter
{
    /**
     * @param  array<string, string|int|bool|null>  $values
     */
    public function write(array $values, ?string $envPath = null): void
    {
        $path = $envPath ?? base_path('.env');

        if (! file_exists($path)) {
            $example = base_path('.env.example');
            if (file_exists($example)) {
                copy($example, $path);
            } else {
                file_put_contents($path, '');
            }
        }

        if (! is_writable($path)) {
            throw new RuntimeException("El archivo {$path} no tiene permisos de escritura.");
        }

        $content = (string) file_get_contents($path);

        foreach ($values as $key => $rawValue) {
            $formatted = $this->formatValue($rawValue);
            $pattern = "/^".preg_quote($key, '/')."=.*/m";

            if (preg_match($pattern, $content) === 1) {
                $content = (string) preg_replace_callback($pattern, fn () => "{$key}={$formatted}", $content, 1);
            } else {
                $content = rtrim($content, "\r\n")."\n{$key}={$formatted}\n";
            }
        }

        file_put_contents($path, $content, LOCK_EX);
    }

    private function formatValue(string|int|bool|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $stringValue = (string) $value;

        if ($stringValue === '') {
            return '';
        }

        if (preg_match('/[\s#"\'\\\\]/', $stringValue) === 1) {
            $escaped = str_replace(['\\', '"'], ['\\\\', '\"'], $stringValue);

            return "\"{$escaped}\"";
        }

        return $stringValue;
    }
}
