<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\DashboardController;
use App\Services\Platform\SystemOverviewClient;
use Illuminate\Http\JsonResponse;

/** The server's state for a billing system or a monitor, from drust's overview. */
class HealthController extends ApiController
{
    private const SERVICES = ['edge-gateway', 'mariadb', 'mysql', 'redis-server', 'postfix', 'dovecot'];

    public function show(SystemOverviewClient $client): JsonResponse
    {
        $overview = $client->overview(self::SERVICES);
        $system = $overview === null ? null : DashboardController::systemSnapshot($overview);
        $services = array_filter((array) ($overview['services'] ?? []), fn ($state) => $state !== 'not-installed');

        return response()->json(['data' => [
            'status' => $overview === null || in_array('down', $services, true) ? 'degraded' : 'ok',
            'version' => (string) config('app.version'),
            'uptime_seconds' => $overview['uptime_seconds'] ?? null,
            'cpu_load_percent' => isset($overview['load'][0]) ? $system['cpu_load_percent'] : null,
            'memory' => isset($overview['memory']['total_kb']) ? ['used_mb' => $system['memory_used_mb'], 'total_mb' => $system['memory_total_mb']] : null,
            'disk' => isset($overview['disk']['total_bytes']) ? ['used_gb' => $system['disk_used_gb'], 'total_gb' => $system['disk_total_gb']] : null,
            'services' => (object) $services,
            'checked_at' => now()->toIso8601String(),
        ]])->header('Cache-Control', 'no-store');
    }
}
