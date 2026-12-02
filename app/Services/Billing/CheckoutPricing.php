<?php

namespace App\Services\Billing;

use App\Models\Voucher;
use Illuminate\Validation\ValidationException;

/**
 * Hitung total pembelian: subtotal − potongan voucher + pajak.
 *
 *   subtotal  = harga paket/upgrade/add-on (seperti sebelumnya)
 *   discount  = potongan voucher
 *   dpp       = subtotal − discount   (dasar pengenaan pajak)
 *   tax       = dpp × tarif pajak (dibulatkan ke rupiah)
 *   total     = dpp + tax             (nominal yang dibayar ke DOKU)
 */
class CheckoutPricing
{
    /** Nominal minimum setelah potongan (batas gateway pembayaran). */
    public const MIN_PAYABLE = 10000;

    /**
     * @param  string  $purchaseType  subscription | upgrade | addon
     * @return array{subtotal:int, voucher:?Voucher, voucher_code:?string, discount:int, dpp:int, tax_name:string, tax_rate:float, tax:int, total:int}
     *
     * @throws ValidationException bila voucher tidak dapat dipakai
     */
    public static function quote(
        int $subtotal,
        ?string $voucherCode,
        string $purchaseType,
        int $companyId,
        ?int $planId = null,
        ?string $billingCycle = null
    ): array {
        $voucher = null;
        $discount = 0;
        $code = strtoupper(trim((string) $voucherCode));

        if ($code !== '') {
            $voucher = self::findUsable($code, $purchaseType, $companyId, $planId, $billingCycle, $subtotal);
            $discount = self::discountFor($voucher, $subtotal);

            if ($subtotal - $discount < self::MIN_PAYABLE) {
                self::fail('Voucher tidak dapat dipakai: nominal setelah potongan kurang dari Rp'
                    . number_format(self::MIN_PAYABLE, 0, ',', '.') . '.');
            }
        }

        $dpp = $subtotal - $discount;
        $rate = TaxSettings::rate();
        $tax = TaxSettings::amount($dpp, $rate);

        return [
            'subtotal' => $subtotal,
            'voucher' => $voucher,
            'voucher_code' => $voucher?->code,
            'discount' => $discount,
            'dpp' => $dpp,
            'tax_name' => TaxSettings::name(),
            'tax_rate' => $rate,
            'tax' => $tax,
            'total' => $dpp + $tax,
        ];
    }

    /** Kolom payment_transactions untuk rincian voucher & pajak. */
    public static function columns(array $q): array
    {
        return [
            'voucher_id' => $q['voucher']?->id,
            'voucher_code' => $q['voucher_code'],
            'voucher_discount' => $q['discount'],
            'subtotal_amount' => $q['subtotal'],
            'tax_name' => $q['tax_rate'] > 0 ? $q['tax_name'] : null,
            'tax_rate' => $q['tax_rate'],
            'tax_amount' => $q['tax'],
            'gross_amount' => $q['total'],
        ];
    }

    /**
     * Line item DOKU harus berjumlah = total. Bila ada voucher, item digabung
     * menjadi satu baris harga setelah potongan (DOKU tidak menerima harga minus),
     * lalu pajak ditambahkan sebagai baris tersendiri.
     */
    public static function lineItems(array $items, array $q): array
    {
        if ($q['discount'] > 0) {
            $names = collect($items)->pluck('name')->implode(' + ');
            $items = [[
                'id' => 'ORDER',
                'name' => mb_substr($names . ' (voucher ' . $q['voucher_code'] . ')', 0, 255),
                'quantity' => 1,
                'price' => $q['dpp'],
            ]];
        }

        if ($q['tax'] > 0) {
            $items[] = [
                'id' => 'TAX',
                'name' => TaxSettings::label($q['tax_rate'], $q['tax_name']),
                'quantity' => 1,
                'price' => $q['tax'],
            ];
        }

        return $items;
    }

    public static function discountFor(Voucher $voucher, int $subtotal): int
    {
        if ($voucher->type === 'percent') {
            $discount = (int) floor($subtotal * (float) $voucher->value / 100);

            if ($voucher->max_discount !== null && (float) $voucher->max_discount > 0) {
                $discount = min($discount, (int) $voucher->max_discount);
            }
        } else {
            $discount = (int) $voucher->value;
        }

        return max(0, min($discount, $subtotal));
    }

    /**
     * Cari voucher & periksa semua syaratnya.
     *
     * @throws ValidationException
     */
    public static function findUsable(
        string $code,
        string $purchaseType,
        int $companyId,
        ?int $planId,
        ?string $billingCycle,
        int $subtotal
    ): Voucher {
        $voucher = Voucher::query()->where('code', strtoupper(trim($code)))->first();

        if (!$voucher || !$voucher->is_active) {
            self::fail('Kode voucher tidak ditemukan atau tidak aktif.');
        }
        if ($voucher->starts_at && $voucher->starts_at->isFuture()) {
            self::fail('Voucher baru berlaku mulai ' . $voucher->starts_at->translatedFormat('d M Y H:i') . '.');
        }
        if ($voucher->ends_at && $voucher->ends_at->isPast()) {
            self::fail('Voucher sudah berakhir.');
        }
        if ($voucher->applies_to && !in_array($purchaseType, $voucher->applies_to, true)) {
            self::fail('Voucher tidak berlaku untuk jenis pembelian ini.');
        }
        if ($voucher->plan_ids && $planId && !in_array($planId, array_map('intval', $voucher->plan_ids), true)) {
            self::fail('Voucher tidak berlaku untuk paket yang dipilih.');
        }
        if ($voucher->billing_cycle && $billingCycle && $voucher->billing_cycle !== $billingCycle) {
            self::fail('Voucher hanya berlaku untuk pembayaran ' . strtolower(Voucher::CYCLES[$voucher->billing_cycle] ?? $voucher->billing_cycle) . '.');
        }
        if ($voucher->min_purchase && $subtotal < (int) $voucher->min_purchase) {
            self::fail('Voucher berlaku untuk pembelian minimal Rp' . number_format((float) $voucher->min_purchase, 0, ',', '.') . '.');
        }

        // Transaksi pending milik perusahaan ini akan dipakai ulang / dibatalkan, jadi tidak dihitung.
        $used = fn ($q) => $q->whereIn('transaction_status', Voucher::USED_STATUSES)
            ->where(fn ($w) => $w->where('company_id', '!=', $companyId)->orWhere('transaction_status', '!=', 'pending'));

        if ($voucher->usage_limit && $used($voucher->transactions())->count() >= $voucher->usage_limit) {
            self::fail('Kuota voucher sudah habis.');
        }
        if ($voucher->per_company_limit
            && $used($voucher->transactions())->where('company_id', $companyId)->count() >= $voucher->per_company_limit) {
            self::fail('Voucher ini sudah pernah dipakai perusahaan Anda.');
        }

        return $voucher;
    }

    /** @throws ValidationException */
    protected static function fail(string $message): never
    {
        throw ValidationException::withMessages(['voucher_code' => $message]);
    }
}
