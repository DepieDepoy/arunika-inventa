<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\ComplaintPoint;
use App\Services\CompanyBranding;
use App\Services\Complaint\ComplaintService;
use App\Support\BotGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Halaman publik QR Keluhan: /lapor/{token} (form) dan /lapor/tiket/{token} (cek status).
 * Tanpa login. Dilindungi honeypot + time-trap + Turnstile (BotGuard) dan rate limit.
 */
class ComplaintController extends Controller
{
    public function __construct(protected ComplaintService $service)
    {
    }

    public function show(string $token): View
    {
        $point = $this->point($token);

        return view('landing.complaint', $this->context($point) + ['available' => $this->service->pointAvailable($point)]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $point = $this->point($token);
        $back = route('complaints.public.show', $token);

        if (!$this->service->pointAvailable($point)) {
            return redirect($back);
        }

        // Honeypot: bot mengisi semua kolom → pura-pura berhasil.
        if (filled($request->input(BotGuard::HONEYPOT))) {
            return redirect($back)->with('sent', '-');
        }

        if (BotGuard::check($request, 'complaint')) {
            return redirect($back)->withErrors(['form' => __('Verifikasi gagal atau form kedaluwarsa. Muat ulang halaman lalu coba lagi.')])->withInput();
        }

        $noLink = 'not_regex:/(https?:|www\.|:\/\/)/i';
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Complaint::KINDS))],
            'description' => ['required', 'string', 'min:10', 'max:2000', $noLink],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'reporter_name' => ['nullable', 'string', 'max:120', $noLink],
            'reporter_phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9\s\-().]+$/'],
        ], [
            'kind.required' => __('Pilih jenis laporan.'),
            'description.required' => __('Ceritakan apa yang terjadi.'),
            'description.min' => __('Ceritakan sedikit lebih jelas (minimal 10 karakter).'),
            'photo.image' => __('Foto harus berupa gambar JPG / PNG.'),
            'photo.max' => __('Ukuran foto maksimal 5 MB.'),
            'reporter_phone.regex' => __('No. HP hanya boleh berisi angka, spasi, + dan -.'),
            'not_regex' => __('Tidak boleh berisi link.'),
        ]);

        try {
            $complaint = $this->service->submit($point, $data, $request->file('photo'), $request->ip(), $request->userAgent());
        } catch (ValidationException $e) {
            return redirect($back)->withErrors($e->errors())->withInput();
        }

        return redirect($back)->with('sent', $complaint->ticket_no)->with('track', $complaint->trackingUrl());
    }

    /** Cek status laporan lewat link pribadi yang diberikan setelah melapor. */
    public function track(string $token): View
    {
        $complaint = Complaint::query()->where('tracking_token', $token)->with('point.location', 'branch')->firstOrFail();
        $point = $complaint->point;

        return view('landing.complaint-track', [
            'complaint' => $complaint,
            'company' => \App\Models\Company::query()->find($complaint->company_id),
            'entityName' => $complaint->branch?->entityName(),
            'branchName' => $complaint->branch?->branch_name,
            'pointName' => $point?->name,
            'logoUrl' => CompanyBranding::logoUrl(\App\Models\Company::query()->find($complaint->company_id)),
        ]);
    }

    protected function point(string $token): ComplaintPoint
    {
        abort_unless(preg_match('/^[a-z0-9]{20,40}$/', $token), 404);

        return ComplaintPoint::query()->where('token', $token)->with(['branch', 'location'])->firstOrFail();
    }

    protected function context(ComplaintPoint $point): array
    {
        $company = \App\Models\Company::query()->find($point->company_id);

        return [
            'point' => $point,
            'company' => $company,
            'entityName' => $point->branch?->entityName(),
            'branchName' => $point->branch?->branch_name,
            'locationName' => $point->location?->name,
            'logoUrl' => CompanyBranding::logoUrl($company),
            'kinds' => Complaint::KINDS,
        ];
    }
}
