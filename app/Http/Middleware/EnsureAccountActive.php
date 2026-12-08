<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use App\Services\ApplicationExpirationService;
use App\Services\RetirementLifecycleService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user && $user->account_status !== 'disabled') {
            $employeeId = Employee::withTrashed()->where('user_id', $user->id)->value('id');
            if ($employeeId) {
                $processed = app(RetirementLifecycleService::class)->processDueArchives((int) $employeeId);
                if ($processed > 0) {
                    $user->refresh();
                }
            }
        }

        if (! $user || $user->account_status !== 'disabled') {
            // Temporarily disabled: keep pending/returned applications pending until re-enabled.
            // if ($user) {
            //     app(ApplicationExpirationService::class)->expireOverdue();
            // }

            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->withErrors(['email' => 'Your account has been disabled. Please contact HR if you need access restored.']);
    }
}
