<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Str;
use App\Notifications\UserCreatedNotification;

use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

use App\Imports\UserImport;
use App\Imports\UserPreviewImport;
use App\Exports\UserImportTemplateExport;
use App\Services\ExcelPreviewService;
use App\Jobs\ProcessUserImport;
use App\Models\ImportHistory;
use App\Helpers\PlanLimitHelper;


class UserController extends Controller
{
    /**
     * Halaman User
     */
    public function index()
    {
        $users = \App\Support\BranchAccess::scopeUsers(User::where(
            'company_id',
            Auth::user()->company_id
        ))
        ->where('status', 1)
        ->orderBy('name')
        ->get();

        $roles = Role::where(
            'company_id',
            Auth::user()->company_id
        )
        ->where('status', 1)
        // Role Administrator hanya bisa diberikan oleh Administrator.
        ->when(
            !Auth::user()->isAdministrator(),
            fn ($q) => $q->where('role_code', '!=', 'administrator')
        )
        ->orderBy('role_name')
        ->get();

        // Cabang: user dengan cabang hanya melihat aset cabangnya.
        $branches = \App\Support\BranchAccess::options((int) Auth::user()->company_id, Auth::user());
        $branchRestricted = \App\Support\BranchAccess::fixedBranchId(Auth::user()) !== null;

        return view(
            'dashboard.user.index',
            compact('users', 'roles', 'branches', 'branchRestricted')
        );
    }


    /**
     * Store User
     */
    public function store(Request $request)
    {
        $validator = Validator::make(
            $request->all(),
            [
                'name'    => 'required',
                'nik'     => 'required',
                'email'   => 'required|email',
                'phone'   => 'required',
                'role_id' => 'required',
                'status'  => 'required|in:0,1',

                'send_verification_email' => 'nullable|boolean',
            ],
            [
                'name.required'     => __('Nama wajib diisi'),
                'nik.required'      => __('NIK wajib diisi'),
                'email.required'    => __('Email wajib diisi'),
                'email.email'       => __('Format email tidak valid'),
                'phone.required'    => __('No. Telepon wajib diisi'),
                'role_id.required'  => __('Role wajib dipilih'),
                'status.required'   => __('Status wajib dipilih'),
                'status.in'         => __('Status tidak valid'),
            ]
        );


        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors'  => $validator->errors()
            ], 422);
        }

        if ($denied = $this->guardUserChange(Auth::user(), null, $request->role_id, $request->status)) {
            return $denied;
        }


        /*
        |--------------------------------------------------------------------------
        | PLAN LIMIT - USER
        |--------------------------------------------------------------------------
        */

        if (!PlanLimitHelper::canAddUsers(1)) {

            $limit = PlanLimitHelper::maxUsers();
            $current = PlanLimitHelper::currentUsers();

            return response()->json([
                'success' => false,
                'errors' => [
                    'plan_limit' => [
                        "Batas user pada paket Anda adalah {$limit} user. " .
                        "Saat ini sudah terdapat {$current} user. " .
                        "Silakan upgrade subscription untuk menambah user."
                    ]
                ]
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Cek Email Duplicate
        |--------------------------------------------------------------------------
        */

        // Unik di seluruh sistem: login memakai email / no. HP tanpa memilih perusahaan.
        if (
            User::where('email', $request->email)
                ->exists()
        ) {
            return response()->json([
                'success' => false,
                'errors' => [
                    'email' => [
                        __('Email sudah terdaftar')
                    ]
                ]
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Cek Phone Duplicate
        |--------------------------------------------------------------------------
        */

        if (
            User::where('phone', $request->phone)
                ->exists()
        ) {
            return response()->json([
                'success' => false,
                'errors' => [
                    'phone' => [
                        __('No Phone sudah terdaftar')
                    ]
                ]
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Cek Role
        |--------------------------------------------------------------------------
        */

        $role = Role::where(
            'id',
            $request->role_id
        )
        ->where(
            'company_id',
            Auth::user()->company_id
        )
        ->first();

        if (!$role) {
            return response()->json([
                'success' => false,
                'errors' => [
                    'role_id' => [
                        __('Role tidak valid')
                    ]
                ]
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Create User
        |--------------------------------------------------------------------------
        */

        // Password awal acak per user (ditampilkan sekali ke admin / dikirim via email).
        // User wajib menggantinya saat pertama login (must_change_password).
        $passwordPlain = Str::password(length: 12, symbols: false);


        /*
        |--------------------------------------------------------------------------
        | Verification
        |--------------------------------------------------------------------------
        |
        | ON  -> email_verified_at NULL
        |       User wajib melakukan verifikasi email.
        |
        | OFF -> email_verified_at NOW()
        |       User langsung bisa login.
        |
        */

        $branchId = $this->resolveBranchId($request);

        if ($branchId === false) {
            return response()->json([
                'success' => false,
                'errors' => ['branch_id' => [__('Cabang tidak valid.')]],
            ], 422);
        }

        $sendVerificationEmail = $request->boolean('send_verification_email');
        $user = User::create([
            'company_id' => Auth::user()->company_id,
            'branch_id'  => $branchId,
            'role_id'    => $request->role_id,
            'name'       => $request->name,
            'nik'        => $request->nik,
            'phone'      => $request->phone,
            'email'      => $request->email,
            'password'   => Hash::make($passwordPlain),
            'status'     => $request->status,
            'must_change_password' => true,
        ]);

        if (!$sendVerificationEmail) {
            $user->email_verified_at = now();
            $user->save();
        }


        /*
        |--------------------------------------------------------------------------
        | SEND VERIFICATION EMAIL
        |--------------------------------------------------------------------------
        */

        if ($sendVerificationEmail) {

            try {

                $user->notify(
                    new UserCreatedNotification($passwordPlain)
                );

            } catch (\Throwable $e) {

                report($e);

                return response()->json([
                    'success'  => true,
                    'message'  =>
                        __('User berhasil ditambahkan, tetapi email verifikasi gagal dikirim.'),
                    'password' =>
                        $passwordPlain,
                    'email_sent' =>
                        false,
                ]);
            }


            /*
            |--------------------------------------------------------------------------
            | EMAIL BERHASIL DIKIRIM
            |--------------------------------------------------------------------------
            */

            return response()->json([
                'success'  => true,
                'message'  =>
                    __('User berhasil ditambahkan. Email verifikasi berhasil dikirim.'),
                'password'  =>
                    $passwordPlain,
                'email_sent' =>
                    true,
            ]);
        }


        /*
        |--------------------------------------------------------------------------
        | SEND VERIFICATION EMAIL = OFF
        |--------------------------------------------------------------------------
        |
        | email_verified_at sudah diisi NOW()
        | sehingga user dapat langsung login.
        |
        */

        return response()->json([
            'success'  => true,
            'message'  =>
                __('User berhasil ditambahkan dan dapat langsung login.'),
            'password'  =>
                $passwordPlain,
            'email_sent' =>
                false,
        ]);
    }


    /**
     * DataTables
     */
    public function data()
    {
        $query = User::query()
            ->select(
                'users.*',
                'companies.company_name',
                'roles.role_name',
                'branches.branch_name'
            )
            ->leftJoin('branches', 'branches.id', '=', 'users.branch_id')
            // Admin cabang hanya melihat user cabangnya.
            ->tap(fn ($q) => \App\Support\BranchAccess::scopeUsers($q))
            ->leftJoin(
                'companies',
                'companies.id',
                '=',
                'users.company_id'
            )
            ->leftJoin(
                'roles',
                'roles.id',
                '=',
                'users.role_id'
            )
            ->where(
                'users.company_id',
                Auth::user()->company_id
            );

        // Urutan mengikuti kolom yang diklik di tabel (bawaan: NIK); tanpa
        // latest() agar pengurutan nama / NIK dari DataTables berfungsi.
        return DataTables::of($query)
            ->order(function ($query) {
                $columns = [1 => 'users.name', 2 => 'users.nik', 3 => 'users.email', 4 => 'users.phone', 5 => 'companies.company_name', 6 => 'roles.role_name'];
                $applied = false;
                foreach ((array) request('order', []) as $order) {
                    $column = $columns[(int) ($order['column'] ?? -1)] ?? null;
                    if ($column) {
                        $query->orderBy($column, strtolower($order['dir'] ?? '') === 'desc' ? 'desc' : 'asc');
                        $applied = true;
                    }
                }
                $applied ? $query->orderBy('users.id') : $query->orderByDesc('users.id');
            })
            ->addIndexColumn()

            ->editColumn('name', function ($row) {
                return '
                    <div>
                        <div class="fw-bold text-dark">
                            ' . e($row->name) . '
                        </div>
                    </div>
                ';
            })

            ->editColumn('nik', function ($row) {
                return '
                    <div>
                        <div class="fw-bold text-dark">
                            ' . e($row->nik) . '
                        </div>
                    </div>
                ';
            })

            ->editColumn('email', function ($row) {
                return '
                    <span class="text-dark">
                        ' . e($row->email) . '
                    </span>
                ';
            })

            ->editColumn('phone', function ($row) {
                return '
                    <span class="text-dark">
                        ' . e($row->phone) . '
                    </span>
                ';
            })

            ->editColumn('companies', function ($row) {
                return '
                    <span class="text-dark">
                        ' . e($row->company_name) . '
                    </span>
                ';
            })

            ->editColumn('role_name', function ($row) {
                return '
                    <span class="badge rounded-pill bg-primary-subtle text-primary px-3 py-2">
                        <i class="fa-solid fa-user-shield me-1"></i>
                        ' . e($row->role_name) . '
                    </span>
                ' . ($row->branch_name ? '<div class="small text-muted mt-1"><i class="bi bi-diagram-3"></i> ' . e($row->branch_name) . '</div>' : '');
            })

            ->editColumn('status', function ($row) {

                if ($row->status == 1) {
                    return '
                        <span class="badge rounded-pill bg-success-subtle text-success px-3 py-2">
                            <i class="fa-solid fa-circle-check me-1 text-success"></i>
                            Active
                        </span>
                    ';
                }

                return '
                    <span class="badge rounded-pill bg-danger-subtle text-danger px-3 py-2">
                        <i class="fa-solid fa-circle-xmark me-1 text-danger"></i>
                        Inactive
                    </span>
                ';
            })

            ->addColumn('action', function ($row) {

                /** @var User $user */
                $user = Auth::user();

                $action = '
                    <div class="d-flex justify-content-center align-items-center gap-1">
                ';

                if ($user->hasPermission('user.edit')) {

                    $action .= '
                        <a href="javascript:void(0)"
                        class="btn-action btn-edit"
                        data-id="' . $row->id . '"
                        title="Edit">
                            <i class="fa-solid fa-pen-to-square"></i>
                        </a>
                    ';
                }

                if ($user->hasPermission('user.delete')) {

                    $action .= '
                        <a href="javascript:void(0)"
                        class="btn-action btn-delete"
                        data-id="' . $row->id . '"
                        title="Delete">
                            <i class="fa-solid fa-trash"></i>
                        </a>
                    ';
                }

                $action .= '
                    </div>
                ';

                return $action;
            })

            ->rawColumns([
                'name',
                'nik',
                'email',
                'phone',
                'companies',
                'role_name',
                'status',
                'action'
            ])

            ->make(true);
    }


    /**
     * Edit User
     */
    public function edit(int $id)
    {
        $user = \App\Support\BranchAccess::scopeUsers(User::where(
            'company_id',
            Auth::user()->company_id
        ))
        ->findOrFail($id);

        return response()->json($user);
    }


    /**
     * Update User
     */
    public function update(Request $request)
    {
        $validator = Validator::make(
            $request->all(),
            [
                'id'      => 'required',
                'name'    => 'required',
                'nik'     => 'required',
                'email'   => 'required|email',
                'phone'   => 'required',
                'role_id' => 'required',
                'status'  => 'required|in:0,1',
            ],
            [
                'name.required'     => __('Nama wajib diisi'),
                'nik.required'      => __('NIK wajib diisi'),
                'email.required'    => __('Email wajib diisi'),
                'email.email'       => __('Format email tidak valid'),
                'phone.required'    => __('No. Telepon wajib diisi'),
                'role_id.required'  => __('Role wajib dipilih'),
                'status.required'   => __('Status wajib dipilih'),
                'status.in'         => __('Status tidak valid'),
            ]
        );


        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors'  => $validator->errors()
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Get User
        |--------------------------------------------------------------------------
        */

        $user = \App\Support\BranchAccess::scopeUsers(User::where(
            'company_id',
            Auth::user()->company_id
        ))
        ->findOrFail($request->id);

        if ($denied = $this->guardUserChange(Auth::user(), $user, $request->role_id, $request->status)) {
            return $denied;
        }


        /*
        |--------------------------------------------------------------------------
        | Check Email & Phone Duplicate (seluruh sistem, dipakai untuk login)
        |--------------------------------------------------------------------------
        */

        if (
            User::where(
                'email',
                $request->email
            )
            ->where(
                'id',
                '!=',
                $user->id
            )
            ->exists()
        ) {
            return response()->json([
                'success' => false,
                'errors' => [
                    'email' => [
                        __('Email sudah digunakan')
                    ]
                ]
            ], 422);
        }

        if (
            User::where('phone', $request->phone)
                ->where('id', '!=', $user->id)
                ->exists()
        ) {
            return response()->json([
                'success' => false,
                'errors' => [
                    'phone' => [
                        __('No. telepon sudah digunakan')
                    ]
                ]
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Check Role
        |--------------------------------------------------------------------------
        */

        $role = Role::where(
            'id',
            $request->role_id
        )
        ->where(
            'company_id',
            Auth::user()->company_id
        )
        ->first();

        if (!$role) {
            return response()->json([
                'success' => false,
                'errors' => [
                    'role_id' => [
                        __('Role tidak valid')
                    ]
                ]
            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Update
        |--------------------------------------------------------------------------
        */

        $user->name    = $request->name;
        $user->nik     = $request->nik;
        $user->email   = $request->email;
        $user->phone   = $request->phone;
        $user->role_id = $request->role_id;
        $user->status  = $request->status;

        if ($request->has('branch_id')) {
            $branchId = $this->resolveBranchId($request);

            // Cabang akun sendiri tidak boleh diubah (mencegah admin pusat terkunci di cabang).
            if ((int) $user->id === (int) Auth::id() && $branchId !== false && (int) $branchId !== (int) $user->branch_id) {
                return response()->json([
                    'success' => false,
                    'errors' => ['branch_id' => [__('Anda tidak dapat memindahkan cabang akun sendiri.')]],
                ], 403);
            }

            if ($branchId === false) {
                return response()->json([
                    'success' => false,
                    'errors' => ['branch_id' => [__('Cabang tidak valid.')]],
                ], 422);
            }

            $user->branch_id = $branchId;
        }


        /*
        |--------------------------------------------------------------------------
        | Update Password
        |--------------------------------------------------------------------------
        |
        | Password hanya diubah kalau user mengisi password baru.
        |
        */

        if ($request->filled('password')) {

            $passwordValidator = Validator::make(
                $request->all(),
                [
                    'password' => 'min:8|confirmed'
                ],
                [
                    'password.min' =>
                        __('Password minimal 8 karakter'),

                    'password.confirmed' =>
                        __('Konfirmasi password tidak sesuai'),
                ]
            );


            if ($passwordValidator->fails()) {

                return response()->json([
                    'success' => false,
                    'errors'  => $passwordValidator->errors()
                ], 422);
            }


            $user->password = Hash::make(
                $request->password
            );

            // Password diatur admin untuk orang lain -> pemilik akun wajib menggantinya.
            $user->must_change_password = (int) $user->id !== (int) Auth::id();
        }


        $user->save();


        return response()->json([
            'success' => true,
            'message' => __('User berhasil diperbarui')
        ]);
    }


    /**
     * Delete User
     */
    public function destroy($id)
    {
        $user = \App\Support\BranchAccess::scopeUsers(User::where(
            'company_id',
            Auth::user()->company_id
        ))
        ->findOrFail($id);

        if ((int) $user->id === (int) Auth::id()) {
            return response()->json([
                'success' => false,
                'message' => __('Anda tidak dapat menghapus akun sendiri.'),
            ], 403);
        }

        if ($denied = $this->guardUserChange(Auth::user(), $user, null, null)) {
            return $denied;
        }


        $user->delete();


        return response()->json([
            'success' => true,
            'message' => __('User berhasil dihapus')
        ]);
    }


    /**
     * Export Excel
     */
    public function export()
    {
        $users = User::query()
            ->leftJoin('roles', 'roles.id', '=', 'users.role_id')
            ->leftJoin('branches', 'branches.id', '=', 'users.branch_id')
            ->where('users.company_id', Auth::user()->company_id)
            ->tap(fn ($q) => \App\Support\BranchAccess::scopeUsers($q))
            ->orderBy('users.name')
            ->get(['users.*', 'roles.role_name', 'branches.branch_name']);

        $excel = \App\Services\Reports\SpreadsheetExporter::forCurrentUser();
        $excel->table('User', 'Daftar User', [
            ['key' => 'name', 'label' => 'Nama', 'width' => 28],
            ['key' => 'nik', 'label' => 'NIK / ID', 'width' => 18],
            ['key' => 'email', 'label' => 'Email', 'width' => 30],
            ['key' => 'phone', 'label' => 'No. HP', 'width' => 17],
            ['key' => 'role_name', 'label' => 'Role', 'width' => 16],
            ['key' => 'branch_name', 'label' => 'Cabang', 'width' => 18],
            ['label' => 'Status', 'width' => 11, 'value' => fn ($u) => (int) $u->status === 1 ? 'Aktif' : 'Nonaktif'],
            ['label' => 'Email terverifikasi', 'width' => 13, 'value' => fn ($u) => $u->email_verified_at ? 'Ya' : 'Belum'],
            ['key' => 'last_login_at', 'label' => 'Login terakhir', 'type' => 'datetime', 'width' => 17],
            ['key' => 'created_at', 'label' => 'Terdaftar', 'type' => 'date', 'width' => 13],
        ], $users, $users->count() . ' user');

        return $excel->download('Vasetra-User-' . now()->format('Ymd-His'));
    }


    /**
     * Halaman Import User
     */
    public function import()
    {
        return view('dashboard.user.import');
    }


    /**
     * Download Template Import User
     */
    public function downloadImportTemplate()
    {
        return Excel::download(
            new UserImportTemplateExport,
            'user_import_template.xlsx'
        );
    }


    /**
     * Preview Import User
     */
    public function previewImport(Request $request)
    {
        $filePath = null;

        $request->validate([
            'excel_file' => [
                'required',
                'file',
                'mimes:xlsx,xls',
                'max:10240',
            ],
            'send_verification_email' => [
                'nullable',
                'boolean',
            ],
        ]);


        try {

            /*
            |--------------------------------------------------------------------------
            | Simpan file sementara
            |--------------------------------------------------------------------------
            */

            $file = $request->file('excel_file');

            $fileName =
                uniqid('user_import_') . '.' .
                $file->getClientOriginalExtension();

            $filePath = $file->storeAs(
                'temp/user-import',
                $fileName
            );


            /*
            |--------------------------------------------------------------------------
            | Full path file
            |--------------------------------------------------------------------------
            */

            $fullPath = Storage::path(
                $filePath
            );


            /*
            |--------------------------------------------------------------------------
            | Preview Excel
            |--------------------------------------------------------------------------
            |
            | Tidak menggunakan Excel::toArray()
            |
            | Hanya membaca maksimal 100 data pertama.
            |
            */

            $previewService =
                new ExcelPreviewService();

            $preview =
                $previewService->preview(
                    $fullPath,
                    100
                );


            /*
            |--------------------------------------------------------------------------
            | PLAN LIMIT - USER IMPORT
            |--------------------------------------------------------------------------
            */

            $totalRows =
                (int) $preview['totalRows'];

            $maxUsers =
                PlanLimitHelper::maxUsers();

            $currentUsers =
                PlanLimitHelper::currentUsers();


            /*
            |--------------------------------------------------------------------------
            | 0 = unlimited
            |--------------------------------------------------------------------------
            */

            if (
                $maxUsers > 0 &&
                ($currentUsers + $totalRows) > $maxUsers
            ) {

                Storage::delete(
                    $filePath
                );

                $remaining =
                    max(
                        0,
                        $maxUsers - $currentUsers
                    );

                return back()
                    ->withInput()
                    ->withErrors([
                        'excel_file' =>
                            'Import user ditolak. ' .
                            'Paket Anda maksimal ' .
                            number_format($maxUsers) .
                            ' user. ' .
                            'Saat ini sudah ada ' .
                            number_format($currentUsers) .
                            ' user. ' .
                            'Sisa slot hanya ' .
                            number_format($remaining) .
                            ' user, sedangkan file berisi ' .
                            number_format($totalRows) .
                            ' data.'
                    ]);
            }


            /*
            |--------------------------------------------------------------------------
            | Simpan file ke session
            |--------------------------------------------------------------------------
            */

            // Pratinjau sebelumnya yang tidak dikonfirmasi: hapus filenya.
            $previousFile = session('user_import_file');

            if ($previousFile && $previousFile !== $filePath) {
                Storage::delete($previousFile);
            }

            session([
                'user_import_file' =>
                    $filePath,

                'user_import_total_rows' =>
                    $preview['totalRows'],

                'user_import_send_verification_email' =>
                    $request->boolean('send_verification_email'),
            ]);


            /*
            |--------------------------------------------------------------------------
            | Return Preview
            |--------------------------------------------------------------------------
            */

            return view(
                'dashboard.user.import-preview',
                [
                    'data' =>
                        $preview['data'],

                    'totalRows' =>
                        $preview['totalRows'],

                    'previewRows' =>
                        $preview['previewRows'],
                ]
            );


        } catch (\Throwable $e) {

            Log::error(
                'User import preview gagal',
                [
                    'error' =>
                        $e->getMessage(),

                    'trace' =>
                        $e->getTraceAsString(),
                ]
            );


            /*
            |--------------------------------------------------------------------------
            | Hapus temporary file jika preview gagal
            |--------------------------------------------------------------------------
            */

            if (!empty($filePath ?? null)) {

                Storage::delete(
                    $filePath
                );
            }


            return back()->with(
                'error',
                'File Excel gagal dibaca: ' .
                $e->getMessage()
            );
        }
    }


    /**
     * Simpan Import User ke Database
     */
    public function importStore(Request $request)
    {
        $filePath =
            session('user_import_file');

        $totalRows =
            session(
                'user_import_total_rows',
                0
            );
        $sendVerificationEmail =
            session(
                'user_import_send_verification_email',
                false
            );


        /*
        |--------------------------------------------------------------------------
        | Check Session
        |--------------------------------------------------------------------------
        */

        if (!$filePath) {

            return redirect()
                ->route('users.import')
                ->with(
                    'error',
                    __('Session file import sudah tidak tersedia.')
                );
        }


        try {

            /*
            |--------------------------------------------------------------------------
            | Check File
            |--------------------------------------------------------------------------
            */

            if (!Storage::exists($filePath)) {

                return redirect()
                    ->route('users.import')
                    ->with(
                        'error',
                        __('File Excel tidak ditemukan.')
                    );
            }


            /*
            |--------------------------------------------------------------------------
            | Current User
            |--------------------------------------------------------------------------
            */

            $user =
                Auth::user();


            /*
            |--------------------------------------------------------------------------
            | PLAN LIMIT - SECOND CHECK
            |--------------------------------------------------------------------------
            |
            | Preview sudah melakukan pengecekan.
            | Di sini kita cek ulang sebelum Job masuk queue.
            |
            */

            $totalRows =
                (int) $totalRows;

            $maxUsers =
                PlanLimitHelper::maxUsers();

            $currentUsers =
                PlanLimitHelper::currentUsers();


            if (
                $maxUsers > 0 &&
                ($currentUsers + $totalRows) > $maxUsers
            ) {

                Storage::delete(
                    $filePath
                );

                session()->forget([
                    'user_import_file',
                    'user_import_total_rows',
                    'user_import_send_verification_email',
                ]);


                $remaining =
                    max(
                        0,
                        $maxUsers - $currentUsers
                    );


                return redirect()
                    ->route('users.import')
                    ->with(
                        'error',
                        'Import user dibatalkan. ' .
                        'Sisa slot user pada paket Anda hanya ' .
                        number_format($remaining) .
                        ' user.'
                    );
            }


            /*
            |--------------------------------------------------------------------------
            | Create Import History
            |--------------------------------------------------------------------------
            */

            $history =
                ImportHistory::create([
                    'company_id' =>
                        $user->company_id,

                    'user_id' =>
                        $user->id,

                    'module' =>
                        'user',

                    'file_name' =>
                        basename($filePath),

                    'total_rows' =>
                        $totalRows,

                    'success_rows' =>
                        0,

                    'failed_rows' =>
                        0,

                    'status' =>
                        'processing',

                    'started_at' =>
                        null,

                    'finished_at' =>
                        null,
                ]);


            /*
            |--------------------------------------------------------------------------
            | Dispatch Queue
            |--------------------------------------------------------------------------
            */

            ProcessUserImport::dispatch(
                $history->id,
                $filePath,
                $sendVerificationEmail
            );


            /*
            |--------------------------------------------------------------------------
            | Clear Session
            |--------------------------------------------------------------------------
            */

            session()->forget([
                'user_import_file',
                'user_import_total_rows',
                'user_import_send_verification_email',
            ]);


            /*
            |--------------------------------------------------------------------------
            | Redirect
            |--------------------------------------------------------------------------
            */

            return redirect()
                ->route(
                    'import.history'
                )
                ->with(
                    'success',
                    __('Import berhasil dimasukkan ke antrian. Proses akan berjalan di background.')
                );


        } catch (\Throwable $e) {

            Log::error(
                'Gagal membuat User Import Job',
                [
                    'error' =>
                        $e->getMessage(),

                    'trace' =>
                        $e->getTraceAsString(),
                ]
            );


            return back()
                ->with(
                    'error',
                    'Import gagal diproses: ' .
                    $e->getMessage()
                );
        }
    }


    /**
     * Import History
     */
    public function importHistory()
    {
        $histories =
            ImportHistory::where(
                'company_id',
                Auth::user()->company_id
            )
            ->where(
                'module',
                'user'
            )
            ->latest()
            ->paginate(20);

        return view(
            'dashboard.user.import-history',
            compact('histories')
        );
    }


    /**
     * Import History Progress
     */
    public function importHistoryProgress()
    {
        $histories =
            ImportHistory::where(
                'company_id',
                Auth::user()->company_id
            )
            ->where(
                'module',
                'user'
            )
            ->latest()
            ->get();


        $data =
            $histories->map(
                function ($history) {

                    $total =
                        (int) $history->total_rows;

                    $success =
                        (int) $history->success_rows;

                    $failed =
                        (int) $history->failed_rows;

                    $processed =
                        $success + $failed;


                    $progress =
                        $total > 0
                            ? min(
                                round(
                                    ($processed / $total) * 100
                                ),
                                100
                            )
                            : 0;


                    /*
                    |--------------------------------------------------------------------------
                    | DURASI IMPORT
                    |--------------------------------------------------------------------------
                    */

                    $duration = null;


                    if ($history->started_at) {

                        // Jika masih processing, hitung sampai sekarang
                        $endTime =
                            $history->finished_at ??
                            now();


                        $seconds =
                            $history->started_at
                                ->diffInSeconds($endTime);


                        $hours =
                            intdiv(
                                $seconds,
                                3600
                            );

                        $minutes =
                            intdiv(
                                $seconds % 3600,
                                60
                            );

                        $remainingSeconds =
                            $seconds % 60;


                        if ($hours > 0) {

                            $duration =
                                $hours . ' jam';

                            if ($minutes > 0) {

                                $duration .=
                                    ' ' .
                                    $minutes .
                                    ' menit';
                            }

                            if ($remainingSeconds > 0) {

                                $duration .=
                                    ' ' .
                                    $remainingSeconds .
                                    ' detik';
                            }

                        } elseif ($minutes > 0) {

                            $duration =
                                $minutes .
                                ' menit';

                            if ($remainingSeconds > 0) {

                                $duration .=
                                    ' ' .
                                    $remainingSeconds .
                                    ' detik';
                            }

                        } else {

                            $duration =
                                $remainingSeconds .
                                ' detik';
                        }


                        // Kalau masih berjalan
                        if (
                            $history->status ===
                            'processing'
                        ) {

                            $duration .=
                                ' (berjalan)';
                        }
                    }


                    return [
                        'id' =>
                            $history->id,

                        'total_rows' =>
                            $total,

                        'success_rows' =>
                            $success,

                        'failed_rows' =>
                            $failed,

                        'processed_rows' =>
                            $processed,

                        'progress' =>
                            $progress,

                        'status' =>
                            $history->status,

                        'started_at' =>
                            $history->started_at
                                ? $history->started_at
                                    ->format(
                                        'd M Y H:i:s'
                                    )
                                : null,

                        'finished_at' =>
                            $history->finished_at
                                ? $history->finished_at
                                    ->format(
                                        'd M Y H:i:s'
                                    )
                                : null,

                        'duration' =>
                            $duration,
                    ];
                }
            );


        return response()->json(
            $data
        );
    }


    /**
     * Import History Detail
     */
    public function importHistoryDetail(int $id)
    {
        $history =
            ImportHistory::where(
                'company_id',
                Auth::user()->company_id
            )
            ->where(
                'module',
                'user'
            )
            ->findOrFail($id);


        return view(
            'dashboard.user.import-history-detail',
            compact('history')
        );
    }


    /**
     * Import History Errors
     */
    public function importHistoryErrors(
        Request $request,
        int $id
    ) {
        $history =
            ImportHistory::where(
                'company_id',
                Auth::user()->company_id
            )
            ->where(
                'module',
                'user'
            )
            ->findOrFail($id);


        $query =
            $history->errors()
                ->select([
                    'id',
                    'row_number',
                    'data',
                    'error_message',
                    'created_at',
                ]);


        return DataTables::of($query)

            ->addColumn(
                'row_display',
                function ($error) {

                    return $error->row_number
                        ?: '-';
                }
            )

            ->addColumn(
                'data_display',
                function ($error) {

                    if (empty($error->data)) {

                        return '
                            <span class="text-muted">
                                -
                            </span>
                        ';
                    }


                    $data =
                        is_array($error->data)
                            ? $error->data
                            : json_decode(
                                $error->data,
                                true
                            );


                    if (!is_array($data)) {

                        return e(
                            $error->data
                        );
                    }


                    return '
                        <pre class="mb-0 small" style="
                            max-width: 500px;
                            max-height: 120px;
                            overflow: auto;
                            white-space: pre-wrap;
                        ">' .
                        e(
                            json_encode(
                                $data,
                                JSON_PRETTY_PRINT |
                                JSON_UNESCAPED_UNICODE |
                                JSON_UNESCAPED_SLASHES
                            )
                        ) .
                        '</pre>
                    ';
                }
            )

            ->addColumn(
                'error_display',
                function ($error) {

                    return '
                        <span class="text-danger">' .
                        e(
                            $error->error_message
                        ) .
                        '</span>
                    ';
                }
            )

            ->rawColumns([
                'data_display',
                'error_display',
            ])

            ->orderColumn(
                'row_display',
                'row_number $1'
            )

            ->make(true);
    }


    /**
     * Cabang user dari form (wajib; kosong = Kantor Pusat).
     * User cabang hanya bisa membuat / mengubah user di cabangnya sendiri.
     *
     * @return int|false  false = cabang tidak valid
     */
    protected function resolveBranchId(Request $request): int|false
    {
        $actor = Auth::user();
        $restricted = \App\Support\BranchAccess::fixedBranchId($actor);

        if ($restricted !== null) {
            return $restricted;
        }

        if (!$request->filled('branch_id')) {
            // Admin PT: bawaan kantor induk PT-nya; Kantor Pusat: Kantor Pusat.
            return \App\Support\BranchAccess::restrictedBranchId($actor)
                ?? (int) \App\Support\BranchAccess::headOffice((int) $actor->company_id)->id;
        }

        $branch = \App\Support\BranchAccess::find((int) $actor->company_id, $request->branch_id, $actor);

        return $branch ? (int) $branch->id : false;
    }


    /**
     * Pengaman perubahan akun (dipakai web & API mobile):
     *  - hanya Administrator yang boleh memberi role Administrator
     *    atau mengubah / menghapus akun Administrator;
     *  - user tidak boleh mengganti role / menonaktifkan akunnya sendiri.
     */
    protected function guardUserChange(User $actor, ?User $target, mixed $roleId, mixed $status): ?\Illuminate\Http\JsonResponse
    {
        $actor->loadMissing('role');
        $isAdmin = $actor->isAdministrator();

        $deny = fn (string $field, string $message) => response()->json([
            'success' => false,
            'message' => $message,
            'errors' => [$field => [$message]],
        ], 403);

        if ($target) {
            $target->loadMissing('role');

            if (!$isAdmin && $target->role?->role_code === 'administrator') {
                return $deny('role_id', 'Hanya Administrator yang dapat mengubah akun Administrator.');
            }

            if ((int) $target->id === (int) $actor->id) {
                if ($roleId !== null && (int) $roleId !== (int) $target->role_id) {
                    return $deny('role_id', 'Anda tidak dapat mengganti role akun sendiri.');
                }

                if ($status !== null && (string) $status !== '1') {
                    return $deny('status', 'Anda tidak dapat menonaktifkan akun sendiri.');
                }
            }
        }

        if (!$isAdmin && $roleId !== null) {
            $isAdminRole = Role::where('company_id', $actor->company_id)
                ->whereKey((int) $roleId)
                ->where('role_code', 'administrator')
                ->exists();

            if ($isAdminRole) {
                return $deny('role_id', 'Hanya Administrator yang dapat memberikan role Administrator.');
            }
        }

        return null;
    }
}
