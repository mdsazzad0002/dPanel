<?php

namespace App\Http\Middleware;

use App\Models\SiteShare;
use App\Models\Website;
use App\Support\RolePermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** On every panel page: the permission of its feature (RolePermissions::ROUTES). */
class CheckFeaturePermission
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $name = (string) $request->route()?->getName();
        if ($user && str_starts_with($name, 'websites.') && is_string($id = $request->route('id')) && ! SiteShare::open($user, $name, $id)
            && $name === 'websites.manage' && SiteShare::query()->where('user_id', $user->id)->exists() && ! Website::query()->visibleTo($user)->whereKey($id)->exists()) {
            // The tools link back to the website's own page, which is not shared.
            return redirect()->route('shares.index');
        }
        if ($user && ! RolePermissions::mayOpen($user, $request->route()?->getName())) {
            throw new HttpException(403, 'This action is unauthorized.');
        }

        return $next($request);
    }
}
