<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Company;
use Symfony\Component\HttpFoundation\Response;

class CompanyScope
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Get company from route
        $company = $request->route('company');
        
        if (!$company) {
            abort(404, 'Company not found in URL');
        }

        // If it's a string (slug), find the company
        if (is_string($company)) {
            $company = Company::where('slug', $company)->firstOrFail();
        }

        // Check if user has access to this company
        // Super admin impersonation disabled — super admins must belong to the company like any other user
        // if (!$request->user()->is_super_admin && !$request->user()->canAccessCompany($company)) {
        if (!$request->user()->canAccessCompany($company)) {
            abort(403, 'You do not have access to this company');
        }

        // Impersonation is exempt so an inactive organization can still be inspected
        if ($company->is_active === false && ! $request->session()->has('impersonating_original_id')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->with('error', 'Your organization is inactive. Please contact your administrator.');
        }

        // Store company in app container for global access
        app()->instance('current.company', $company);

        // Set global scope for all models with BelongsToCompany trait
        config(['app.current_company_id' => $company->id]);

        return $next($request);
    }
}
