<?php

namespace App\Http\Controllers\Api\V1\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Maintenance;
use App\Models\MaintenancePhoto;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceRequestLog;
use App\Models\MaintenanceRequestLogPhoto;
use App\Models\Vendor;
use App\Services\CompanyStorage;
use App\Services\Maintenance\MaintenanceRequestNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MaintenanceRequestController extends Controller
{
    public const REQUEST_TYPES = ['maintenance', 'repair', 'problem', 'other'];

    public function __construct(
        protected MaintenanceRequestNotifier $notifier
    ) {
    }

    protected function error(string $message, string $code, int $status = 422, array $extra = []): JsonResponse
    {
        return response()->json(array_merge([
            'success' => false,
            'message' => $message,
            'code' => $code,
        ], $extra), $status);
    }

    /**
     * 409 saat request sudah tidak bisa diambil, menyebutkan siapa
     * yang sedang mengerjakannya.
     */
    protected function alreadyTaken(?MaintenanceRequest $maintenanceRequest): JsonResponse
    {
        $maintenanceRequest?->loadMissing('handler:id,name');
        $handler = $maintenanceRequest?->handler;

        $message = match ($maintenanceRequest?->status) {
            'in_progress' => 'Request ini sudah diambil dan sedang dikerjakan oleh ' . ($handler?->name ?? 'teknisi lain') . '.',
            'completed' => 'Request ini sudah selesai dikerjakan.',
            'cancelled' => 'Request ini sudah dibatalkan oleh pemohon.',
            default => 'Request ini sudah diambil atau sudah selesai diproses.',
        };

        return $this->error($message, 'ALREADY_TAKEN', 409, [
            'data' => [
                'status' => $maintenanceRequest?->status,
                'handler' => $handler ? ['id' => $handler->id, 'name' => $handler->name] : null,
            ],
        ]);
    }

    /**
     * Yang boleh mengambil (take) request hanya teknisi: punya izin
     * maintenance.edit dan bukan Administrator. Administrator tetap bisa
     * melihat seluruh request (maintenance.view) untuk memantau.
     */
    /**
     * Filter ?branch_id= / ?entity_id= (lewat cabang aset) untuk user yang melihat
     * lebih dari satu cabang. Cakupan user sendiri sudah otomatis (ScopedByAssetBranch).
     */
    protected function branchFilterQuery(Request $request): \Closure
    {
        $user = $request->user();
        $ids = \App\Support\BranchAccess::requestFilter($request, $user);

        return fn ($q) => $q->when($ids !== null, fn ($w) => $w->whereIn('asset_id', Asset::query()
            ->select('id')->where('company_id', $user->company_id)->whereIn('branch_id', $ids)));
    }

    protected function canTakeRequests($user): bool
    {
        return $user
            && $user->hasPermission('maintenance.edit')
            && !$user->isAdministrator();
    }

    /**
     * Penanda tampilan untuk Flutter: siapa yang mengerjakan,
     * apakah bisa diambil / dikerjakan oleh user login.
     */
    protected function workflowFlags(MaintenanceRequest $maintenanceRequest): array
    {
        $userId = (int) auth()->id();
        $isMine = $maintenanceRequest->status === 'in_progress'
            && (int) $maintenanceRequest->handled_by === $userId;

        $label = match ($maintenanceRequest->status) {
            'pending' => 'Menunggu diambil',
            'in_progress' => $isMine
                ? 'Sedang dikerjakan oleh Anda'
                : 'Sedang dikerjakan oleh ' . ($maintenanceRequest->handler?->name ?? 'teknisi'),
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => ucfirst(str_replace('_', ' ', (string) $maintenanceRequest->status)),
        };

        return [
            'request_type_label' => $this->notifier->typeLabel($maintenanceRequest),
            'status_label' => $label,
            'is_mine' => $isMine,
            'can_take' => $maintenanceRequest->status === 'pending'
                && $this->canTakeRequests(auth()->user()),
            'can_work' => $isMine,
            'can_edit' => $maintenanceRequest->status === 'pending'
                && (int) $maintenanceRequest->requested_by === $userId,

            // Konfirmasi pelapor (fitur Enterprise). null = tidak perlu konfirmasi.
            'confirmation' => $maintenanceRequest->confirmation_status ? [
                'status' => $maintenanceRequest->confirmation_status,
                'status_label' => __(MaintenanceRequest::CONFIRMATION_LABELS[$maintenanceRequest->confirmation_status] ?? $maintenanceRequest->confirmation_status),
                'due_at' => $maintenanceRequest->confirmation_due_at?->toIso8601String(),
                'confirmed_at' => $maintenanceRequest->confirmed_at?->toIso8601String(),
                'confirmed_by' => $maintenanceRequest->confirmed_by ? (int) $maintenanceRequest->confirmed_by : null,
                'note' => $maintenanceRequest->confirmation_note,
            ] : null,
            'can_confirm' => $maintenanceRequest->awaitingConfirmation()
                && (int) $maintenanceRequest->requested_by === $userId,
            'follow_up_of_id' => $maintenanceRequest->follow_up_of_id ? (int) $maintenanceRequest->follow_up_of_id : null,
        ];
    }

    /**
     * Checklist maintenance (fitur Enterprise):
     *  - checklist        : template yang wajib diisi saat Complete (hanya saat
     *                       request sedang dikerjakan), null bila aset tanpa template.
     *  - checklist_result : hasil yang sudah diisi (setelah selesai), null bila tidak ada.
     */
    protected function checklistPayload(MaintenanceRequest $maintenanceRequest, bool $withTemplate = true): array
    {
        $service = app(\App\Services\Maintenance\ChecklistService::class);

        $payload = [
            'checklist_result' => $service->presentResult(
                \App\Models\MaintenanceChecklist::query()->where('maintenance_request_id', $maintenanceRequest->id)->latest('id')->first()
            ),
        ];

        if ($withTemplate) {
            $payload['checklist'] = $maintenanceRequest->status === 'in_progress'
                ? $service->presentTemplate($service->templateFor($maintenanceRequest->asset))
                : null;
        }

        return $payload;
    }

    /**
     * Respons standar saat kuota storage perusahaan tidak mencukupi.
     */
    protected function storageQuotaExceeded(array $check): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $check['message'],
            'code' => 'STORAGE_QUOTA_EXCEEDED',
            'data' => [
                'used_bytes' => $check['used'],
                'limit_bytes' => $check['limit'],
                'incoming_bytes' => $check['incoming'],
            ],
        ], 422);
    }

    /*
    |--------------------------------------------------------------------------
    | USER - LIST REQUEST
    |--------------------------------------------------------------------------
    |
    | User hanya melihat request yang dibuat oleh dirinya sendiri.
    |
    */

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = MaintenanceRequest::query()
            ->where('company_id', $user->company_id)
            ->where('requested_by', $user->id)
            ->with([
                'asset:id,asset_code,asset_name',
                'handler:id,name',
            ])
            ->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('request_type')) {
            $query->where(
                'request_type',
                $request->request_type
            );
        }

        $requests = $query->paginate(
            $request->integer('per_page', 20)
        );

        $data = collect($requests->items())
            ->map(function (MaintenanceRequest $maintenanceRequest) {
                return $this->formatRequest(
                    $maintenanceRequest
                );
            })
            ->values();

        return response()->json([
            'success' => true,

            'data' => [
                'requests' => $data,
            ],

            'pagination' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
                'from' => $requests->firstItem(),
                'to' => $requests->lastItem(),
            ],
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | USER - DETAIL REQUEST
    |--------------------------------------------------------------------------
    |
    | User hanya boleh melihat request miliknya sendiri.
    |
    */

    public function show(
        Request $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        $maintenanceRequest = MaintenanceRequest::query()
            ->where('company_id', $user->company_id)
            ->where('requested_by', $user->id)
            ->with([
                'asset.category',
                'asset.subCategory',
                'asset.photos',

                'requester:id,name,email,phone',

                'handler:id,name,email,phone',

                'maintenance.photos',
                'maintenance.vendor',
                'maintenance.creator',

                'logs.user:id,name',
                'logs.photos',
            ])
            ->findOrFail($id);

        return response()->json([
            'success' => true,

            'data' => [
                'request' => $this->formatRequestDetail(
                    $maintenanceRequest
                ),
            ] + $this->checklistPayload($maintenanceRequest, withTemplate: false),
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | USER - CREATE MAINTENANCE REQUEST
    |--------------------------------------------------------------------------
    */

    public function storeMaintenanceRequest(
        Request $request,
        int $assetId
    ): JsonResponse {
        return $this->createRequest(
            $request,
            $assetId,
            'maintenance'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | USER - CREATE REPAIR REQUEST
    |--------------------------------------------------------------------------
    */

    public function storeRepairRequest(
        Request $request,
        int $assetId
    ): JsonResponse {
        return $this->createRequest(
            $request,
            $assetId,
            'repair'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | USER - CREATE REQUEST (SEMUA JENIS)
    |--------------------------------------------------------------------------
    |
    | request_type: maintenance | repair | problem | other
    |
    */

    public function storeRequest(
        Request $request,
        int $assetId
    ): JsonResponse {
        $validated = $request->validate([
            'request_type' => [
                'required',
                'in:' . implode(',', self::REQUEST_TYPES),
            ],
        ]);

        return $this->createRequest(
            $request,
            $assetId,
            $validated['request_type']
        );
    }


    /*
    |--------------------------------------------------------------------------
    | USER - EDIT REQUEST (selama masih menunggu diambil)
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        $maintenanceRequest = MaintenanceRequest::query()
            ->where('company_id', $user->company_id)
            ->where('requested_by', $user->id)
            ->findOrFail($id);

        if ($maintenanceRequest->status !== 'pending') {
            return $this->error(
                'Request sudah diproses sehingga tidak dapat diubah.',
                'INVALID_STATUS'
            );
        }

        $validated = $request->validate([
            'request_type' => [
                'sometimes',
                'in:' . implode(',', self::REQUEST_TYPES),
            ],
            'description' => [
                'required',
                'string',
                'min:5',
                'max:5000',
            ],
        ]);

        $maintenanceRequest->update($validated);

        $maintenanceRequest->load([
            'asset:id,asset_code,asset_name',
            'handler:id,name',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Request berhasil diperbarui.',
            'data' => [
                'request' => $this->formatRequest($maintenanceRequest),
            ],
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | USER - BATALKAN REQUEST (selama masih menunggu diambil)
    |--------------------------------------------------------------------------
    */

    public function cancel(
        Request $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        $result = DB::transaction(function () use ($user, $id) {
            $maintenanceRequest = MaintenanceRequest::query()
                ->where('company_id', $user->company_id)
                ->where('requested_by', $user->id)
                ->lockForUpdate()
                ->findOrFail($id);

            if ($maintenanceRequest->status !== 'pending') {
                return null;
            }

            $maintenanceRequest->update(['status' => 'cancelled']);

            return $maintenanceRequest;
        });

        if (!$result) {
            return $this->error(
                'Request sudah diambil teknisi sehingga tidak dapat dibatalkan.',
                'INVALID_STATUS'
            );
        }

        $this->notifier->cancelled($result);

        $result->load([
            'asset:id,asset_code,asset_name',
            'handler:id,name',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Request berhasil dibatalkan.',
            'data' => [
                'request' => $this->formatRequest($result),
            ],
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | USER - CREATE REQUEST CORE
    |--------------------------------------------------------------------------
    */

    private function createRequest(
        Request $request,
        int $assetId,
        string $requestType
    ): JsonResponse {
        $user = $request->user();

        $validated = $request->validate([
            'description' => [
                'required',
                'string',
                'min:5',
                'max:5000',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | ASSET CHECK
        |--------------------------------------------------------------------------
        */

        // Laporan masalah ('problem') boleh dibuat siapa pun untuk aset
        // perusahaannya (mis. setelah scan QR aset rekan kerja).
        // Jenis lain hanya oleh pemegang aset.
        $asset = Asset::query()
            ->where('id', $assetId)
            ->where('company_id', $user->company_id)
            ->when(
                $requestType !== 'problem',
                fn ($query) => $query->where('responsible_user_id', $user->id)
            )
            ->first();

        if (!$asset) {
            return $this->error(
                'Asset tidak ditemukan atau Anda bukan penanggung jawab asset ini.',
                'NOT_FOUND',
                404
            );
        }

        if ($asset->isDisposed()) {
            return $this->error(
                'Aset ini sudah dihapuskan sehingga tidak dapat diajukan maintenance.',
                'ASSET_DISPOSED',
                422
            );
        }

        /*
        |--------------------------------------------------------------------------
        | ACTIVE REQUEST CHECK
        |--------------------------------------------------------------------------
        */

        $activeRequest = MaintenanceRequest::query()
            ->where(
                'company_id',
                $user->company_id
            )
            ->where(
                'asset_id',
                $asset->id
            )
            ->whereIn(
                'status',
                [
                    'pending',
                    'in_progress',
                ]
            )
            ->latest('id')
            ->first();

        if ($activeRequest) {
            return response()->json([
                'success' => false,

                'message' =>
                    'Asset ini masih memiliki request yang sedang diproses.',

                'code' => 'ACTIVE_REQUEST_EXISTS',

                'data' => [
                    'request' => [
                        'id' =>
                            $activeRequest->id,

                        'request_type' =>
                            $activeRequest->request_type,

                        'status' =>
                            $activeRequest->status,
                    ],
                ],
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | CREATE
        |--------------------------------------------------------------------------
        */

        $maintenanceRequest = DB::transaction(
            function () use (
                $user,
                $asset,
                $validated,
                $requestType
            ) {
                return MaintenanceRequest::create([
                    'company_id' =>
                        $user->company_id,

                    'asset_id' =>
                        $asset->id,

                    'requested_by' =>
                        $user->id,

                    'handled_by' =>
                        null,

                    'request_type' =>
                        $requestType,

                    'description' =>
                        $validated['description'],

                    'status' =>
                        'pending',

                    'handled_at' =>
                        null,

                    'completed_at' =>
                        null,
                ]);
            }
        );

        $maintenanceRequest->load([
            'asset:id,asset_code,asset_name',
        ]);

        // Tim maintenance diberi tahu ada request yang menunggu diambil.
        $this->notifier->created($maintenanceRequest);

        return response()->json([
            'success' => true,

            'message' =>
                'Request ' . strtolower($this->notifier->typeLabel($maintenanceRequest))
                . ' berhasil dibuat. Tim maintenance sudah diberi tahu.',

            'data' => [
                'request' =>
                    $this->formatRequest(
                        $maintenanceRequest
                    ),
            ],
        ], 201);
    }


    /*
    |--------------------------------------------------------------------------
    | TEAM - LIST REQUEST
    |--------------------------------------------------------------------------
    |
    | Tim Maintenance melihat seluruh request dalam company.
    |
    | Default:
    | pending + in_progress
    |
    | Bisa filter status jika diperlukan.
    |
    */

    public function teamIndex(
        Request $request
    ): JsonResponse {
        $user = $request->user();

        $query = MaintenanceRequest::query()
            ->where(
                'company_id',
                $user->company_id
            )
            ->with([
                'asset:id,asset_code,asset_name,responsible_user_id',
                'asset.responsibleUser:id,name',
                'requester:id,name',
                'handler:id,name',
            ])
            ->orderByRaw(
                "CASE
                    WHEN status = 'pending' THEN 1
                    WHEN status = 'in_progress' THEN 2
                    ELSE 3
                END"
            )
            ->orderByDesc('id');

        /*
        |--------------------------------------------------------------------------
        | DEFAULT ACTIVE REQUEST
        |--------------------------------------------------------------------------
        */

        /*
        | scope (opsional, diutamakan di atas status):
        |   available   : menunggu diambil (pending)
        |   in_progress : sedang dikerjakan siapa pun
        |   mine        : sedang saya kerjakan
        |   history     : sudah selesai / dibatalkan
        */
        $scope = (string) $request->query('scope', '');

        if ($scope === 'available') {
            $query->where('status', 'pending');
        } elseif ($scope === 'in_progress') {
            $query->where('status', 'in_progress');
        } elseif ($scope === 'mine') {
            $query->where('status', 'in_progress')->where('handled_by', $user->id);
        } elseif ($scope === 'history') {
            $query->whereIn('status', ['completed', 'cancelled']);
        } elseif (!$request->filled('status')) {
            $query->whereIn(
                'status',
                [
                    'pending',
                    'in_progress',
                ]
            );
        } else {
            $query->where(
                'status',
                $request->status
            );
        }

        if ($request->filled('request_type')) {
            $query->where(
                'request_type',
                $request->request_type
            );
        }

        /*
        |--------------------------------------------------------------------------
        | SEARCH
        |--------------------------------------------------------------------------
        */

        if ($request->filled('search')) {
            $search = trim(
                $request->search
            );

            $query->where(function ($q) use ($search) {
                $q->whereHas(
                    'asset',
                    function ($assetQuery) use ($search) {
                        $assetQuery
                            ->where(
                                'asset_code',
                                'like',
                                "%{$search}%"
                            )
                            ->orWhere(
                                'asset_name',
                                'like',
                                "%{$search}%"
                            );
                    }
                )
                ->orWhereHas(
                    'requester',
                    function ($userQuery) use ($search) {
                        $userQuery->where(
                            'name',
                            'like',
                            "%{$search}%"
                        );
                    }
                )
                ->orWhere(
                    'description',
                    'like',
                    "%{$search}%"
                );
            });
        }

        // ?branch_id= / ?entity_id= : holding & admin PT (lewat cabang aset).
        $byBranch = $this->branchFilterQuery($request);
        $query->tap($byBranch);

        $requests = $query->paginate(
            $request->integer(
                'per_page',
                20
            )
        );

        $data = collect($requests->items())
            ->map(function (
                MaintenanceRequest $maintenanceRequest
            ) {
                return $this->formatTeamRequest(
                    $maintenanceRequest
                );
            })
            ->values();

        $counts = MaintenanceRequest::query()
            ->where('company_id', $user->company_id)
            ->tap($byBranch)
            ->whereIn('status', ['pending', 'in_progress'])
            ->selectRaw("SUM(status = 'pending') AS available")
            ->selectRaw("SUM(status = 'in_progress') AS in_progress")
            ->selectRaw('SUM(status = ? AND handled_by = ?) AS mine', ['in_progress', $user->id])
            ->first();

        return response()->json([
            'success' => true,

            'data' => [
                'requests' => $data,

                // Angka badge untuk tab di aplikasi.
                'summary' => [
                    'available' => (int) ($counts->available ?? 0),
                    'in_progress' => (int) ($counts->in_progress ?? 0),
                    'mine' => (int) ($counts->mine ?? 0),
                ],
            ],

            'pagination' => [
                'current_page' =>
                    $requests->currentPage(),

                'last_page' =>
                    $requests->lastPage(),

                'per_page' =>
                    $requests->perPage(),

                'total' =>
                    $requests->total(),

                'from' =>
                    $requests->firstItem(),

                'to' =>
                    $requests->lastItem(),
            ],
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | TEAM - DETAIL REQUEST
    |--------------------------------------------------------------------------
    */

    public function teamShow(
        Request $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        $maintenanceRequest = MaintenanceRequest::query()
            ->where(
                'company_id',
                $user->company_id
            )
            ->with([
                'asset.category',
                'asset.subCategory',
                'asset.photos',
                'asset.responsibleUser:id,name,email,phone',

                'requester:id,name,email,phone',

                'handler:id,name,email,phone',

                'maintenance.photos',
                'maintenance.vendor',
                'maintenance.creator',

                'logs.user:id,name,email,phone',
                'logs.photos',
            ])
            ->findOrFail($id);

        return response()->json([
            'success' => true,

            'data' => [
                'request' =>
                    $this->formatTeamRequestDetail(
                        $maintenanceRequest
                    ),
            ] + $this->checklistPayload($maintenanceRequest),
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | TEAM - TAKE REQUEST
    |--------------------------------------------------------------------------
    |
    | pending -> in_progress
    |
    | User yang melakukan Take otomatis menjadi handler.
    |
    */

    public function take(
        Request $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        if (!$this->canTakeRequests($user)) {
            return $this->error(
                'Hanya teknisi yang dapat mengambil request maintenance.',
                'TECHNICIAN_ONLY',
                403
            );
        }

        $maintenanceRequest = MaintenanceRequest::query()
            ->where(
                'company_id',
                $user->company_id
            )
            ->findOrFail($id);

        /*
        |--------------------------------------------------------------------------
        | STATUS CHECK
        |--------------------------------------------------------------------------
        */

        if (
            $maintenanceRequest->status !==
            'pending'
        ) {
            return $this->alreadyTaken($maintenanceRequest);
        }

        /*
        |--------------------------------------------------------------------------
        | TAKE
        |--------------------------------------------------------------------------
        |
        | Conditional update supaya dua teknisi yang menekan Take hampir
        | bersamaan tidak sama-sama berhasil.
        |
        */

        $updated = MaintenanceRequest::query()
            ->where(
                'id',
                $maintenanceRequest->id
            )
            ->where(
                'company_id',
                $user->company_id
            )
            ->where(
                'status',
                'pending'
            )
            ->update([
                'handled_by' =>
                    $user->id,

                'handled_at' =>
                    now(),

                'status' =>
                    'in_progress',

                'updated_at' =>
                    now(),
            ]);

        if ($updated !== 1) {
            return $this->alreadyTaken($maintenanceRequest->fresh());
        }

        $maintenanceRequest->refresh();

        $maintenanceRequest->load([
            'asset:id,asset_code,asset_name',
            'requester:id,name',
            'handler:id,name',
        ]);

        $this->notifier->taken($maintenanceRequest, $user);

        return response()->json([
            'success' => true,

            'message' =>
                'Request berhasil diambil dan sedang diproses.',

            'data' => [
                'request' =>
                    $this->formatTeamRequest(
                        $maintenanceRequest
                    ),
            ],
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | TEAM - ADD PROGRESS
    |--------------------------------------------------------------------------
    |
    | Request harus:
    | - in_progress
    | - handled_by = user login
    |
    | Maksimal 10 foto setiap progress.
    |
    */

    public function progress(
        Request $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        $maintenanceRequest = MaintenanceRequest::query()
            ->where(
                'company_id',
                $user->company_id
            )
            ->findOrFail($id);

        /*
        |--------------------------------------------------------------------------
        | STATUS CHECK
        |--------------------------------------------------------------------------
        */

        if (
            $maintenanceRequest->status !==
            'in_progress'
        ) {
            return $this->error(
                'Progress hanya dapat ditambahkan pada request yang sedang dikerjakan.',
                'INVALID_STATUS'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | HANDLER CHECK
        |--------------------------------------------------------------------------
        */

        if (
            (int) $maintenanceRequest->handled_by !==
            (int) $user->id
        ) {
            return $this->error(
                'Anda bukan teknisi yang menangani request ini.',
                'NOT_HANDLER',
                403
            );
        }

        /*
        |--------------------------------------------------------------------------
        | VALIDATION
        |--------------------------------------------------------------------------
        */

        $validated = $request->validate([
            'note' => [
                'required',
                'string',
                'min:5',
                'max:5000',
            ],

            'photos' => [
                'nullable',
                'array',
                'max:10',
            ],

            'photos.*' => [
                'image',
                'mimes:jpg,jpeg,png',
                'max:10240',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | ASSET
        |--------------------------------------------------------------------------
        */

        $asset = Asset::query()
            ->where(
                'id',
                $maintenanceRequest->asset_id
            )
            ->where(
                'company_id',
                $user->company_id
            )
            ->first();

        if (!$asset) {
            return response()->json([
                'success' => false,

                'message' =>
                    'Asset tidak ditemukan.',
            ], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | COMPANY CODE
        |--------------------------------------------------------------------------
        */

        $company = $user->company;

        $companyCode =
            $company?->company_code
            ?? Str::slug(
                $company?->company_name
                    ?? 'company'
            );

        $datePath = now()->format(
            'Y/m'
        );

        /*
        |--------------------------------------------------------------------------
        | STORAGE QUOTA
        |--------------------------------------------------------------------------
        */

        $storageCheck = CompanyStorage::checkUpload(
            (int) $user->company_id,
            (array) ($request->file('photos') ?? [])
        );

        if (!$storageCheck['allowed']) {
            return $this->storageQuotaExceeded($storageCheck);
        }

        /*
        |--------------------------------------------------------------------------
        | CREATE LOG + PHOTOS
        |--------------------------------------------------------------------------
        */

        $log = DB::transaction(
            function () use (
                $validated,
                $request,
                $maintenanceRequest,
                $user,
                $asset,
                $companyCode,
                $datePath
            ) {
                $log = MaintenanceRequestLog::create([
                    'maintenance_request_id' =>
                        $maintenanceRequest->id,

                    'user_id' =>
                        $user->id,

                    'note' =>
                        $validated['note'],
                ]);

                /*
                |--------------------------------------------------------------------------
                | DIRECTORY
                |--------------------------------------------------------------------------
                */

                $destinationPath =
                    storage_path(
                        'app/public/documents/' .
                        $companyCode .
                        '/maintenance/progress/' .
                        $datePath
                    );

                if (!is_dir($destinationPath)) {
                    mkdir(
                        $destinationPath,
                        0755,
                        true
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | MULTIPLE PHOTOS
                |--------------------------------------------------------------------------
                */

                if (
                    $request->hasFile(
                        'photos'
                    )
                ) {
                    foreach (
                        $request->file('photos')
                        as $photo
                    ) {
                        $extension =
                            strtolower(
                                $photo->getClientOriginalExtension()
                            );

                        $filename =
                            $asset->asset_code .
                            '-' .
                            Str::uuid() .
                            '.' .
                            $extension;

                        $photo->move(
                            $destinationPath,
                            $filename
                        );

                        $filePath =
                            'documents/' .
                            $companyCode .
                            '/maintenance/progress/' .
                            $datePath .
                            '/' .
                            $filename;

                        MaintenanceRequestLogPhoto::create([
                            'maintenance_request_log_id' =>
                                $log->id,

                            'file_path' =>
                                $filePath,

                            'caption' =>
                                null,

                            'uploaded_by' =>
                                $user->id,
                        ]);
                    }
                }

                return $log;
            }
        );

        /*
        |--------------------------------------------------------------------------
        | LOAD RESULT
        |--------------------------------------------------------------------------
        */

        $log->load([
            'user:id,name',
            'photos',
        ]);

        $this->notifier->progress($maintenanceRequest, $user, $validated['note']);

        return response()->json([
            'success' => true,

            'message' =>
                'Progress berhasil ditambahkan.',

            'data' => [
                'progress' =>
                    $this->formatProgress(
                        $log
                    ),
            ],
        ], 201);
    }


    /*
    |--------------------------------------------------------------------------
    | TEAM - COMPLETE REQUEST
    |--------------------------------------------------------------------------
    |
    | in_progress -> completed
    |
    | Membuat record Maintenance.
    |
    | Foto hasil masuk ke:
    | maintenance_photos
    |
    | photo_type = after
    |
    */

    public function complete(
        Request $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        $maintenanceRequest = MaintenanceRequest::query()
            ->where(
                'company_id',
                $user->company_id
            )
            ->findOrFail($id);

        /*
        |--------------------------------------------------------------------------
        | STATUS CHECK
        |--------------------------------------------------------------------------
        */

        if (
            $maintenanceRequest->status !==
            'in_progress'
        ) {
            return $this->error(
                'Request harus diambil (sedang dikerjakan) terlebih dahulu.',
                'INVALID_STATUS'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | HANDLER CHECK
        |--------------------------------------------------------------------------
        */

        if (
            (int) $maintenanceRequest->handled_by !==
            (int) $user->id
        ) {
            return $this->error(
                'Request ini sedang ditangani oleh user lain.',
                'NOT_HANDLER',
                403
            );
        }

        /*
        |--------------------------------------------------------------------------
        | VALIDATION
        |--------------------------------------------------------------------------
        |
        | Mengikuti validation web.
        |
        */

        $validated = $request->validate([
            'action_taken' => [
                'required',
                'string',
                'min:5',
                'max:5000',
            ],

            'technician_name' => [
                'nullable',
                'string',
                'max:150',
            ],

            'vendor_id' => [
                'nullable',
                'integer',
                'exists:vendors,id',
            ],

            'cost' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'maintenance_date' => [
                'required',
                'date',
            ],

            'next_maintenance_date' => [
                'nullable',
                'date',
                'after_or_equal:maintenance_date',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'after_photos' => [
                'required',
                'array',
                'min:1',
                'max:10',
            ],

            'after_photos.*' => [
                'image',
                'mimes:jpg,jpeg,png',
                'max:10240',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | ASSET CHECK
        |--------------------------------------------------------------------------
        */

        $asset = Asset::query()
            ->where(
                'id',
                $maintenanceRequest->asset_id
            )
            ->where(
                'company_id',
                $user->company_id
            )
            ->first();

        if (!$asset) {
            return response()->json([
                'success' => false,

                'message' =>
                    'Asset tidak ditemukan.',
            ], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | CHECKLIST (fitur Enterprise)
        |--------------------------------------------------------------------------
        |
        | Field: checklist[item_id] = nilai, checklist_photo[item_id] = file.
        | Aplikasi versi lama yang belum mengirim checklist tetap diterima, kecuali
        | MOBILE_CHECKLIST_REQUIRED=true (aktifkan setelah semua user update).
        |
        */

        $checklistService = app(\App\Services\Maintenance\ChecklistService::class);
        $checklistTemplate = $checklistService->templateFor($asset);
        $checklistRows = [];

        $checklistSent = $request->has('checklist') || $request->hasFile('checklist_photo');

        if ($checklistTemplate && ($checklistSent || config('mobile.checklist_required'))) {
            try {
                $checklistRows = $checklistService->validateAnswers(
                    $checklistTemplate,
                    (array) $request->input('checklist', []),
                    (array) $request->file('checklist_photo', [])
                );
            } catch (\Illuminate\Validation\ValidationException $e) {
                return $this->error(
                    collect($e->errors())->flatten()->first(),
                    'CHECKLIST_INVALID',
                    422,
                    ['errors' => $e->errors()]
                );
            }
        } else {
            $checklistTemplate = null;
        }

        /*
        |--------------------------------------------------------------------------
        | VENDOR COMPANY CHECK
        |--------------------------------------------------------------------------
        */

        if (
            !empty(
                $validated['vendor_id']
            )
        ) {
            $vendorExists = Vendor::query()
                ->where(
                    'id',
                    $validated['vendor_id']
                )
                ->where(
                    'company_id',
                    $user->company_id
                )
                ->exists();

            if (!$vendorExists) {
                return response()->json([
                    'success' => false,

                    'message' =>
                        'Vendor tidak ditemukan atau bukan milik company Anda.',
                ], 422);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | COMPANY CODE
        |--------------------------------------------------------------------------
        */

        $company = $user->company;

        $companyCode =
            $company?->company_code
            ?? Str::slug(
                $company?->company_name
                    ?? 'company'
            );

        $datePath = now()->format(
            'Y/m'
        );

        /*
        |--------------------------------------------------------------------------
        | GENERATE MAINTENANCE CODE
        |--------------------------------------------------------------------------
        */

        do {
            $maintenanceCode =
                'MNT-' .
                now()->format('Ymd') .
                '-' .
                strtoupper(
                    Str::random(6)
                );

        } while (
            Maintenance::query()
                ->where(
                    'company_id',
                    $user->company_id
                )
                ->where(
                    'maintenance_code',
                    $maintenanceCode
                )
                ->exists()
        );

        /*
        |--------------------------------------------------------------------------
        | STORAGE QUOTA
        |--------------------------------------------------------------------------
        */

        $storageCheck = CompanyStorage::checkUpload(
            (int) $user->company_id,
            array_merge(
                (array) ($request->file('after_photos') ?? []),
                array_values(array_filter(array_column($checklistRows, 'photo')))
            )
        );

        if (!$storageCheck['allowed']) {
            return $this->storageQuotaExceeded($storageCheck);
        }

        /*
        |--------------------------------------------------------------------------
        | CREATE MAINTENANCE
        |--------------------------------------------------------------------------
        */

        $maintenance = DB::transaction(
            function () use (
                $validated,
                $request,
                $user,
                $maintenanceRequest,
                $asset,
                $maintenanceCode,
                $companyCode,
                $datePath,
                $checklistService,
                $checklistTemplate,
                $checklistRows
            ) {
                /*
                |--------------------------------------------------------------------------
                | CREATE MAINTENANCE HISTORY
                |--------------------------------------------------------------------------
                */

                $maintenance = Maintenance::create([
                    'company_id' =>
                        $user->company_id,

                    'maintenance_request_id' =>
                        $maintenanceRequest->id,

                    'asset_id' =>
                        $asset->id,

                    'maintenance_code' =>
                        $maintenanceCode,

                    /*
                    | Request dari user berupa maintenance/repair/problem/other.
                    |
                    | Untuk hasil maintenance request kita mengikuti logic web:
                    | corrective.
                    */

                    'maintenance_type' =>
                        'corrective',

                    'maintenance_date' =>
                        $validated['maintenance_date'],

                    'problem_description' =>
                        $maintenanceRequest->description,

                    'action_taken' =>
                        $validated['action_taken'],

                    'technician_name' =>
                        $validated['technician_name']
                            ?? $user->name,

                    'vendor_id' =>
                        $validated['vendor_id']
                            ?? null,

                    'cost' =>
                        $validated['cost']
                            ?? 0,

                    'status' =>
                        'completed',

                    'next_maintenance_date' =>
                        $validated[
                            'next_maintenance_date'
                        ] ?? null,

                    'notes' =>
                        $validated['notes']
                            ?? null,

                    'created_by' =>
                        $user->id,
                ]);

                /*
                |--------------------------------------------------------------------------
                | RESULT PHOTO DIRECTORY
                |--------------------------------------------------------------------------
                */

                $destinationPath =
                    storage_path(
                        'app/public/documents/' .
                        $companyCode .
                        '/maintenance/result/' .
                        $datePath
                    );

                if (!is_dir($destinationPath)) {
                    mkdir(
                        $destinationPath,
                        0755,
                        true
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | SAVE MULTIPLE AFTER PHOTOS
                |--------------------------------------------------------------------------
                */

                foreach (
                    $request->file(
                        'after_photos'
                    ) as $photo
                ) {
                    $extension =
                        strtolower(
                            $photo->getClientOriginalExtension()
                        );

                    $filename =
                        $asset->asset_code .
                        '-' .
                        Str::uuid() .
                        '.' .
                        $extension;

                    $photo->move(
                        $destinationPath,
                        $filename
                    );

                    $filePath =
                        'documents/' .
                        $companyCode .
                        '/maintenance/result/' .
                        $datePath .
                        '/' .
                        $filename;

                    MaintenancePhoto::create([
                        'maintenance_id' =>
                            $maintenance->id,

                        'photo_type' =>
                            'after',

                        'file_path' =>
                            $filePath,

                        'caption' =>
                            'Foto hasil maintenance',

                        'uploaded_by' =>
                            $user->id,
                    ]);
                }

                /*
                |--------------------------------------------------------------------------
                | UPDATE ASSET
                |--------------------------------------------------------------------------
                */

                $asset->update([
                    'last_maintenance_date' =>
                        $validated[
                            'maintenance_date'
                        ],

                    'next_maintenance_date' =>
                        $validated[
                            'next_maintenance_date'
                        ] ?? null,
                ]);

                /*
                |--------------------------------------------------------------------------
                | COMPLETE REQUEST
                |--------------------------------------------------------------------------
                */

                if ($checklistTemplate) {
                    $checklistService->save(
                        $checklistTemplate,
                        $checklistRows,
                        [
                            'maintenance_id' => $maintenance->id,
                            'maintenance_request_id' => $maintenanceRequest->id,
                            'asset_id' => $asset->id,
                        ],
                        $user,
                        'documents/' . $companyCode . '/maintenance/checklist/' . $datePath
                    );
                }

                $maintenanceRequest->update([
                    'status' =>
                        'completed',

                    'completed_at' =>
                        now(),
                ]);

                return $maintenance;
            }
        );

        /*
        |--------------------------------------------------------------------------
        | LOAD RESULT
        |--------------------------------------------------------------------------
        */

        $maintenance->load([
            'photos',
        ]);

        // Konfirmasi pelapor (fitur Enterprise, bila diaktifkan perusahaan).
        app(\App\Services\Maintenance\MaintenanceConfirmationService::class)->open($maintenanceRequest, $user);

        $this->notifier->completed($maintenanceRequest, $user, $maintenance);

        return response()->json([
            'success' => true,

            'message' =>
                'Maintenance berhasil diselesaikan.',

            'data' => [
                'maintenance' => [
                    'id' =>
                        $maintenance->id,

                    'maintenance_code' =>
                        $maintenance->maintenance_code,

                    'maintenance_type' =>
                        $maintenance->maintenance_type,

                    'maintenance_date' =>
                        $maintenance->maintenance_date,

                    'problem_description' =>
                        $maintenance->problem_description,

                    'action_taken' =>
                        $maintenance->action_taken,

                    'technician_name' =>
                        $maintenance->technician_name,

                    'vendor_id' =>
                        $maintenance->vendor_id,

                    'cost' =>
                        $maintenance->cost,

                    'status' =>
                        $maintenance->status,

                    'next_maintenance_date' =>
                        $maintenance->next_maintenance_date,

                    'notes' =>
                        $maintenance->notes,

                    'photos' =>
                        $maintenance->photos
                            ->map(
                                function (
                                    MaintenancePhoto $photo
                                ) {
                                    return [
                                        'id' =>
                                            $photo->id,

                                        'photo_type' =>
                                            $photo->photo_type,

                                        'file_path' =>
                                            $photo->file_path,

                                        'caption' =>
                                            $photo->caption,

                                        'url' =>
                                            $this->fileUrl(
                                                $photo->file_path
                                            ),
                                    ];
                                }
                            )
                            ->values(),
                ],
            ],
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | FORMAT USER REQUEST
    |--------------------------------------------------------------------------
    */

    private function formatRequest(
        MaintenanceRequest $maintenanceRequest
    ): array {
        return $this->workflowFlags($maintenanceRequest) + [
            'id' =>
                $maintenanceRequest->id,

            'request_type' =>
                $maintenanceRequest->request_type,

            'description' =>
                $maintenanceRequest->description,

            'status' =>
                $maintenanceRequest->status,

            'handled_at' =>
                $maintenanceRequest->handled_at,

            'completed_at' =>
                $maintenanceRequest->completed_at,

            'created_at' =>
                $maintenanceRequest->created_at,

            'updated_at' =>
                $maintenanceRequest->updated_at,

            'asset' =>
                $maintenanceRequest->asset
                    ? [
                        'id' =>
                            $maintenanceRequest
                                ->asset
                                ->id,

                        'asset_code' =>
                            $maintenanceRequest
                                ->asset
                                ->asset_code,

                        'asset_name' =>
                            $maintenanceRequest
                                ->asset
                                ->asset_name,
                    ]
                    : null,

            'handler' =>
                $maintenanceRequest->handler
                    ? [
                        'id' =>
                            $maintenanceRequest
                                ->handler
                                ->id,

                        'name' =>
                            $maintenanceRequest
                                ->handler
                                ->name,
                    ]
                    : null,
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | FORMAT TEAM REQUEST
    |--------------------------------------------------------------------------
    */

    private function formatTeamRequest(
        MaintenanceRequest $maintenanceRequest
    ): array {
        return $this->workflowFlags($maintenanceRequest) + [
            'id' =>
                $maintenanceRequest->id,

            'request_type' =>
                $maintenanceRequest->request_type,

            'description' =>
                $maintenanceRequest->description,

            'status' =>
                $maintenanceRequest->status,

            'handled_at' =>
                $maintenanceRequest->handled_at,

            'completed_at' =>
                $maintenanceRequest->completed_at,

            'created_at' =>
                $maintenanceRequest->created_at,

            'updated_at' =>
                $maintenanceRequest->updated_at,

            'asset' =>
                $maintenanceRequest->asset
                    ? [
                        'id' =>
                            $maintenanceRequest
                                ->asset
                                ->id,

                        'asset_code' =>
                            $maintenanceRequest
                                ->asset
                                ->asset_code,

                        'asset_name' =>
                            $maintenanceRequest
                                ->asset
                                ->asset_name,

                        'responsible_user' =>
                            $maintenanceRequest
                                ->asset
                                ->responsibleUser
                                ? [
                                    'id' =>
                                        $maintenanceRequest
                                            ->asset
                                            ->responsibleUser
                                            ->id,

                                    'name' =>
                                        $maintenanceRequest
                                            ->asset
                                            ->responsibleUser
                                            ->name,
                                ]
                                : null,
                    ]
                    : null,

            'requester' =>
                $maintenanceRequest->requester
                    ? [
                        'id' =>
                            $maintenanceRequest
                                ->requester
                                ->id,

                        'name' =>
                            $maintenanceRequest
                                ->requester
                                ->name,
                    ]
                    : null,

            'handler' =>
                $maintenanceRequest->handler
                    ? [
                        'id' =>
                            $maintenanceRequest
                                ->handler
                                ->id,

                        'name' =>
                            $maintenanceRequest
                                ->handler
                                ->name,
                    ]
                    : null,
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | FORMAT USER DETAIL
    |--------------------------------------------------------------------------
    */

    private function formatRequestDetail(
        MaintenanceRequest $maintenanceRequest
    ): array {
        return $this->workflowFlags($maintenanceRequest) + [
            'id' =>
                $maintenanceRequest->id,

            'request_type' =>
                $maintenanceRequest->request_type,

            'description' =>
                $maintenanceRequest->description,

            'status' =>
                $maintenanceRequest->status,

            'handled_at' =>
                $maintenanceRequest->handled_at,

            'completed_at' =>
                $maintenanceRequest->completed_at,

            'created_at' =>
                $maintenanceRequest->created_at,

            'updated_at' =>
                $maintenanceRequest->updated_at,

            'asset' =>
                $this->formatAsset(
                    $maintenanceRequest->asset
                ),

            'requester' =>
                $this->formatUser(
                    $maintenanceRequest->requester,
                    true
                ),

            'handler' =>
                $this->formatUser(
                    $maintenanceRequest->handler,
                    true
                ),

            'maintenance' =>
                $this->formatMaintenance(
                    $maintenanceRequest->maintenance
                ),

            'logs' =>
                $maintenanceRequest->logs
                    ->map(
                        function (
                            MaintenanceRequestLog $log
                        ) {
                            return $this->formatProgress(
                                $log
                            );
                        }
                    )
                    ->values(),
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | FORMAT TEAM DETAIL
    |--------------------------------------------------------------------------
    */

    private function formatTeamRequestDetail(
        MaintenanceRequest $maintenanceRequest
    ): array {
        return $this->workflowFlags($maintenanceRequest) + [
            'id' =>
                $maintenanceRequest->id,

            'request_type' =>
                $maintenanceRequest->request_type,

            'description' =>
                $maintenanceRequest->description,

            'status' =>
                $maintenanceRequest->status,

            'handled_at' =>
                $maintenanceRequest->handled_at,

            'completed_at' =>
                $maintenanceRequest->completed_at,

            'created_at' =>
                $maintenanceRequest->created_at,

            'updated_at' =>
                $maintenanceRequest->updated_at,

            'asset' =>
                $this->formatAsset(
                    $maintenanceRequest->asset,
                    true
                ),

            'requester' =>
                $this->formatUser(
                    $maintenanceRequest->requester,
                    true
                ),

            'handler' =>
                $this->formatUser(
                    $maintenanceRequest->handler,
                    true
                ),

            'maintenance' =>
                $this->formatMaintenance(
                    $maintenanceRequest->maintenance
                ),

            'logs' =>
                $maintenanceRequest->logs
                    ->map(
                        function (
                            MaintenanceRequestLog $log
                        ) {
                            return $this->formatProgress(
                                $log
                            );
                        }
                    )
                    ->values(),
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | FORMAT ASSET
    |--------------------------------------------------------------------------
    */

    private function formatAsset(
        $asset,
        bool $includeResponsibleUser = false
    ): ?array {
        if (!$asset) {
            return null;
        }

        $data = [
            'id' =>
                $asset->id,

            'asset_code' =>
                $asset->asset_code,

            'asset_name' =>
                $asset->asset_name,

            'category' =>
                $asset->category
                    ? [
                        'id' =>
                            $asset->category->id,

                        'name' =>
                            $asset->category->category_name,
                    ]
                    : null,

            'sub_category' =>
                $asset->subCategory
                    ? [
                        'id' =>
                            $asset->subCategory->id,

                        'name' =>
                            $asset->subCategory
                                ->sub_category_name,
                    ]
                    : null,

            'photos' =>
                $asset->photos
                    ->map(
                        function ($photo) {
                            return [
                                'id' =>
                                    $photo->id,

                                'original_name' =>
                                    $photo->original_name,

                                'file_path' =>
                                    $photo->file_path,

                                'sort_order' =>
                                    $photo->sort_order,

                                'url' =>
                                    $this->fileUrl(
                                        $photo->file_path
                                    ),
                            ];
                        }
                    )
                    ->values(),
        ];

        if ($includeResponsibleUser) {
            $data['responsible_user'] =
                $asset->responsibleUser
                    ? [
                        'id' =>
                            $asset->responsibleUser->id,

                        'name' =>
                            $asset->responsibleUser->name,

                        'email' =>
                            $asset->responsibleUser->email,

                        'phone' =>
                            $asset->responsibleUser->phone,
                    ]
                    : null;
        }

        return $data;
    }


    /*
    |--------------------------------------------------------------------------
    | FORMAT USER
    |--------------------------------------------------------------------------
    */

    private function formatUser(
        $user,
        bool $detail = false
    ): ?array {
        if (!$user) {
            return null;
        }

        $data = [
            'id' =>
                $user->id,

            'name' =>
                $user->name,
        ];

        if ($detail) {
            $data['email'] =
                $user->email;

            $data['phone'] =
                $user->phone;
        }

        return $data;
    }


    /*
    |--------------------------------------------------------------------------
    | FORMAT MAINTENANCE
    |--------------------------------------------------------------------------
    */

    private function formatMaintenance(
        $maintenance
    ): ?array {
        if (!$maintenance) {
            return null;
        }

        return [
            'id' =>
                $maintenance->id,

            'maintenance_code' =>
                $maintenance->maintenance_code,

            'maintenance_type' =>
                $maintenance->maintenance_type,

            'maintenance_date' =>
                $maintenance->maintenance_date,

            'problem_description' =>
                $maintenance->problem_description,

            'action_taken' =>
                $maintenance->action_taken,

            'technician_name' =>
                $maintenance->technician_name,

            'vendor_id' =>
                $maintenance->vendor_id,

            'cost' =>
                $maintenance->cost,

            'status' =>
                $maintenance->status,

            'next_maintenance_date' =>
                $maintenance->next_maintenance_date,

            'notes' =>
                $maintenance->notes,

            'photos' =>
                $maintenance->photos
                    ? $maintenance->photos
                        ->map(
                            function (
                                MaintenancePhoto $photo
                            ) {
                                return [
                                    'id' =>
                                        $photo->id,

                                    'photo_type' =>
                                        $photo->photo_type,

                                    'file_path' =>
                                        $photo->file_path,

                                    'caption' =>
                                        $photo->caption,

                                    'url' =>
                                        $this->fileUrl(
                                            $photo->file_path
                                        ),
                                ];
                            }
                        )
                        ->values()
                    : [],
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | FORMAT PROGRESS
    |--------------------------------------------------------------------------
    */

    private function formatProgress(
        MaintenanceRequestLog $log
    ): array {
        return [
            'id' =>
                $log->id,

            'note' =>
                $log->note,

            'created_at' =>
                $log->created_at,

            'user' =>
                $log->user
                    ? [
                        'id' =>
                            $log->user->id,

                        'name' =>
                            $log->user->name,
                    ]
                    : null,

            'photos' =>
                $log->photos
                    ->map(
                        function (
                            MaintenanceRequestLogPhoto $photo
                        ) {
                            return [
                                'id' =>
                                    $photo->id,

                                'file_path' =>
                                    $photo->file_path,

                                'caption' =>
                                    $photo->caption,

                                'uploaded_by' =>
                                    $photo->uploaded_by,

                                'url' =>
                                    $this->fileUrl(
                                        $photo->file_path
                                    ),
                            ];
                        }
                    )
                    ->values(),
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | FILE URL
    |--------------------------------------------------------------------------
    */

    private function fileUrl(
        ?string $path
    ): ?string {
        if (!$path) {
            return null;
        }

        return asset(
            'storage/' .
            ltrim(
                $path,
                '/'
            )
        );
    }
}