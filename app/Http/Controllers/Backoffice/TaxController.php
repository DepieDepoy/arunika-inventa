<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Services\Backoffice\BackofficeAudit;
use App\Services\Billing\TaxSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Backoffice > Pengaturan > Pajak: tarif pajak (PPN) yang ditambahkan saat
 * pelanggan membeli paket / upgrade / tambah kapasitas. Khusus Super Admin.
 * Perubahan hanya berlaku untuk transaksi baru.
 */
class TaxController extends Controller
{
    public function edit(): View
    {
        return view('backoffice.settings.tax', ['s' => TaxSettings::all()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:30'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [
            'name.required' => 'Nama pajak wajib diisi.',
            'rate.required' => 'Tarif pajak wajib diisi.',
            'rate.max' => 'Tarif pajak maksimal 100%.',
        ]);

        $old = TaxSettings::all();
        $enabled = $request->boolean('enabled');
        $rate = round((float) $data['rate'], 2);

        TaxSettings::save($enabled, $rate, trim($data['name']), auth('backoffice')->id());

        BackofficeAudit::log(
            'tax.settings',
            'Mengubah pajak pembelian: ' . ($enabled ? TaxSettings::label($rate, trim($data['name'])) : 'NONAKTIF'),
            $old,
            ['enabled' => $enabled, 'rate' => $rate, 'name' => trim($data['name'])]
        );

        return back()->with('success', 'Pengaturan pajak disimpan. Berlaku untuk transaksi baru.');
    }
}
