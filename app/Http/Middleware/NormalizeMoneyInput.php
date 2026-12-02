<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Input nilai uang di form tampil bertitik ribuan (25.000.000, lihat
 * public/assets/js/money-input.js). Sebelum validasi, nilai itu dikembalikan
 * ke angka biasa (25000000) untuk kolom uang yang dikenal.
 *
 * Hanya pola ribuan Indonesia yang diubah ("25.000.000" / "1.250.000,50"),
 * sehingga angka mentah dari aplikasi mobile / API tidak tersentuh.
 */
class NormalizeMoneyInput
{
    /** Nama field uang (segmen terakhir, termasuk di dalam array mis. plans[1][price_monthly]). */
    public const FIELDS = [
        'purchase_price', 'residual_value', 'estimated_price', 'proceeds', 'cost',
        'asset_direct_max_price', 'price_monthly', 'price_yearly', 'max_discount', 'min_purchase',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->request->count()) {
            $request->request->replace($this->normalize($request->request->all()));
        }
        if ($request->query->count()) {
            $request->query->replace($this->normalize($request->query->all()));
        }

        return $next($request);
    }

    protected function normalize(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->normalize($value);
            } elseif (is_string($value) && in_array((string) $key, self::FIELDS, true)) {
                $data[$key] = self::toNumber($value);
            }
        }

        return $data;
    }

    public static function toNumber(string $value): string
    {
        $text = trim($value);

        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $text)) {
            return str_replace(['.', ','], ['', '.'], $text);
        }

        // "250000,50" (koma desimal tanpa titik ribuan).
        if (preg_match('/^-?\d+,\d+$/', $text)) {
            return str_replace(',', '.', $text);
        }

        return $value;
    }
}
