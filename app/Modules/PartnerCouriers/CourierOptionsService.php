<?php

namespace App\Modules\PartnerCouriers;

use App\Modules\Partner\RouteEstimator;

use App\Modules\Pricing\NoPricingPlan;
use App\Modules\Pricing\QuoteService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Courier choices for a merchant's checkout (POST /api/v1/partner/quotes/options).
 *
 * Every eligible provider × service is priced with the real QuoteService, so each option is a stored quote.
 * The option id is the quote's public id: when the merchant books later (often hours after checkout, once the
 * parcel is packed) the delivery is re-priced with the same provider and service, and booked only if the new
 * price is within the merchant's max_price.
 *
 * Money is in kobo (minor units), like the rest of the platform.
 */
class CourierOptionsService
{
    /** Services offered for an ordinary parcel when the merchant doesn't ask for specific ones. */
    public const DEFAULT_SERVICE_CODES = ['instant', 'same_day', 'next_day'];

    /** Upper bound on providers priced per request (each price is a stored quote). */
    private const MAX_PROVIDERS = 15;

    public function __construct(private QuoteService $quotes, private RouteEstimator $routes)
    {
    }

    /**
     * @param  array  $d  pickup{line1,lat,lng}, dropoff{line1,lat,lng}, weight_g?, fragile?, declared_value?, cod_amount?,
     *                    service_codes?[], service_type_id?, city_id?
     * @return array{marketplace: array, options: array<int, array>}
     */
    public function options(object $client, object $merchant, array $d): array
    {
        $route = $this->routes->estimate($d['pickup']['lat'], $d['pickup']['lng'], $d['dropoff']['lat'], $d['dropoff']['lng']);
        $cityId = (int) ($d['city_id'] ?? $this->resolveCity((float) $d['pickup']['lat'], (float) $d['pickup']['lng']));
        $services = $this->services($d);
        if ($services->isEmpty()) {
            throw new RuntimeException('No delivery services are set up yet.');
        }

        $pref = DB::table('merchant_provider_preferences')->where('merchant_id', $merchant->id)->first();
        $operators = $this->operators($merchant, $pref, $services->keys()->all());
        $ratings = $this->ratings($operators->keys()->all());
        $minRating = $pref && $pref->min_rating !== null ? (float) $pref->min_rating : null;

        $options = [];
        foreach ($operators as $opId => $op) {
            $rating = $ratings[$opId] ?? null;
            if ($minRating !== null && $rating && $rating['count'] >= 3 && $rating['avg'] < $minRating) {
                continue; // a provider with too few ratings is not judged yet
            }
            foreach ($services as $serviceId => $service) {
                try {
                    $q = $this->price($client, $opId, $serviceId, $cityId, $route, $d);
                } catch (NoPricingPlan) {
                    continue;
                }
                if ($pref && $pref->max_price !== null && $q['total'] > (int) $pref->max_price) {
                    continue;
                }
                $options[] = [
                    'option_id' => (string) DB::table('quotes')->where('id', $q['quote_id'])->value('public_id'),
                    'own' => (int) $opId === (int) $merchant->operator_id,
                    'provider' => [
                        'id' => (int) $opId,
                        'name' => $op->display_name,
                        'logo' => $this->logo($op),
                        'rating' => $rating ? round($rating['avg'], 1) : null,
                        'rating_count' => $rating['count'] ?? 0,
                    ],
                    'service' => ['code' => $service->code, 'name' => $service->name],
                    'eta' => $this->eta($service, $route['duration_s']),
                    'price' => (int) $q['total'],
                    'currency' => CourierDeliveryService::currency(),
                    'distance_m' => (int) $route['distance_m'],
                    'expires_at' => now()->addMinutes(QuoteService::QUOTE_TTL_MINUTES)->toIso8601String(),
                    'tags' => [],
                ];
            }
        }

        usort($options, fn ($a, $b) => [$a['price'], $a['eta']['minutes'] ?? PHP_INT_MAX] <=> [$b['price'], $b['eta']['minutes'] ?? PHP_INT_MAX]);
        $this->tag($options);

        return ['options' => array_values($options), 'distance_m' => (int) $route['distance_m'], 'city_id' => $cityId];
    }

    /**
     * Re-price a chosen option for booking. Returns the fresh quote plus the provider and service it was for.
     *
     * @return array{quote: array, operator_id: int, service_type_id: int, city_id: int, route: array}
     */
    public function reprice(object $client, object $merchant, string $optionId, array $d): array
    {
        $old = DB::table('quotes')->where('public_id', $optionId)->first();
        if (! $old) {
            throw new RuntimeException('That delivery option is not known. Ask for delivery options again.');
        }
        $req = json_decode((string) $old->request, true) ?: [];
        if (($req['merchant_id'] ?? null) !== null && (int) $req['merchant_id'] !== (int) $merchant->id) {
            throw new RuntimeException('That delivery option belongs to another merchant.');
        }
        $op = DB::table('operators')->where('id', $old->operator_id)->where('status', 'active')->first();
        if (! $op) {
            throw new RuntimeException('That provider is no longer taking deliveries. Choose another option.');
        }

        $route = $this->routes->estimate($d['pickup']['lat'], $d['pickup']['lng'], $d['dropoff']['lat'], $d['dropoff']['lng']);
        $cityId = (int) ($req['city_id'] ?? $this->resolveCity((float) $d['pickup']['lat'], (float) $d['pickup']['lng']));
        $q = $this->price($client, (int) $old->operator_id, (int) $old->service_type_id, $cityId, $route, $d, $merchant->id);

        return ['quote' => $q, 'operator_id' => (int) $old->operator_id, 'service_type_id' => (int) $old->service_type_id, 'city_id' => $cityId, 'route' => $route];
    }

    /** The service area: the launched city whose boundary holds the point, else the nearest launched city. */
    public function resolveCity(float $lat, float $lng): int
    {
        $inside = DB::selectOne("SELECT id FROM cities WHERE launch_status IN ('beta','live') AND bounds IS NOT NULL AND ST_Covers(bounds, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography) ORDER BY id LIMIT 1", [$lng, $lat]);
        if ($inside) {
            return (int) $inside->id;
        }
        $nearest = DB::selectOne("SELECT id FROM cities WHERE launch_status IN ('beta','live') AND centre IS NOT NULL ORDER BY ST_Distance(centre, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography) LIMIT 1", [$lng, $lat])
            ?? DB::selectOne('SELECT id FROM cities ORDER BY id LIMIT 1');
        if (! $nearest) {
            throw new RuntimeException('No service area has been set up yet.');
        }

        return (int) $nearest->id;
    }

    // ── Internals ────────────────────────────────────────────────────────────

    private function price(object $client, int $operatorId, int $serviceTypeId, int $cityId, array $route, array $d, ?int $merchantId = null): array
    {
        return $this->quotes->quote([
            'operator_id' => $operatorId, 'service_type_id' => $serviceTypeId, 'city_id' => $cityId,
            'vehicle_type_id' => $d['vehicle_type_id'] ?? null, 'weight_g' => (int) ($d['weight_g'] ?? 0),
            'fragile' => (bool) ($d['fragile'] ?? false), 'declared_value' => (int) ($d['declared_value'] ?? 0),
            'cod_amount' => (int) ($d['cod_amount'] ?? 0),
            'stops' => [['type' => 'pickup'] + $d['pickup'], ['type' => 'dropoff'] + $d['dropoff']],
            'merchant_id' => $merchantId ?? $client->merchant_id,
            'is_test' => $client->environment !== 'live',
        ] + $route);
    }

    /** @return \Illuminate\Support\Collection<int, object> service_types keyed by id */
    private function services(array $d)
    {
        $q = DB::table('service_types')->where('active', true);
        if (! empty($d['service_type_id'])) {
            $q->where('id', (int) $d['service_type_id']);
        } else {
            $codes = ! empty($d['service_codes']) ? (array) $d['service_codes'] : self::DEFAULT_SERVICE_CODES;
            $q->whereIn('code', $codes);
        }

        return $q->orderByRaw('sla_minutes IS NULL, sla_minutes')->get(['id', 'code', 'name', 'sla_minutes'])->keyBy('id');
    }

    /** Providers the merchant may use that have an active price list for one of the services. One query. */
    private function operators(object $merchant, ?object $pref, array $serviceIds)
    {
        $exclude = $pref && $pref->exclude_operator_ids ? (json_decode($pref->exclude_operator_ids, true) ?: []) : [];
        $only = $pref && in_array($pref->mode, ['preferred_list', 'contracted'], true) && $pref->preferred_operator_ids
            ? (json_decode($pref->preferred_operator_ids, true) ?: []) : [];

        $q = DB::table('operators')->where('status', 'active')
            ->whereIn('type', ['company', 'franchise', 'independent_driver'])
            ->whereExists(fn ($w) => $w->select(DB::raw(1))->from('pricing_plans')
                ->whereColumn('pricing_plans.operator_id', 'operators.id')
                ->whereIn('pricing_plans.service_type_id', $serviceIds)
                ->where('pricing_plans.status', 'active'));
        if ($only) {
            // The merchant's own fleet is always allowed alongside a preferred list.
            $q->whereIn('id', array_merge($only, array_filter([(int) $merchant->operator_id])));
        }
        if ($exclude) {
            $q->whereNotIn('id', $exclude);
        }

        return $q->orderBy('id')->limit(self::MAX_PROVIDERS)->get(['id', 'display_name', 'branding'])->keyBy('id');
    }

    /** @return array<int, array{avg: float, count: int}> public provider ratings, one query */
    private function ratings(array $operatorIds): array
    {
        if (! $operatorIds) {
            return [];
        }

        return DB::table('ratings')->where('ratee_type', 'operator')->whereIn('ratee_id', $operatorIds)
            ->where(fn ($w) => $w->whereNull('moderation_status')->orWhere('moderation_status', '!=', 'rejected'))
            ->groupBy('ratee_id')->selectRaw('ratee_id, AVG(score) AS avg, COUNT(*) AS cnt')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->ratee_id => ['avg' => (float) $r->avg, 'count' => (int) $r->cnt]])->all();
    }

    private function logo(object $op): ?string
    {
        $b = $op->branding ? (json_decode($op->branding, true) ?: []) : [];
        $logo = $b['logo'] ?? $b['logo_url'] ?? null;
        if (! $logo) {
            return null;
        }

        return preg_match('#^https?://#', $logo) ? $logo : url('storage/'.ltrim($logo, '/'));
    }

    /** "About 45 min" for instant services (route time + pickup), else the service promise ("Same day"). */
    private function eta(object $service, int $durationS): array
    {
        $routeMin = (int) ceil($durationS / 60) + 20; // pickup and hand-over
        $minutes = $service->sla_minutes !== null ? max($routeMin, (int) $service->sla_minutes) : null;

        $label = match (true) {
            $service->code === 'instant' => 'About '.($routeMin < 60 ? "{$routeMin} min" : round($routeMin / 60, 1).' h'),
            $service->code === 'same_day' => 'Same day',
            $service->code === 'next_day' => 'Next day',
            $minutes !== null && $minutes < 1440 => 'Within '.(int) ceil($minutes / 60).' hours',
            $minutes !== null => 'Within '.(int) ceil($minutes / 1440).' days',
            default => $service->name,
        };

        return ['label' => $label, 'minutes' => $service->code === 'instant' ? $routeMin : $minutes];
    }

    /** cheapest / fastest / top_rated badges for the checkout list. */
    private function tag(array &$options): void
    {
        if (count($options) < 2) {
            return;
        }
        $options[0]['tags'][] = 'cheapest';
        $fast = collect($options)->filter(fn ($o) => $o['eta']['minutes'] !== null)->sortBy('eta.minutes')->keys()->first();
        if ($fast !== null && $fast !== 0) {
            $options[$fast]['tags'][] = 'fastest';
        }
        $top = collect($options)->filter(fn ($o) => ($o['provider']['rating_count'] ?? 0) >= 3)->sortByDesc('provider.rating')->keys()->first();
        if ($top !== null) {
            $options[$top]['tags'][] = 'top_rated';
        }
    }
}
