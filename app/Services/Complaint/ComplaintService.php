<?php

namespace App\Services\Complaint;

use App\Models\Company;
use App\Models\Complaint;
use App\Models\ComplaintPoint;
use App\Models\User;
use App\Notifications\GlobalNotification;
use App\Services\CompanyStorage;
use App\Support\BranchAccess;
use App\Support\NotificationText;
use App\Support\PlanFeatures;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * QR Keluhan: laporan publik masuk ke cabang (dan PT) pemilik titik QR.
 *
 * Penerima notifikasi = user aktif yang punya izin complaint.view dan boleh mengakses
 * cabang tersebut (admin cabang, admin PT, holding, teknisi cabang). Bila tidak ada,
 * Administrator cabang / Kantor Pusat.
 */
class ComplaintService
{
    public const TYPE = 'complaint';

    /** Titik QR bisa dipakai publik? (paket punya fitur, perusahaan & titik aktif) */
    public function pointAvailable(?ComplaintPoint $point): bool
    {
        if (!$point || !$point->is_active) {
            return false;
        }

        $company = Company::query()->find($point->company_id);

        return $company
            && (int) $company->status === 1
            && PlanFeatures::has((int) $point->company_id, PlanFeatures::PUBLIC_COMPLAINT);
    }

    /**
     * @param array{kind: string, description: string, reporter_name?: ?string, reporter_phone?: ?string} $data
     */
    public function submit(ComplaintPoint $point, array $data, ?UploadedFile $photo, ?string $ip, ?string $userAgent): Complaint
    {
        $photoPath = null;

        if ($photo) {
            $check = CompanyStorage::checkUpload((int) $point->company_id, [$photo]);
            if (!$check['allowed']) {
                throw ValidationException::withMessages(['photo' => __('Foto tidak dapat diterima saat ini. Kirim laporan tanpa foto.')]);
            }

            $code = Company::query()->whereKey($point->company_id)->value('company_code') ?: 'company';
            $photoPath = $photo->storeAs(
                'documents/' . $code . '/complaints/' . now()->format('Y/m'),
                Str::random(32) . '.' . strtolower($photo->getClientOriginalExtension() ?: 'jpg'),
                'public'
            );
        }

        try {
            $complaint = DB::transaction(function () use ($point, $data, $photoPath, $ip, $userAgent) {
                DB::table('companies')->where('id', $point->company_id)->lockForUpdate()->value('id');

                return Complaint::create([
                    'company_id' => $point->company_id,
                    'branch_id' => $point->branch_id,
                    'complaint_point_id' => $point->id,
                    'ticket_no' => $this->nextTicketNo((int) $point->company_id),
                    'tracking_token' => Str::lower(Str::random(40)),
                    'kind' => $data['kind'],
                    'description' => trim($data['description']),
                    'photo_path' => $photoPath,
                    'reporter_name' => filled($data['reporter_name'] ?? null) ? Str::limit(trim($data['reporter_name']), 120, '') : null,
                    'reporter_phone' => filled($data['reporter_phone'] ?? null) ? Str::limit(trim($data['reporter_phone']), 30, '') : null,
                    'status' => 'new',
                    'ip_address' => $ip,
                    'user_agent' => $userAgent ? Str::limit($userAgent, 250, '') : null,
                ]);
            });
        } catch (Throwable $e) {
            if ($photoPath) {
                @unlink(storage_path('app/public/' . $photoPath));
            }
            throw $e;
        }

        $this->notifyNew($complaint->load('point.location', 'branch'));

        return $complaint;
    }

    /** Ubah status oleh petugas: in_progress | resolved | rejected (+ catatan untuk pelapor). */
    public function updateStatus(Complaint $complaint, User $by, string $status, ?string $note): Complaint
    {
        if (!array_key_exists($status, Complaint::STATUSES) || $status === 'new') {
            throw ValidationException::withMessages(['status' => __('Status tidak valid.')]);
        }
        if (in_array($status, ['resolved', 'rejected'], true) && mb_strlen(trim((string) $note)) < 5) {
            throw ValidationException::withMessages(['resolution_note' => __('Tulis tindak lanjut / alasan (minimal 5 karakter). Catatan ini dilihat pelapor.')]);
        }

        $complaint->forceFill([
            'status' => $status,
            'handled_by' => $by->id,
            'handled_at' => $complaint->handled_at ?? now(),
            'resolution_note' => filled($note) ? Str::limit(trim((string) $note), 2000, '') : $complaint->resolution_note,
            'resolved_at' => in_array($status, ['resolved', 'rejected'], true) ? now() : null,
        ])->save();

        return $complaint;
    }

    /** Penerima laporan baru untuk cabang tertentu. */
    public function recipients(int $companyId, int $branchId): Collection
    {
        $users = User::query()
            ->where('company_id', $companyId)
            ->where('status', 1)
            ->with(['role.permissions', 'branch'])
            ->get()
            ->filter(fn (User $u) => $u->hasPermission('complaint.view') && BranchAccess::canAccessBranch($branchId, $u))
            ->values();

        return $users->isNotEmpty() ? $users : BranchAccess::administrators($companyId, $branchId);
    }

    protected function notifyNew(Complaint $complaint): void
    {
        try {
            $where = trim(($complaint->branch?->branch_name ?? '') . ($complaint->point ? ' · ' . $complaint->point->name : ''), ' ·');

            foreach ($this->recipients((int) $complaint->company_id, (int) $complaint->branch_id) as $user) {
                BranchAccess::flush();
                $user->notify(new GlobalNotification(
                    type: self::TYPE,
                    title: $complaint->kind === 'unsafe'
                        ? NotificationText::make('Laporan kondisi tidak aman: :no', ['no' => $complaint->ticket_no])
                        : NotificationText::make('Keluhan baru: :no', ['no' => $complaint->ticket_no]),
                    message: NotificationText::make(':where — :text', ['where' => $where, 'text' => Str::limit($complaint->description, 120)]),
                    url: route('complaints.index', ['status' => 'new'], false),
                    extra: ['complaint_id' => $complaint->id, 'kind' => $complaint->kind, 'branch_id' => $complaint->branch_id],
                ));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected function nextTicketNo(int $companyId): string
    {
        $prefix = 'KL-' . now()->format('Ym') . '-';
        $last = Complaint::query()->where('company_id', $companyId)->where('ticket_no', 'like', $prefix . '%')->orderByDesc('ticket_no')->value('ticket_no');

        return $prefix . str_pad((string) (($last ? (int) substr($last, strlen($prefix)) : 0) + 1), 4, '0', STR_PAD_LEFT);
    }
}
