<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Aturan akses multi-cabang.
 *
 * - Role sama untuk semua cabang; setiap user punya cabang (Kantor Pusat / Surabaya / ...).
 * - Administrator di Kantor Pusat melihat SEMUA cabang (bisa memfilter per cabang).
 * - User lain — termasuk Administrator di cabang — hanya melihat data cabangnya:
 *   aset, user, maintenance, mutasi, audit, laporan.
 * - Teknisi juga melihat aset cabang yang DILAYANINYA: cabang tanpa teknisi
 *   otomatis dilayani teknisi Kantor Pusat, atau sesuai pengaturan
 *   "Maintenance ditangani oleh" (branches.service_branch_id).
 *
 * - Multi-PT (fitur paket `multi_entity`): Administrator di cabang yang ditandai
 *   "kantor induk PT" (branches.is_entity) melihat cabang itu + semua cabang di bawahnya
 *   (branches.parent_id). Lihat restrictedBranchIds().
 *
 * Pembatasan aset diterapkan otomatis lewat global scope (App\Models\Scopes\BranchScope).
 */
final class BranchAccess
{
    /** Cache per request. */
    private static array $headOffice = [];
    private static array $serviceMap = [];
    private static array $seesAll = [];
    private static array $accessible = [];
    private static array $scope = [];

    /**
     * Boleh melihat semua cabang?
     */
    public static function seesAll(?User $user = null): bool
    {
        $user ??= Auth::user();

        if (!$user instanceof User) {
            return true; // proses sistem (queue, console)
        }

        return self::$seesAll[$user->id . ':' . $user->role_id . ':' . $user->branch_id] ??= $user->isCompanyAdmin();
    }

    /**
     * Cabang yang membatasi user ini, atau NULL bila boleh melihat semua.
     */
    public static function restrictedBranchId(?User $user = null): ?int
    {
        $user ??= Auth::user();

        if (!$user instanceof User || self::seesAll($user)) {
            return null;
        }

        return (int) ($user->branch_id ?: self::headOffice((int) $user->company_id)->id);
    }

    public static function isRestricted(?User $user = null): bool
    {
        return self::restrictedBranchId($user) !== null;
    }

    /**
     * Semua cabang yang boleh dilihat & dikelola user (data user, lokasi, audit,
     * mutasi, laporan). NULL = semua cabang (Administrator Kantor Pusat).
     *  - user biasa / Administrator cabang : [cabangnya]
     *  - Administrator kantor induk PT      : [kantor induk + seluruh cabang di bawahnya]
     *
     * @return array<int>|null
     */
    public static function restrictedBranchIds(?User $user = null): ?array
    {
        $user ??= Auth::user();
        $own = self::restrictedBranchId($user);

        if ($own === null) {
            return null;
        }

        $key = $user->id . ':' . $user->role_id . ':' . $own;

        return self::$scope[$key] ??= self::entityBranchIds($user, $own) ?? [$own];
    }

    /**
     * Cabang tetap user (form tidak menampilkan pilihan cabang), atau NULL bila user
     * boleh memilih (kantor pusat / Administrator kantor induk PT).
     */
    public static function fixedBranchId(?User $user = null): ?int
    {
        $ids = self::restrictedBranchIds($user);

        return $ids !== null && count($ids) === 1 ? $ids[0] : null;
    }

    /** Administrator kantor induk PT (melihat beberapa cabang, bukan semua). */
    public static function isEntityAdmin(?User $user = null): bool
    {
        $ids = self::restrictedBranchIds($user);

        return $ids !== null && count($ids) > 1;
    }

    /**
     * Audit trail: Administrator cabang / PT hanya melihat aktivitas user di cakupannya
     * (aktivitas sistem tanpa user hanya untuk Kantor Pusat).
     */
    public static function scopeAuditLogs(Builder $query, ?User $user = null): Builder
    {
        $ids = self::restrictedBranchIds($user);

        return $ids === null ? $query : $query->whereIn('user_id', fn ($q) => $q->select('id')->from('users')->whereIn('branch_id', $ids));
    }

    /** Terapkan cakupan cabang user ke query (kolom branch_id). */
    public static function scopeBranches(Builder|\Illuminate\Database\Query\Builder $query, ?User $user = null, string $column = 'branch_id'): mixed
    {
        $ids = self::restrictedBranchIds($user);

        return $ids === null ? $query : $query->whereIn($column, $ids);
    }

    /**
     * Cabang milik PT: cabang induk + seluruh turunannya (parent_id), dalam perusahaan yang sama.
     *
     * @return array<int>
     */
    public static function descendantIds(int $companyId, int $rootId): array
    {
        $children = Branch::query()->where('company_id', $companyId)->whereNotNull('parent_id')
            ->pluck('parent_id', 'id')->map(fn ($p) => (int) $p)->all();

        $ids = [$rootId];
        for ($i = 0; $i < count($ids) && $i < 5000; $i++) {
            foreach ($children as $id => $parent) {
                if ($parent === $ids[$i] && !in_array((int) $id, $ids, true)) {
                    $ids[] = (int) $id;
                }
            }
        }

        return $ids;
    }

    /**
     * Urutkan cabang sebagai pohon untuk tampilan Multi-PT:
     *   Kantor Pusat (holding) → cabang holding → PT B → cabang PT B → PT C → ...
     * Setiap item diberi atribut:
     *   tree_depth  : 0 = holding / PT teratas, 1+ = di bawahnya
     *   entity_id   : id kantor induk PT (holding = id Kantor Pusat)
     *   entity_name : nama PT (nama resmi bila diisi)
     *
     * @param Collection<int, Branch> $branches
     * @return Collection<int, Branch>
     */
    public static function asTree(Collection $branches): Collection
    {
        if ($branches->isEmpty()) {
            return $branches;
        }

        $companyId = (int) $branches->first()->company_id;
        $all = Branch::query()->where('company_id', $companyId)->get(['id', 'company_id', 'parent_id', 'is_entity', 'is_head_office', 'branch_name', 'legal_name'])->keyBy('id');
        $hq = self::headOffice($companyId);

        $entityOf = function (int $id) use ($all, $hq): Branch {
            $node = $all[$id] ?? null;
            for ($i = 0; $node && $i < 50; $i++) {
                if ($node->is_entity || $node->is_head_office) {
                    return $node;
                }
                $node = $node->parent_id ? ($all[$node->parent_id] ?? null) : null;
            }

            return $all[$hq->id] ?? $hq;
        };

        $present = $branches->keyBy('id');
        $children = $branches->groupBy(fn ($b) => $b->parent_id && $present->has($b->parent_id) ? (int) $b->parent_id : 0);
        $sort = fn (Collection $items) => $items->sortBy([
            fn ($a, $b) => $b->is_head_office <=> $a->is_head_office,
            fn ($a, $b) => $a->is_entity <=> $b->is_entity, // cabang dulu, lalu PT
            fn ($a, $b) => strnatcasecmp($a->branch_name, $b->branch_name),
        ]);

        $out = collect();
        $walk = function (Collection $items, int $depth) use (&$walk, &$out, $children, $sort, $entityOf, $hq, $present) {
            foreach ($sort($items) as $branch) {
                $entity = $entityOf((int) $branch->id);
                $branch->setAttribute('tree_depth', $depth);
                $branch->setAttribute('entity_id', (int) $entity->id);
                $branch->setAttribute('entity_name', Branch::nameOfEntity($entity));
                $out->push($branch);

                // Cabang holding tanpa induk tampil di bawah Kantor Pusat.
                $kids = $children->get((int) $branch->id, collect());
                if ($branch->is_head_office) {
                    $kids = $kids->merge($children->get(0, collect())->reject(fn ($b) => $b->is_head_office || $b->is_entity));
                }
                $walk($kids, $depth + 1);
            }
        };

        $roots = $children->get(0, collect());
        $walk($present->has($hq->id) ? $roots->filter(fn ($b) => $b->is_head_office || $b->is_entity) : $roots, 0);

        // Pengaman: cabang yang belum tercetak (data tidak lazim) tetap tampil di akhir.
        $branches->reject(fn ($b) => $out->contains('id', $b->id))->each(function ($b) use (&$out, $entityOf) {
            $entity = $entityOf((int) $b->id);
            $b->setAttribute('tree_depth', 0);
            $b->setAttribute('entity_id', (int) $entity->id);
            $b->setAttribute('entity_name', Branch::nameOfEntity($entity));
            $out->push($b);
        });

        return $out->values();
    }

    /** asTree() bila perusahaan memakai Multi-PT; selain itu daftar apa adanya. */
    public static function treeIfMulti(Collection $branches): Collection
    {
        $first = $branches->first();

        if (!$first || !PlanFeatures::has((int) $first->company_id, PlanFeatures::MULTI_ENTITY)) {
            return $branches;
        }

        return $branches->first()->getAttribute('entity_id') !== null ? $branches : self::asTree($branches);
    }

    /**
     * Cakupan user untuk aplikasi (GET /me → user.scope):
     *  level all    : Administrator Kantor Pusat (holding) — semua PT & cabang, branch_ids null
     *  level entity : Administrator kantor induk PT — PT itu + cabang di bawahnya
     *  level branch : user lain — cabangnya sendiri
     */
    public static function scopeInfo(User $user): array
    {
        $ids = self::restrictedBranchIds($user);
        $level = $ids === null ? 'all' : (count($ids) > 1 ? 'entity' : 'branch');
        $own = $user->branch_id ? Branch::query()->where('company_id', $user->company_id)->find($user->branch_id) : null;
        $entity = $level === 'entity'
            ? Branch::query()->where('company_id', $user->company_id)->find(self::restrictedBranchId($user))
            : ($own?->entity() ?? self::headOffice((int) $user->company_id));

        return [
            'level' => $level,
            'entity_id' => $entity ? (int) $entity->id : null,
            'entity_name' => $entity ? Branch::nameOfEntity($entity) : null,
            'branch_ids' => $ids,
        ];
    }

    /**
     * Cabang milik satu PT (untuk filter "semua cabang PT B").
     *  - holding (Kantor Pusat) : Kantor Pusat + cabang yang tidak berada di bawah PT lain
     *  - anak PT                : kantor induk PT + seluruh turunannya
     *
     * @return array<int>
     */
    public static function entityMemberIds(int $companyId, int $entityId): array
    {
        if ($entityId === (int) self::headOffice($companyId)->id) {
            return self::asTree(Branch::query()->where('company_id', $companyId)->get())
                ->filter(fn ($b) => (int) $b->entity_id === $entityId)
                ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        }

        return self::descendantIds($companyId, $entityId);
    }

    /**
     * Daftar PT dalam cakupan user (fitur Multi-PT), masing-masing dengan cabangnya.
     * Kosong bila perusahaan tidak memakai Multi-PT atau user hanya melihat satu cabang.
     *
     * @return array<int, array{id:int, name:string, branch_name:string, is_head_office:bool, branch_ids:array<int>}>
     */
    public static function entities(User $user): array
    {
        $companyId = (int) $user->company_id;
        $scope = self::restrictedBranchIds($user);

        if (!PlanFeatures::has($companyId, PlanFeatures::MULTI_ENTITY) || ($scope !== null && count($scope) < 2)) {
            return [];
        }

        $hq = self::headOffice($companyId);

        return Branch::query()->where('company_id', $companyId)
            ->where(fn ($q) => $q->where('is_entity', true)->orWhere('id', $hq->id))
            ->when($scope !== null, fn ($q) => $q->whereKey($scope))
            ->orderByDesc('is_head_office')->orderBy('branch_name')
            ->get()
            ->map(function (Branch $entity) use ($companyId, $scope) {
                $ids = self::entityMemberIds($companyId, (int) $entity->id);

                return [
                    'id' => (int) $entity->id,
                    'name' => Branch::nameOfEntity($entity),
                    'branch_name' => $entity->branch_name,
                    'is_head_office' => (bool) $entity->is_head_office,
                    'branch_ids' => array_values($scope === null ? $ids : array_intersect($ids, $scope)),
                ];
            })
            ->values()->all();
    }

    /**
     * Filter dari parameter branch_id / entity_id, selalu di dalam cakupan user.
     *  - branch_id diisi & boleh diakses → [branch_id]
     *  - entity_id diisi                 → cabang PT itu ∩ cakupan
     *  - selain itu / di luar cakupan    → cakupan user (NULL = semua cabang)
     *
     * @return array<int>|null
     */
    public static function filterIds(User $user, mixed $branchId = null, mixed $entityId = null): ?array
    {
        $scope = self::restrictedBranchIds($user);
        $companyId = (int) $user->company_id;

        if (is_numeric($branchId) && (int) $branchId > 0 && self::find($companyId, $branchId, $user)) {
            return [(int) $branchId];
        }

        if (is_numeric($entityId) && (int) $entityId > 0
            && Branch::query()->where('company_id', $companyId)->whereKey((int) $entityId)->exists()) {
            $ids = self::entityMemberIds($companyId, (int) $entityId);
            $ids = array_values($scope === null ? $ids : array_intersect($ids, $scope));

            if ($ids) {
                return $ids;
            }
        }

        return $scope;
    }

    /**
     * Filter dari request (?branch_id= / ?entity_id=) untuk daftar & ringkasan API.
     * NULL = tanpa filter tambahan: parameter kosong, atau user hanya melihat satu cabang
     * (cakupannya sudah dibatasi otomatis).
     *
     * @return array<int>|null
     */
    public static function requestFilter(\Illuminate\Http\Request $request, ?User $user = null): ?array
    {
        $user ??= $request->user();

        if (!$user instanceof User || (!$request->filled('branch_id') && !$request->filled('entity_id'))) {
            return null;
        }

        $scope = self::restrictedBranchIds($user);

        if ($scope !== null && count($scope) < 2) {
            return null;
        }

        return self::filterIds($user, $request->query('branch_id'), $request->query('entity_id'));
    }

    /** Cakupan Administrator kantor induk PT, NULL bila user bukan admin PT. */
    protected static function entityBranchIds(User $user, int $own): ?array
    {
        if (!$user->isAdministrator()) {
            return null;
        }

        $isEntity = (bool) Branch::query()->where('company_id', $user->company_id)->whereKey($own)->value('is_entity');

        if (!$isEntity || !PlanFeatures::has((int) $user->company_id, PlanFeatures::MULTI_ENTITY)) {
            return null;
        }

        return self::descendantIds((int) $user->company_id, $own);
    }

    /**
     * Semua cabang yang asetnya boleh dilihat (cabang sendiri + cabang yang
     * dilayani bila user teknisi). NULL = semua.
     *
     * @return array<int>|null
     */
    public static function accessibleBranchIds(?User $user = null): ?array
    {
        $user ??= Auth::user();
        $own = self::restrictedBranchId($user);

        if ($own === null) {
            return null;
        }

        $key = $user->id . ':' . $user->role_id . ':' . $own;

        if (array_key_exists($key, self::$accessible)) {
            return self::$accessible[$key];
        }

        $ids = self::restrictedBranchIds($user);

        // Teknisi (bukan Administrator) juga melihat aset cabang yang dilayaninya.
        if (!$user->isAdministrator() && $user->hasPermission('maintenance.edit')) {
            foreach (self::serviceMap((int) $user->company_id) as $branchId => $serviceBranchId) {
                if ($serviceBranchId === $own) {
                    $ids[] = (int) $branchId;
                }
            }
        }

        return self::$accessible[$key] = array_values(array_unique($ids));
    }

    /**
     * Boleh melihat / mengelola cabang ini?
     */
    public static function canAccessBranch(?int $branchId, ?User $user = null): bool
    {
        $ids = self::restrictedBranchIds($user);

        return $ids === null || in_array((int) $branchId, $ids, true);
    }

    /**
     * Saring query user ke cabang user yang login (kantor pusat: tidak disaring).
     */
    public static function scopeUsers(Builder $query, ?User $viewer = null, string $column = 'users.branch_id'): Builder
    {
        $ids = self::restrictedBranchIds($viewer);

        return $ids === null ? $query : $query->whereIn($column, $ids);
    }

    /**
     * Kantor Pusat perusahaan; dibuat otomatis bila belum ada.
     */
    public static function headOffice(int $companyId): Branch
    {
        if (isset(self::$headOffice[$companyId])) {
            return self::$headOffice[$companyId];
        }

        $branch = Branch::query()
            ->where('company_id', $companyId)
            ->where('is_head_office', true)
            ->orderBy('id')
            ->first();

        if (!$branch) {
            $trashed = Branch::withTrashed()
                ->where('company_id', $companyId)
                ->where('branch_code', 'PUSAT')
                ->first();

            if ($trashed) {
                $trashed->restore();
                $trashed->update(['is_head_office' => true, 'status' => 1]);
                $branch = $trashed;
            } else {
                $branch = Branch::create([
                    'company_id' => $companyId,
                    'branch_code' => 'PUSAT',
                    'branch_name' => 'Kantor Pusat',
                    'is_head_office' => true,
                    'status' => 1,
                ]);
            }
        }

        return self::$headOffice[$companyId] = $branch;
    }

    /**
     * Cabang default untuk aset / user baru: cabang user (bila dibatasi) atau Kantor Pusat.
     */
    public static function defaultBranchId(int $companyId, ?User $user = null): int
    {
        return self::restrictedBranchId($user) ?? (int) self::headOffice($companyId)->id;
    }

    /**
     * Cabang yang boleh dipilih user (untuk dropdown).
     *
     * @return Collection<int, Branch>
     */
    public static function options(int $companyId, ?User $user = null, bool $activeOnly = true): Collection
    {
        self::headOffice($companyId);

        $ids = self::restrictedBranchIds($user);

        return Branch::query()
            ->where('company_id', $companyId)
            ->when($activeOnly, fn ($q) => $q->where('status', 1))
            ->when($ids !== null, fn ($q) => $q->whereKey($ids))
            ->orderByDesc('is_head_office')
            ->orderBy('branch_name')
            ->get();
    }

    /**
     * Cabang milik perusahaan & boleh diakses user? Mengembalikan model atau NULL.
     */
    public static function find(int $companyId, mixed $branchId, ?User $user = null): ?Branch
    {
        if (!$branchId || !is_numeric($branchId)) {
            return null;
        }

        $branch = Branch::query()
            ->where('company_id', $companyId)
            ->whereKey((int) $branchId)
            ->first();

        if (!$branch || !self::canAccessBranch($branch->id, $user)) {
            return null;
        }

        return $branch;
    }

    /**
     * Perusahaan punya lebih dari satu cabang? (untuk menampilkan pilihan cabang)
     */
    public static function hasMultiple(int $companyId): bool
    {
        return Branch::query()->where('company_id', $companyId)->count() > 1;
    }

    /*
    |--------------------------------------------------------------------------
    | TEKNISI / MAINTENANCE
    |--------------------------------------------------------------------------
    */

    /**
     * Cabang yang teknisinya menangani maintenance aset di $branchId.
     */
    public static function serviceBranchId(int $companyId, ?int $branchId): int
    {
        $map = self::serviceMap($companyId);

        return $map[(int) $branchId] ?? (int) self::headOffice($companyId)->id;
    }

    /**
     * Peta cabang => cabang pelayan maintenance.
     *  1. service_branch_id bila diatur di data cabang (boleh dirinya sendiri);
     *  2. cabang sendiri bila punya teknisi aktif;
     *  3. Multi-PT: kantor induk PT-nya bila punya teknisi aktif;
     *  4. selain itu Kantor Pusat.
     *
     * @return array<int, int>
     */
    public static function serviceMap(int $companyId): array
    {
        if (isset(self::$serviceMap[$companyId])) {
            return self::$serviceMap[$companyId];
        }

        $hq = (int) self::headOffice($companyId)->id;
        $withTechnicians = array_flip(self::branchesWithTechnicians($companyId));
        $map = [];

        $all = Branch::query()->where('company_id', $companyId)->get(['id', 'service_branch_id', 'parent_id', 'is_entity', 'is_head_office'])->keyBy('id');

        // Kantor induk PT (is_entity) terdekat di atas cabang; null bila holding.
        $entityOf = function (Branch $branch) use ($all): ?int {
            $node = $branch;
            for ($i = 0; $node && $i < 50; $i++) {
                if ($node->is_head_office) {
                    return null;
                }
                if ($node->is_entity) {
                    return (int) $node->id;
                }
                $node = $node->parent_id ? ($all[$node->parent_id] ?? null) : null;
            }

            return null;
        };

        foreach ($all as $branch) {
            $entityId = $entityOf($branch);
            $map[(int) $branch->id] = match (true) {
                $branch->service_branch_id !== null => (int) $branch->service_branch_id,
                isset($withTechnicians[(int) $branch->id]) => (int) $branch->id,
                $entityId !== null && isset($withTechnicians[$entityId]) => $entityId,
                default => $hq,
            };
        }

        return self::$serviceMap[$companyId] = $map;
    }

    /**
     * Cabang yang punya teknisi aktif (user aktif, role aktif non-Administrator
     * dengan izin maintenance.edit).
     *
     * @return array<int>
     */
    public static function branchesWithTechnicians(int $companyId): array
    {
        return DB::table('users')
            ->join('roles', 'roles.id', '=', 'users.role_id')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('users.company_id', $companyId)
            ->where('users.status', 1)
            ->where('roles.status', 1)
            ->where('roles.role_code', '!=', 'administrator')
            ->where('permissions.permission_code', 'maintenance.edit')
            ->whereNotNull('users.branch_id')
            ->distinct()
            ->pluck('users.branch_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Administrator aktif di cabang tertentu; bila tidak ada -> Administrator Kantor Pusat.
     */
    public static function administrators(int $companyId, ?int $branchId = null): \Illuminate\Support\Collection
    {
        $admins = fn (int $id) => User::query()
            ->where('company_id', $companyId)
            ->where('status', 1)
            ->where('branch_id', $id)
            ->whereHas('role', fn ($r) => $r->where('role_code', 'administrator'))
            ->get();

        $hq = (int) self::headOffice($companyId)->id;

        if ($branchId && $branchId !== $hq) {
            $found = $admins($branchId);

            if ($found->isNotEmpty()) {
                return $found;
            }
        }

        return $admins($hq);
    }

    public static function flush(): void
    {
        self::$headOffice = [];
        self::$serviceMap = [];
        self::$seesAll = [];
        self::$accessible = [];
        self::$scope = [];
    }
}
