<?php

namespace App\Services\Approval;

use App\Models\ApprovalStep;
use App\Models\Company;
use App\Models\Department;
use App\Models\JobLevel;
use App\Models\User;
use App\Support\PlanFeatures;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Approval berjenjang mengikuti rantai atasan.
 *
 * Aturan per proses berupa daftar tahap, tiap tahap punya "minimal level".
 * Penyetuju dicari dengan berjalan naik di rantai atasan pengaju:
 *  - tiap tahap mengambil atasan PERTAMA (di atas penyetuju tahap sebelumnya)
 *    yang levelnya >= syarat tahap; level yang terlalu rendah dilewati.
 *  - atasan kosong → mulai dari kepala departemen pengaju.
 *  - rantai habis → level tertinggi di perusahaan; bila orang itu sudah ikut
 *    menyetujui, tahap dilewati (tidak ada orang lain di atasnya).
 *  - pengaju tidak pernah menyetujui pengajuannya sendiri, satu orang dihitung sekali.
 *  - user nonaktif dilewati.
 *
 * Penyetuju dikunci saat pengajuan dibuat, sehingga perubahan struktur setelahnya
 * tidak mengubah pengajuan yang sedang berjalan.
 */
class ApprovalChain
{
    public const MAX_DEPTH = 30;

    /** Approval berjenjang dipakai untuk proses ini? (fitur paket + aturan sudah diisi). */
    public function enabledFor(Company $company, string $process): bool
    {
        return PlanFeatures::has((int) $company->id, PlanFeatures::APPROVAL_CHAIN)
            && count($company->approvalSteps($process)) > 0;
    }

    /**
     * Tentukan penyetuju tiap tahap.
     *
     * @param  array<int, int>  $minLevelIds
     * @return array<int, array{user: User, level: ?JobLevel, reason: string}>
     */
    public function resolve(User $requester, array $minLevelIds): array
    {
        $companyId = (int) $requester->company_id;
        $levels = JobLevel::query()->where('company_id', $companyId)->get()->keyBy('id');
        $rank = fn (?User $u) => $u && $u->job_level_id && $levels->has($u->job_level_id) ? (int) $levels[$u->job_level_id]->rank : 0;

        $chain = $this->superiorChain($requester);
        $used = [(int) $requester->id => true];
        $result = [];
        $index = 0;

        foreach ($minLevelIds as $levelId) {
            $level = $levels->get((int) $levelId);
            if (!$level) {
                continue; // level sudah dihapus → tahap diabaikan
            }

            $pick = null;
            for (; $index < count($chain); $index++) {
                [$candidate, $reason] = $chain[$index];
                if (isset($used[$candidate->id]) || (int) $candidate->status !== 1) {
                    continue;
                }
                if ($rank($candidate) >= $level->rank) {
                    $pick = [$candidate, $reason];
                    $index++;
                    break;
                }
            }

            if (!$pick) {
                $top = $this->topLevelUser($companyId, $levels, $used);
                if (!$top) {
                    continue;
                }
                $pick = [$top, 'top_level'];
                $index = count($chain); // tidak ada lagi di atas level tertinggi
            }

            $used[(int) $pick[0]->id] = true;
            $result[] = ['user' => $pick[0], 'level' => $level, 'reason' => $pick[1]];
        }

        return $result;
    }

    /**
     * Rantai atasan pengaju (urut dari yang terdekat).
     *
     * @return array<int, array{0: User, 1: string}>
     */
    public function superiorChain(User $requester): array
    {
        $chain = [];
        $seen = [(int) $requester->id => true];
        $current = $requester->superior_id ? User::query()->where('company_id', $requester->company_id)->find($requester->superior_id) : null;
        $reason = 'chain';

        // Tanpa atasan → kepala departemen; bila kosong, kepala departemen induk (mis. HSE → HR).
        $departmentId = $current ? null : $requester->department_id;
        $guard = 0;
        while ($departmentId && $guard++ < 20) {
            $department = Department::query()->where('company_id', $requester->company_id)->find($departmentId, ['id', 'parent_id', 'head_user_id']);
            if (!$department) {
                break;
            }
            if ($department->head_user_id && (int) $department->head_user_id !== (int) $requester->id) {
                $current = User::query()->where('company_id', $requester->company_id)->find($department->head_user_id);
                $reason = 'department_head';
                break;
            }
            $departmentId = $department->parent_id;
        }

        while ($current && !isset($seen[$current->id]) && count($chain) < self::MAX_DEPTH) {
            $chain[] = [$current, $reason];
            $seen[$current->id] = true;
            $reason = 'chain';
            $current = $current->superior_id ? User::query()->where('company_id', $requester->company_id)->find($current->superior_id) : null;
        }

        return $chain;
    }

    /** User aktif dengan level tertinggi di perusahaan yang belum dipakai. */
    protected function topLevelUser(int $companyId, Collection $levels, array $used): ?User
    {
        $top = $levels->sortByDesc('rank')->first();
        if (!$top) {
            return null;
        }

        $topLevelIds = $levels->where('rank', $top->rank)->keys()->all();

        return User::query()
            ->where('company_id', $companyId)
            ->where('status', 1)
            ->whereIn('job_level_id', $topLevelIds)
            ->whereNotIn('id', array_keys($used))
            ->orderBy('id')
            ->first();
    }

    /**
     * Buat baris tahap untuk pengajuan. Tahap 1 langsung "pending".
     *
     * @param  array<int, array{user: User, level: ?JobLevel, reason: string}>  $resolved
     */
    public function start(Model $approvable, int $companyId, array $resolved): Collection
    {
        $steps = collect();

        foreach (array_values($resolved) as $i => $row) {
            $steps->push(ApprovalStep::create([
                'company_id' => $companyId,
                'approvable_type' => $approvable->getMorphClass(),
                'approvable_id' => $approvable->getKey(),
                'step_no' => $i + 1,
                'approver_id' => $row['user']->id,
                'min_level_id' => $row['level']?->id,
                'approver_level' => $row['user']->jobLevel?->name,
                'reason' => $row['reason'],
                'status' => $i === 0 ? ApprovalStep::PENDING : ApprovalStep::WAITING,
            ]));
        }

        return $steps;
    }

    public function steps(Model $approvable): Collection
    {
        return ApprovalStep::query()
            ->where('approvable_type', $approvable->getMorphClass())
            ->where('approvable_id', $approvable->getKey())
            ->with(['approver:id,name,job_title', 'minLevel:id,name'])
            ->orderBy('step_no')
            ->get();
    }

    public function hasSteps(Model $approvable): bool
    {
        return ApprovalStep::query()
            ->where('approvable_type', $approvable->getMorphClass())
            ->where('approvable_id', $approvable->getKey())
            ->exists();
    }

    public function current(Model $approvable): ?ApprovalStep
    {
        return ApprovalStep::query()
            ->where('approvable_type', $approvable->getMorphClass())
            ->where('approvable_id', $approvable->getKey())
            ->where('status', ApprovalStep::PENDING)
            ->orderBy('step_no')
            ->first();
    }

    /**
     * Setujui tahap yang sedang berjalan. Panggil di dalam transaksi.
     *
     * @return ApprovalStep|null tahap berikutnya (null = semua tahap selesai)
     */
    public function approveCurrent(Model $approvable, User $user, ?string $note): ?ApprovalStep
    {
        $step = $this->lockedCurrent($approvable, $user);

        $step->update(['status' => ApprovalStep::APPROVED, 'decided_by' => $user->id, 'decided_at' => now(), 'note' => $this->clean($note)]);

        $next = ApprovalStep::query()
            ->where('approvable_type', $approvable->getMorphClass())
            ->where('approvable_id', $approvable->getKey())
            ->where('status', ApprovalStep::WAITING)
            ->orderBy('step_no')
            ->first();

        $next?->update(['status' => ApprovalStep::PENDING]);

        return $next;
    }

    /** Tolak di tahap yang sedang berjalan; tahap lain dibatalkan. Panggil di dalam transaksi. */
    public function rejectCurrent(Model $approvable, User $user, string $note): ApprovalStep
    {
        $step = $this->lockedCurrent($approvable, $user);

        $step->update(['status' => ApprovalStep::REJECTED, 'decided_by' => $user->id, 'decided_at' => now(), 'note' => $this->clean($note)]);
        $this->cancelOpen($approvable);

        return $step;
    }

    /** Tahap yang belum diputuskan dibatalkan (pengajuan ditarik / ditolak). */
    public function cancelOpen(Model $approvable): void
    {
        ApprovalStep::query()
            ->where('approvable_type', $approvable->getMorphClass())
            ->where('approvable_id', $approvable->getKey())
            ->whereIn('status', [ApprovalStep::WAITING, ApprovalStep::PENDING])
            ->update(['status' => ApprovalStep::CANCELLED, 'updated_at' => now()]);
    }

    /** Jumlah tahap yang menunggu keputusan user ini. */
    public function pendingCountFor(User $user): int
    {
        return ApprovalStep::query()
            ->where('company_id', $user->company_id)
            ->where('approver_id', $user->id)
            ->where('status', ApprovalStep::PENDING)
            ->count();
    }

    protected function lockedCurrent(Model $approvable, User $user): ApprovalStep
    {
        $step = ApprovalStep::query()
            ->where('approvable_type', $approvable->getMorphClass())
            ->where('approvable_id', $approvable->getKey())
            ->where('status', ApprovalStep::PENDING)
            ->orderBy('step_no')
            ->lockForUpdate()
            ->first();

        if (!$step) {
            throw ValidationException::withMessages(['request' => __('Pengajuan ini sudah diputuskan sebelumnya.')]);
        }

        if ((int) $step->approver_id !== (int) $user->id) {
            $name = $step->approver?->name ?? '-';
            throw ValidationException::withMessages(['request' => __('Tahap ini menunggu keputusan :p1.', ['p1' => $name])]);
        }

        return $step;
    }

    protected function clean(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : Str::limit($note, 490, '');
    }
}
