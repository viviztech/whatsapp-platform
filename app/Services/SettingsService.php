<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class SettingsService
{
    protected const CACHE_KEY = 'app:settings';

    protected const ENV_FALLBACKS = [
        'brand.product_name' => 'APP_NAME',
        'brand.logo_light' => null,
        'brand.logo_dark' => null,
        'brand.favicon' => null,
        'brand.color_primary' => 'BRAND_COLOR_PRIMARY',
        'brand.color_secondary' => 'BRAND_COLOR_SECONDARY',
        'brand.login_background' => null,
        'brand.footer_text' => 'BRAND_FOOTER_TEXT',
        'mail.from_name' => 'MAIL_FROM_NAME',
        'mail.from_address' => 'MAIL_FROM_ADDRESS',
    ];

    protected const DEFAULTS = [
        'brand.color_primary' => '#f59e0b',
        'brand.color_secondary' => '#6366f1',
        'brand.footer_text' => null,
    ];

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        if (array_key_exists($key, $all) && $all[$key] !== null) {
            return $all[$key];
        }

        if (array_key_exists($key, self::ENV_FALLBACKS) && self::ENV_FALLBACKS[$key] !== null) {
            $envValue = env(self::ENV_FALLBACKS[$key]);

            if ($envValue !== null) {
                return $envValue;
            }
        }

        return self::DEFAULTS[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        $this->forget();
    }

    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            return Setting::query()->pluck('value', 'key')->all();
        });
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function brandCssVariables(): string
    {
        $primary = $this->get('brand.color_primary');
        $secondary = $this->get('brand.color_secondary');

        return sprintf(
            '<style>:root{--brand-color-primary:%s;--brand-color-secondary:%s;}</style>',
            e($primary),
            e($secondary)
        );
    }
}
