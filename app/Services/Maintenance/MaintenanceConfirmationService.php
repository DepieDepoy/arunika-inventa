<?php

namespace App\Services\Maintenance;

use App\Models\Company;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceRequestLog;
use App\Models\User;
use App\Support\PlanFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Konfirmasi pelapor (serah terima digital) setelah teknisi menyelesaikan request.
 *
 * Alur:
 *  1. Teknisi klik Complete → status tetap "completed" (seperti biasa), dan bila fitur
 *     aktif konfirmasi dibuka: confirmation_status = pending, batas N hari.
 *  2. Pelapor memilih:
 *       - Sesuai          → confirmed (tercatat siapa & kapan, pengganti tanda tangan).
 *       - Belum beres     → rejected + alasan; request lanjutan dibuat otomatis
 *                           (atau komplain ditempel ke request aktif aset tsb).
 *  3. Tidak ada jawaban sampai batas → auto_confirmed (perintah terjadwal).
 *
 * Aktif bila paket punya fitur `maintenance_confirmation` DAN perusahaan menyalakan
 * "Hasil perbaikan wajib dikonfirmasi pelapor" (bawaan OFF).
 */
class MaintenanceConfirmationService
{
    public function __construct(
        protected MaintenanceRequestNotifier $notifier
    ) {
    }

    public function enabledFor(?int $companyId): bool
    {
        if (!$companyId || !PlanFeatures::has($companyId, PlanFeatures::MAINTENANCE_CONFIRMATION)) {
            return false;
        }

        return (bool) Company::query()->whereKey($companyId)->value('maintenance_requires_confirmation');
    }

    /**
     * Dipanggil sesudah request diselesaikan (web & API mobile).
     * Request yang diselesaikan pelapornya sendiri tidak perlu dikonfirmasi.
     */
    public function open(MaintenanceRequest $request, User $handler): bool
    {
        if (
            !$request->requested_by
            || (int) $request->requested_by === (int) $handler->id
            || !$this->enabledFor((int) $request->company_id)
        ) {
            return false;
        }

        $days = max(1, (int) (Company::query()->whereKey($request->company_id)->value('maintenance_confirm_days') ?: 3));

        $request->forceFill([
            'confirmation_status' => 'pending',
            'confirmation_due_at' => now()->addDays($days),
            'confirmed_at' => null,
            'confirmed_by' => null,
            'confirmation_note' => null,
        ])->save();

        return true;
    }

    public function confirm(MaintenanceRequest $request, User $user): MaintenanceRequest
    {
        $request = DB::transaction(function () use ($request, $user) {
            $locked = $this->lockOwn($request, $user);

            $locked->forceFill([
                'confirmation_status' => 'confirmed',
                'confirmed_at' => now(),
                'confirmed_by' => $user->id,
            ])->save();

            return $locked;
        });

        $this->notifier->confirmationResult($request, $user, 'confirmed');

        return $request;
    }

    /**
     * Pelapor menyatakan belum beres. Request lanjutan dibuat agar tim maintenance
     * mengerjakan lagi; bila aset sudah punya request aktif, komplain ditempel di sana.
     */
    public function reject(MaintenanceRequest $request, User $user, string $note): MaintenanceRequest
    {
        $note = trim($note);

        if (mb_strlen($note) < 5) {
            throw ValidationException::withMessages([
                'note' => __('Jelaskan apa yang belum beres (minimal 5 karakter).'),
            ]);
        }

        [$original, $followUp, $created] = DB::transaction(function () use ($request, $user, $note) {
            $locked = $this->lockOwn($request, $user);

            $locked->forceFill([
                'confirmation_status' => 'rejected',
                'confirmed_at' => now(),
                'confirmed_by' => $user->id,
                'confirmation_note' => Str::limit($note, 1000, ''),
            ])->save();

            $active = MaintenanceRequest::query()
                ->where('company_id', $locked->company_id)
                ->where('asset_id', $locked->asset_id)
                ->whereIn('status', ['pending', 'in_progress'])
                ->lockForUpdate()
                ->first();

            $text = Str::limit(__('Lanjutan dari request #:p1 — belum beres: :p2', ['p1' => $locked->id, 'p2' => $note]), 1900, '');

            if ($active) {
                MaintenanceRequestLog::create([
                    'maintenance_request_id' => $active->id,
                    'user_id' => $user->id,
                    'note' => $text,
                ]);

                return [$locked, $active, false];
            }

            $followUp = MaintenanceRequest::create([
                'company_id' => $locked->company_id,
                'asset_id' => $locked->asset_id,
                'requested_by' => $user->id,
                'request_type' => $locked->request_type === 'maintenance' ? 'repair' : $locked->request_type,
                'description' => $text,
                'status' => 'pending',
                'follow_up_of_id' => $locked->id,
            ]);

            return [$locked, $followUp, true];
        });

        if ($created) {
            $this->notifier->created($followUp);
        }
        $this->notifier->confirmationResult($original, $user, 'rejected', $followUp);

        return $followUp;
    }

    /** Konfirmasi yang lewat batas waktu dianggap sesuai. */
    public function autoConfirmOverdue(): int
    {
        return MaintenanceRequest::query()
            ->where('confirmation_status', 'pending')
            ->whereNotNull('confirmation_due_at')
            ->where('confirmation_due_at', '<=', now())
            ->update([
                'confirmation_status' => 'auto_confirmed',
                'confirmed_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function pendingCountFor(User $user): int
    {
        return MaintenanceRequest::query()
            ->where('company_id', $user->company_id)
            ->where('requested_by', $user->id)
            ->where('status', 'completed')
            ->where('confirmation_status', 'pending')
            ->count();
    }

    protected function lockOwn(MaintenanceRequest $request, User $user): MaintenanceRequest
    {
        $locked = MaintenanceRequest::query()
            ->where('company_id', $user->company_id)
            ->whereKey($request->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ((int) $locked->requested_by !== (int) $user->id) {
            abort(403, __('Hanya pelapor yang dapat mengonfirmasi hasil pekerjaan ini.'));
        }

        if (!$locked->awaitingConfirmation()) {
            throw ValidationException::withMessages([
                'request' => __('Pekerjaan ini sudah dikonfirmasi sebelumnya.'),
            ]);
        }

        return $locked;
    }
}
