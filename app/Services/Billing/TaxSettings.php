<?php

namespace App\Services\Billing;

use App\Models\SiteContent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Pajak pembelian paket (PPN) dari Backoffice > Pengaturan > Pajak.
 * Pajak ditambahkan di atas harga (setelah potongan voucher).
 * Bawaan: PPN 11% aktif.
 */
class TaxSettings
{
    public const KEY = 'billing_tax';
    public const CACHE_KEY = 'billing_tax_settings_v1';

    public static function all(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, function () {
            try {
                if (!Schema::hasTable('site_contents')) {
                    return [];
                }
                $v = SiteContent::query()->where('key', self::KEY)->where('locale', 'id')->value('value');

                return is_array($v) ? $v : [];
            } catch (Throwable $e) {
                report($e);

                return [];
            }
        });

        $s = $stored + ['enabled' => true, 'rate' => 11, 'name' => 'PPN'];
        $s['enabled'] = (bool) $s['enabled'];
        $s['rate'] = max(0, min(100, (float) $s['rate']));
        $s['name'] = trim((string) $s['name']) ?: 'PPN';

        return $s;
    }

    /** Tarif yang berlaku (0 bila nonaktif). */
    public static function rate(): float
    {
        $s = self::all();

        return $s['enabled'] ? $s['rate'] : 0.0;
    }

    public static function name(): string
    {
        return self::all()['name'];
    }

    /** "PPN 11%" */
    public static function label(?float $rate = null, ?string $name = null): string
    {
        $rate ??= self::rate();
        $pct = rtrim(rtrim(number_format($rate, 2, ',', '.'), '0'), ',');

        return ($name ?? self::name()) . ' ' . $pct . '%';
    }

    public static function amount(int $base, ?float $rate = null): int
    {
        $rate ??= self::rate();

        return $rate > 0 ? (int) round($base * $rate / 100) : 0;
    }

    public static function save(bool $enabled, float $rate, string $name, ?int $adminId = null): void
    {
        SiteContent::query()->updateOrCreate(
            ['key' => self::KEY, 'locale' => 'id'],
            ['value' => ['enabled' => $enabled, 'rate' => $rate, 'name' => $name], 'updated_by' => $adminId]
        );

        Cache::forget(self::CACHE_KEY);
    }
}
