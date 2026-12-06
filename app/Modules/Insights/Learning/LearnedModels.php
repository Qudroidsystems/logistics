<?php

namespace App\Modules\Insights\Learning;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Saves and loads the nightly models (cached for an hour). */
class LearnedModels
{
    public static function save(string $name, array $weights, int $samples, array $metrics = []): void
    {
        DB::table('learned_models')->upsert([[
            'name' => $name, 'weights' => json_encode($weights), 'samples' => $samples, 'metrics' => json_encode($metrics), 'trained_at' => now(),
        ]], ['name'], ['weights', 'samples', 'metrics', 'trained_at']);
        Cache::forget("learned_model_{$name}");
    }

    /** @return array{weights: array, samples: int, metrics: array}|null */
    public static function get(string $name): ?array
    {
        try {
            return Cache::remember("learned_model_{$name}", 3600, function () use ($name) {
                $r = DB::table('learned_models')->where('name', $name)->first();

                return $r ? ['weights' => json_decode($r->weights, true), 'samples' => (int) $r->samples, 'metrics' => json_decode((string) $r->metrics, true) ?: []] : null;
            });
        } catch (\Throwable) {
            return null;
        }
    }

    public static function all()
    {
        try {
            return DB::table('learned_models')->orderBy('name')->get();
        } catch (\Throwable) {
            return collect();
        }
    }
}
