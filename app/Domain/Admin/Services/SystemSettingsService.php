<?php

namespace App\Domain\Admin\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SystemSettingsService
{
    private const CACHE_KEY = 'cdquiz:system_settings';

    /**
     * @return array<string, array{default: mixed, type: string}>
     */
    public static function definitions(): array
    {
        return [
            'max_questions_per_quiz' => ['default' => 50, 'type' => 'int'],
            'max_clues_per_question' => ['default' => 10, 'type' => 'int'],
            'max_prompt_length' => ['default' => 500, 'type' => 'int'],
            'max_option_length' => ['default' => 200, 'type' => 'int'],
            'max_answer_length' => ['default' => 150, 'type' => 'int'],
            'max_media_size_kb' => ['default' => 10240, 'type' => 'int'],
            'allowed_media_mimes' => [
                'default' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'audio/mpeg', 'audio/ogg', 'audio/wav', 'video/mp4', 'video/webm'],
                'type' => 'json',
            ],
            'max_players_per_session' => ['default' => 50, 'type' => 'int'],
            'polling_interval_ms' => ['default' => 1200, 'type' => 'int'],
            'grace_margin_ms' => ['default' => 500, 'type' => 'int'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, function (): array {
            $defaults = [];
            foreach (self::definitions() as $key => $def) {
                $defaults[$key] = $def['default'];
            }

            if (! Schema::hasTable('system_settings')) {
                return $defaults;
            }

            $rows = SystemSetting::all()->keyBy('key');

            foreach (self::definitions() as $key => $def) {
                if ($rows->has($key)) {
                    $defaults[$key] = $this->cast($rows->get($key)->value, $def['type']);
                }
            }

            return $defaults;
        });
    }

    public function get(string $key, mixed $fallback = null): mixed
    {
        $all = $this->all();

        return $all[$key] ?? $fallback;
    }

    public function getInt(string $key, int $fallback = 0): int
    {
        return (int) $this->get($key, $fallback);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function updateMany(array $values): void
    {
        $definitions = self::definitions();

        foreach ($values as $key => $value) {
            if (! array_key_exists($key, $definitions)) {
                continue;
            }

            $type = $definitions[$key]['type'];
            $serialized = $type === 'json' ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value;

            SystemSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $serialized, 'type' => $type],
            );
        }

        $this->clearCache();
    }

    public function seedDefaults(): void
    {
        foreach (self::definitions() as $key => $def) {
            $serialized = $def['type'] === 'json'
                ? json_encode($def['default'], JSON_UNESCAPED_UNICODE)
                : (string) $def['default'];

            SystemSetting::query()->firstOrCreate(
                ['key' => $key],
                ['value' => $serialized, 'type' => $def['type']],
            );
        }

        $this->clearCache();
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function cast(?string $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($type) {
            'int' => (int) $value,
            'bool' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($value, true) ?? [],
            default => $value,
        };
    }
}
