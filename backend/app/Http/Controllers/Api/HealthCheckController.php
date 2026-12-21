<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthCheckController extends Controller
{
    public function deep(): JsonResponse
    {
        $checks = [];
        $healthy = true;

        try {
            DB::select('SELECT 1');
            $checks['database'] = ['status' => 'ok', 'connection' => config('database.default')];
        } catch (Throwable $e) {
            $healthy = false;
            $checks['database'] = ['status' => 'error'];
        }

        try {
            Cache::put('awh_health_ping', 'ok', 10);
            $checks['cache'] = ['status' => Cache::get('awh_health_ping') === 'ok' ? 'ok' : 'degraded', 'driver' => config('cache.default')];
        } catch (Throwable $e) {
            $healthy = false;
            $checks['cache'] = ['status' => 'error'];
        }

        $checks['storage'] = ['status' => is_writable(storage_path('logs')) ? 'ok' : 'error'];
        if ($checks['storage']['status'] !== 'ok') {
            $healthy = false;
        }

        return response()->json([
            'status' => $healthy ? 'healthy' : 'degraded',
            'service' => 'AI Workforce Hub API',
            'timestamp' => now()->toIso8601String(),
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }
}
