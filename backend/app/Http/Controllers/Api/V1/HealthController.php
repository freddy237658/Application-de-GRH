<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Vérifie que l'API, PostgreSQL et Redis répondent.
 * Utilisé par l'écran de contrôle de l'environnement de développement.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $database = $this->check(fn () => DB::select('select 1'));
        $redis = $this->check(fn () => Redis::connection()->ping());

        return response()->json([
            'status' => $database === 'ok' && $redis === 'ok' ? 'ok' : 'degraded',
            'app' => 'ok',
            'database' => $database,
            'redis' => $redis,
            'time' => now()->toIso8601String(),
        ]);
    }

    private function check(callable $probe): string
    {
        try {
            $probe();

            return 'ok';
        } catch (Throwable) {
            return 'indisponible';
        }
    }
}
