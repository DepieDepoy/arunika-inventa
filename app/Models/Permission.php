<?php

namespace App\Models;
use App\Models\Role;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model
{
    protected $fillable = [
        'permission_name',
        'permission_code',
        'module',
        'action',
        'description',
    ];

    /**
     * Keterangan efek izin di aplikasi mobile (ditampilkan di halaman Role › Permission).
     * Aplikasi membaca izin, bukan nama role — role baru (mis. "Montir") cukup dicentang izinnya.
     */
    public const MOBILE_HINTS = [
        'maintenance.view' => 'Mobile: tab Maintenance — melihat permintaan perbaikan di cabangnya.',
        'maintenance.edit' => 'Mobile: peran teknisi — ambil, kerjakan & selesaikan permintaan, termasuk mengisi checklist (bila ada template). Berlaku untuk role apa pun selain Administrator, mis. Teknisi atau Montir.',
        'maintenance.checklist' => 'Web: mengelola template checklist. Tidak diperlukan untuk mengisi checklist di mobile (cukup izin Edit Maintenance).',
        'report.view' => 'Mobile: grafik & ringkasan aset di Beranda serta tab Laporan. Cocok untuk Manager/Supervisor.',
        'report.export' => 'Mobile: tombol unduh laporan Excel.',
    ];

    public function mobileHint(): ?string
    {
        $hint = self::MOBILE_HINTS[$this->permission_code] ?? null;

        return $hint ? __($hint) : null;
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            'role_permissions',
            'permission_id',
            'role_id'
        );
    }
}