<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Pipe-separated roles and permissions, e.g. "admin|reseller|manage_websites".
 * An admin passes when named. Anyone else needs one of the permissions: each
 * user has their own, so a role alone does not open the page.
 */
class CheckRoleOrPermission
{
    public function handle(Request $request, Closure $next, string $tokens)
    {
        $user = $request->user();

        if (! $user) {
            throw new HttpException(403, 'Unauthenticated.');
        }

        foreach (explode('|', $tokens) as $token) {
            $token = trim($token);

            if ($token === '') {
                continue;
            }

            if ($token === 'admin' && $user->hasRole('admin')) {
                return $next($request);
            }

            if ($user->hasAccess($token)) {
                return $next($request);
            }
        }

        throw new HttpException(403, 'This action is unauthorized.');
    }
}
