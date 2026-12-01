<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\CompanyBranding;
use App\Services\CompanyStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Throwable;

/**
 * Profil perusahaan (khusus Administrator): nama, alamat, dan logo
 * yang tampil di laporan PDF / PowerPoint serta aplikasi mobile.
 */
class CompanyProfileController extends Controller
{
    public function edit(): View
    {
        $company = Auth::user()->company;

        // Approval butuh minimal 2 orang berhak (pengaju tidak boleh menyetujui sendiri).
        $approvers = fn (string $permission) => \App\Models\User::query()
            ->where('company_id', $company->id)->where('status', 1)
            ->with('role.permissions')->get()
            ->filter(fn ($u) => $u->hasPermission($permission))
            ->count();

        return view('dashboard.company.edit', [
            'company' => $company,
            'logoUrl' => CompanyBranding::logoUrl($company),
            'assetApprovers' => $approvers('asset.request_approve'),
            'disposalApprovers' => $approvers('asset.dispose_approve'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $company = Auth::user()->company;

        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=64,min_height=32,max_width=6000,max_height=6000'],
            'remove_logo' => ['nullable', 'boolean'],
            'disposal_requires_approval' => ['nullable', 'boolean'],
            'asset_requires_approval' => ['nullable', 'boolean'],
            'asset_direct_max_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'maintenance_requires_confirmation' => ['nullable', 'boolean'],
            'maintenance_confirm_days' => ['nullable', 'integer', 'min:1', 'max:30'],
        ], [
            'company_name.required' => __('Nama perusahaan wajib diisi.'),
            'logo.image' => __('Logo harus berupa gambar.'),
            'logo.mimes' => __('Logo harus berformat PNG, JPG, atau WEBP.'),
            'logo.max' => __('Ukuran logo maksimal 2 MB.'),
            'logo.dimensions' => __('Ukuran gambar logo minimal 64 x 32 piksel.'),
        ]);

        $company->company_name = trim($data['company_name']);
        $company->address = isset($data['address']) ? trim($data['address']) : null;
        // Perubahan (lama -> baru) otomatis tercatat di Audit Trail karena model Company diaudit.
        $company->disposal_requires_approval = $request->boolean('disposal_requires_approval');
        $company->asset_requires_approval = $request->boolean('asset_requires_approval');
        $company->asset_direct_max_price = $request->filled('asset_direct_max_price') ? (float) $request->input('asset_direct_max_price') : null;
        // Konfirmasi pelapor hanya bisa diubah bila paket punya fiturnya (form tidak menampilkan isian ini).
        if (\App\Support\PlanFeatures::has((int) $company->id, \App\Support\PlanFeatures::MAINTENANCE_CONFIRMATION)) {
            $company->maintenance_requires_confirmation = $request->boolean('maintenance_requires_confirmation');
            $company->maintenance_confirm_days = (int) ($request->input('maintenance_confirm_days') ?: 3);
        }
        $company->save();

        try {
            if ($request->hasFile('logo')) {
                $check = CompanyStorage::checkUpload($company->id, [$request->file('logo')]);
                if (!$check['allowed']) {
                    return back()->withErrors(['logo' => $check['message']])->withInput();
                }

                CompanyBranding::store($company, $request->file('logo'));
            } elseif ($request->boolean('remove_logo')) {
                CompanyBranding::remove($company);
            }
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['logo' => 'Logo gagal diproses. Coba gunakan file PNG atau JPG lain.'])->withInput();
        }

        return redirect()->route('company.edit')->with('success', __('Profil perusahaan berhasil disimpan.'));
    }
}
