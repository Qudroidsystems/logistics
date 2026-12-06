<?php

namespace App\Modules\Dispatch;

/**
 * The order to visit the stops of a driver's jobs: each job's stops stay in their own order (a parcel is never
 * dropped before it is picked up), and among the stops that can come next the nearest goes first. Greedy nearest
 * neighbour: not a perfect route, but it stops a driver crossing town and back with three parcels from one shop.
 */
class RunPlanner
{
    /**
     * @param  array<int, array{key:string, job:string, seq:int, lat:?float, lng:?float}>  $stops  stops still to do
     * @return array<int, string> stop keys in visiting order
     */
    public static function order(?float $fromLat, ?float $fromLng, array $stops): array
    {
        $byJob = [];
        foreach ($stops as $s) {
            $byJob[$s['job']][] = $s;
        }
        foreach ($byJob as &$list) {
            usort($list, fn ($a, $b) => $a['seq'] <=> $b['seq']);
        }
        unset($list);

        $out = [];
        $here = $fromLat !== null && $fromLng !== null ? [$fromLat, $fromLng] : null;
        while ($byJob) {
            $best = null;
            $bestD = INF;
            foreach ($byJob as $job => $list) {
                $c = $list[0];
                // Without a position to start from, the first job's next stop goes first (input order).
                $d = ($here && $c['lat'] !== null && $c['lng'] !== null)
                    ? ManualAssignmentService::metresBetween($here[0], $here[1], (float) $c['lat'], (float) $c['lng'])
                    : ($here ? INF - 1 : (float) count($out));
                if ($best === null || $d < $bestD) {
                    $best = $job;
                    $bestD = $d;
                }
            }
            $next = array_shift($byJob[$best]);
            $out[] = $next['key'];
            if ($next['lat'] !== null && $next['lng'] !== null) {
                $here = [(float) $next['lat'], (float) $next['lng']];
            }
            if (! $byJob[$best]) {
                unset($byJob[$best]);
            }
        }

        return self::improve($fromLat, $fromLng, $out, $stops);
    }

    /**
     * Route optimisation after the greedy pass: 2-opt (reverse a stretch of the run) whenever that makes the drive
     * shorter and every job's stops are still in their own order. Stops without coordinates stay where they are.
     *
     * @param  array<int, string>  $order  stop keys
     */
    public static function improve(?float $fromLat, ?float $fromLng, array $order, array $stops, int $maxPasses = 20): array
    {
        $by = [];
        foreach ($stops as $s) {
            $by[$s['key']] = $s;
        }
        $n = count($order);
        if ($n < 3 || $fromLat === null || $fromLng === null || collect($order)->contains(fn ($k) => $by[$k]['lat'] === null || $by[$k]['lng'] === null)) {
            return $order;
        }
        $length = function (array $o) use ($by, $fromLat, $fromLng) {
            $d = 0.0;
            [$lat, $lng] = [$fromLat, $fromLng];
            foreach ($o as $k) {
                $d += ManualAssignmentService::metresBetween($lat, $lng, (float) $by[$k]['lat'], (float) $by[$k]['lng']);
                [$lat, $lng] = [(float) $by[$k]['lat'], (float) $by[$k]['lng']];
            }

            return $d;
        };
        $valid = function (array $o) use ($by) {
            $last = [];
            foreach ($o as $k) {
                $job = $by[$k]['job'];
                if (isset($last[$job]) && $by[$k]['seq'] < $last[$job]) {
                    return false;
                }
                $last[$job] = $by[$k]['seq'];
            }

            return true;
        };
        $best = $length($order);
        for ($pass = 0; $pass < $maxPasses; $pass++) {
            $improved = false;
            for ($i = 0; $i < $n - 1; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $try = array_merge(array_slice($order, 0, $i), array_reverse(array_slice($order, $i, $j - $i + 1)), array_slice($order, $j + 1));
                    if (! $valid($try)) {
                        continue;
                    }
                    $len = $length($try);
                    if ($len < $best - 1) {
                        [$order, $best, $improved] = [$try, $len, true];
                    }
                }
            }
            if (! $improved) {
                break;
            }
        }

        return $order;
    }
}
