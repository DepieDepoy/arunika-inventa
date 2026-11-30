<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Pengaman: tes dengan RefreshDatabase MENGOSONGKAN database. Bila config Laravel
     * sedang di-cache (php artisan optimize / config:cache), pengaturan phpunit.xml
     * (sqlite :memory:) diabaikan dan tes akan memakai database asli. Hentikan sebelum terjadi.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        // Boleh: sqlite (phpunit.xml) atau database MySQL yang namanya mengandung "test",
        // mis. DB_CONNECTION=mysql DB_DATABASE=arunika_inventa_testing php artisan test
        $db = config('database.default');
        $safeDb = $db === 'sqlite' || str_contains((string) config("database.connections.{$db}.database"), 'test');

        if ($app->configurationIsCached() || !$app->environment('testing') || !$safeDb) {
            throw new RuntimeException(
                'Tes dihentikan: bukan database tes (env=' . $app->environment() . ', db=' . config('database.default') . '). '
                . 'Jalankan "php artisan config:clear" lalu ulangi.'
            );
        }

        return $app;
    }
}
