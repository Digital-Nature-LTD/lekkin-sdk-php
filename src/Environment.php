<?php

declare(strict_types=1);

namespace Lekkin\Sdk;

/** Which LEKKIN API to call. A key only works in its own environment. */
enum Environment: string
{
    case Live = 'live';
    case Sandbox = 'sandbox';

    public function baseUrl(): string
    {
        return match ($this) {
            self::Live => 'https://api.lekkin.app',
            self::Sandbox => 'https://api.sandbox.lekkin.app',
        };
    }

    /** `lk_live_…` is a live key, `lk_test_…` a sandbox key; anything else is neither. */
    public static function forKey(string $apiKey): ?self
    {
        return match (true) {
            str_starts_with($apiKey, 'lk_live_') => self::Live,
            str_starts_with($apiKey, 'lk_test_') => self::Sandbox,
            default => null,
        };
    }
}
