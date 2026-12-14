<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards every /admin route: guests are sent to the login page (with the
 * intended URL remembered), authenticated non-admins get a 403.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(route('admin.login'));
        }

        if (! $user->is_admin) {
            abort(403, 'Anda tidak memiliki akses admin.');
        }

        return $next($request);
    }
}
