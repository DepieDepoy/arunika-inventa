<?php

namespace App\Http\Middleware;

use App\Support\PlanFeatures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman fitur premium hanya terbuka bila paket perusahaan memuat fitur tersebut.
 * Pemakaian: ->middleware('feature:org_structure')
 */
class EnsurePlanFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();

        if ($user && PlanFeatures::has((int) $user->company_id, $feature)) {
            return $next($request);
        }

        $message = __('Fitur ini belum termasuk paket perusahaan Anda. Silakan upgrade paket untuk menggunakannya.');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $message, 'code' => 'FEATURE_NOT_AVAILABLE'], 403);
        }

        return redirect()->route('dashboard.home')->with('error', $message);
    }
}
