<?php

namespace Tests\Feature\Projects;

use App\Http\Controllers\Projects\AppProjectController;
use App\Models\AppProject;
use App\Services\Projects\AppProjectProcessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class PythonCoresTest extends TestCase
{
    use RefreshDatabase;

    private function project(?int $cores): AppProject
    {
        return AppProject::query()->create([
            'name' => 'downloader',
            'runtime' => 'python',
            'site_owner' => 'shop',
            'working_directory' => '/home/shop/public_html/downloader',
            'entry_file' => 'app:app',
            'port' => 18002,
            'python_workers' => 2,
            'python_cores' => $cores,
            'status' => 'running',
            'unit_key' => 'app-cores',
        ])->refresh();
    }

    private function sentCores(?int $cores): mixed
    {
        config(['dpanel.execution_api_base_url' => 'http://drust.test']);
        Http::fake(['drust.test/*' => Http::response(['success' => true, 'data' => []])]);
        app(AppProjectProcessService::class)->control($this->project($cores), 'restart');

        $sent = [];
        Http::assertSent(function (Request $request) use (&$sent): bool {
            $sent = $request->data();

            return $request->url() === 'http://drust.test/api/v1/python/control';
        });
        $this->assertSame(2, $sent['workers']);

        return $sent['cores'];
    }

    public function test_sends_the_cores_per_worker_to_drust(): void
    {
        $this->assertSame(3, $this->sentCores(3));
    }

    public function test_no_cores_is_no_limit(): void
    {
        $this->assertNull($this->sentCores(null));
    }

    public function test_saving_sets_clears_or_keeps_the_cores(): void
    {
        $project = $this->project(3);
        $save = function (array $extra) use ($project): ?int {
            (fn () => $this->fill($project, [
                'name' => 'downloader', 'working_directory' => 'public_html/downloader', 'entry_file' => 'app:app', ...$extra,
            ]))->call(app(AppProjectController::class));
            $project->save();

            return $project->refresh()->python_cores;
        };

        $this->assertSame(3, $save([]));
        $this->assertSame(2, $save(['python_cores' => 2]));
        $this->assertNull($save(['python_cores' => null]));
    }

    public function test_settings_accept_empty_or_a_sane_number_of_cores(): void
    {
        $rule = ['python_cores' => (fn (): array => $this->settingsRules()['python_cores'])->call(app(AppProjectController::class))];

        foreach ([[null, true], [1, true], [64, true], [0, false], [65, false], ['1.5', false]] as [$cores, $valid]) {
            $this->assertSame($valid, Validator::make(['python_cores' => $cores], $rule)->passes(), var_export($cores, true));
        }
    }
}
