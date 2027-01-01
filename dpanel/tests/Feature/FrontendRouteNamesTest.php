<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * A Vue page that builds a link to a route that does not exist crashes while
 * it renders, so every route name written in the frontend must be registered.
 */
class FrontendRouteNamesTest extends TestCase
{
    /** Pages no route renders any more. */
    private const UNUSED = ['Pages/ServerPanel/Commands/', 'Pages/Auth/Register.vue'];

    public function test_every_route_name_used_by_the_frontend_exists(): void
    {
        $missing = [];
        foreach (Finder::create()->files()->in(resource_path('js'))->name(['*.vue', '*.js']) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if (array_filter(self::UNUSED, fn (string $unused): bool => str_starts_with($path, $unused))) {
                continue;
            }
            preg_match_all('/\b(?:panelRoute|route)\(\s*[\'"]([\w.-]+)[\'"]/', $file->getContents(), $matches);
            foreach (array_unique($matches[1]) as $name) {
                if (! Route::has($name)) {
                    $missing[] = "{$path}: {$name}";
                }
            }
        }

        $this->assertSame([], $missing);
    }
}
