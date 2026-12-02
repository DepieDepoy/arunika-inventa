<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Voucher;
use App\Services\Backoffice\BackofficeAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Backoffice > Voucher: kode potongan (persentase / nominal) untuk pembelian paket.
 * Pelanggan memasukkan kode di halaman Langganan sebelum bayar. Khusus Super Admin.
 */
class VoucherController extends Controller
{
    public function index(): View
    {
        $vouchers = Voucher::query()
            ->withCount(['transactions as paid_count' => fn ($q) => $q->whereIn('transaction_status', ['success', 'settlement', 'capture', 'paid'])])
            ->withSum(['transactions as paid_discount' => fn ($q) => $q->whereIn('transaction_status', ['success', 'settlement', 'capture', 'paid'])], 'voucher_discount')
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->get();

        return view('backoffice.vouchers.index', [
            'vouchers' => $vouchers,
            'plans' => $this->plans(),
        ]);
    }

    public function edit(Voucher $voucher): View
    {
        return view('backoffice.vouchers.edit', [
            'voucher' => $voucher,
            'plans' => $this->plans(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $voucher = Voucher::create($this->validated($request) + ['created_by' => auth('backoffice')->id()]);

        BackofficeAudit::log('voucher.created', "Membuat voucher {$voucher->code} ({$voucher->label()})", null, $voucher->toArray());

        return redirect()->route('backoffice.vouchers.index')->with('success', "Voucher {$voucher->code} dibuat.");
    }

    public function update(Request $request, Voucher $voucher): RedirectResponse
    {
        $old = $voucher->toArray();
        $voucher->update($this->validated($request, $voucher));

        BackofficeAudit::log('voucher.updated', "Mengubah voucher {$voucher->code}", $old, $voucher->fresh()->toArray());

        return redirect()->route('backoffice.vouchers.index')->with('success', "Voucher {$voucher->code} diperbarui.");
    }

    public function toggle(Voucher $voucher): RedirectResponse
    {
        $voucher->forceFill(['is_active' => !$voucher->is_active])->save();

        BackofficeAudit::log('voucher.toggled', ($voucher->is_active ? 'Mengaktifkan' : 'Menonaktifkan') . " voucher {$voucher->code}");

        return back()->with('success', "Voucher {$voucher->code} " . ($voucher->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    /** Hapus hanya bila belum pernah dipakai; selain itu cukup dinonaktifkan. */
    public function destroy(Voucher $voucher): RedirectResponse
    {
        if ($voucher->transactions()->exists()) {
            return back()->withErrors(['voucher' => "Voucher {$voucher->code} sudah pernah dipakai, jadi tidak bisa dihapus. Nonaktifkan saja."]);
        }

        $code = $voucher->code;
        $voucher->delete();

        BackofficeAudit::log('voucher.deleted', "Menghapus voucher {$code}");

        return back()->with('success', "Voucher {$code} dihapus.");
    }

    protected function plans()
    {
        return Plan::query()->where('plan_code', '!=', 'FREE')->orderBy('price_monthly')->get(['id', 'plan_name']);
    }

    protected function validated(Request $request, ?Voucher $voucher = null): array
    {
        // Nilai nominal tampil bertitik ribuan (data-money); persen boleh pakai koma (12,5).
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
            'value' => \App\Http\Middleware\NormalizeMoneyInput::toNumber((string) $request->input('value')),
        ]);

        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('vouchers', 'code')->ignore($voucher?->id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(Voucher::TYPES))],
            'value' => ['required', 'numeric', 'min:1', $request->input('type') === 'percent' ? 'max:100' : 'max:10000000000'],
            'max_discount' => ['nullable', 'numeric', 'min:1'],
            'min_purchase' => ['nullable', 'numeric', 'min:0'],
            'applies_to' => ['nullable', 'array'],
            'applies_to.*' => [Rule::in(array_keys(Voucher::PURCHASE_TYPES))],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'exists:plans,id'],
            'billing_cycle' => ['nullable', Rule::in(array_keys(Voucher::CYCLES))],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_company_limit' => ['nullable', 'integer', 'min:1'],
        ], [
            'code.required' => 'Kode voucher wajib diisi.',
            'code.regex' => 'Kode hanya boleh huruf, angka, - dan _ (tanpa spasi).',
            'code.unique' => 'Kode voucher sudah dipakai.',
            'name.required' => 'Nama voucher wajib diisi.',
            'value.required' => 'Nilai potongan wajib diisi.',
            'value.max' => 'Persentase maksimal 100%.',
            'ends_at.after' => 'Tanggal berakhir harus setelah tanggal mulai.',
        ]);

        $all = fn (?array $picked, array $options) => !$picked || count(array_unique($picked)) >= count($options) ? null : array_values(array_unique($picked));

        $data['applies_to'] = $all($data['applies_to'] ?? null, Voucher::PURCHASE_TYPES);
        $data['plan_ids'] = isset($data['plan_ids']) && $data['plan_ids'] ? array_values(array_unique(array_map('intval', $data['plan_ids']))) : null;
        $data['billing_cycle'] = $data['billing_cycle'] ?? null;
        $data['max_discount'] = $data['type'] === 'percent' ? ($data['max_discount'] ?? null) : null;
        $data['is_active'] = $request->boolean('is_active', $voucher === null ? true : $voucher->is_active);

        return $data;
    }
}
