<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\SharesGisQueryHelpers;
use App\Http\Controllers\Controller;
use App\Http\Requests\GisRequest;
use App\Http\Requests\UnitScopedRequest;
use App\Models\Ticket;
use App\Models\Unit;
use App\Services\CacheInvalidationServiceInterface;
use App\Traits\PersianNormalizer;
use HDashboard\Hardware\Models\Hardware;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class GisController extends Controller
{
    use PersianNormalizer;
    use SharesGisQueryHelpers;

    public function __construct(
        protected CacheInvalidationServiceInterface $cache
    ) {}

    /**
     * Apply bbox spatial filter using lat/lng columns (works without geom column).
     *
     * The viewport has already been validated into an array by GisRequest, so
     * there is no "malformed means unfiltered" branch left (#1721).
     */
    protected function applyBbox($query, UnitScopedRequest $request)
    {
        $box = $request->bboxOrNull();

        if ($box === null) {
            return $query;
        }

        $query->whereBetween('lat', [$box['minLat'], $box['maxLat']])
            ->whereBetween('lng', [$box['minLon'], $box['maxLon']]);

        return $query;
    }

    /**
     * Get units as GeoJSON FeatureCollection within spatial bounds.
     * Query params: bbox (minLon,minLat,maxLon,maxLat)
     */
    public function units(GisRequest $request): JsonResponse
    {
        $accessibleIds = $request->accessibleIds();
        $bbox = $this->normalizedBbox($request);
        $cacheKey = $this->gisCacheKey('units', $accessibleIds, $bbox);

        $features = Cache::remember($cacheKey, now()->addMinutes(60), function () use ($accessibleIds, $request) {
            $query = Unit::whereIn('id', $accessibleIds)
                ->whereNotNull('lat')
                ->whereNotNull('lng')
                ->select('id', 'name', 'unit_type_id', 'parent_id', 'region_id', 'lat', 'lng');

            $this->applyBbox($query, $request);

            $units = $query->limit(1000)->get();

            return $units->map(function ($unit) {
                return [
                    'type' => 'Feature',
                    'id' => $unit->id,
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [(float) $unit->lng, (float) $unit->lat],
                    ],
                    'properties' => [
                        'id' => $unit->id,
                        'name' => $unit->name,
                        'unit_type_id' => $unit->unit_type_id,
                        'parent_id' => $unit->parent_id,
                        'region_id' => $unit->region_id,
                        'lat' => (float) $unit->lat,
                        'lng' => (float) $unit->lng,
                    ],
                ];
            })->values()->all();
        });

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
        ]);
    }

    /**
     * Get tickets as GeoJSON FeatureCollection with unit location.
     * Query params: bbox, priority, status
     */
    public function tickets(GisRequest $request): JsonResponse
    {
        $accessibleIds = $request->accessibleIds();
        $bbox = $this->normalizedBbox($request);
        $extra = array_filter([
            'priority' => $request->filled('priority') ? $request->priority : null,
            'status' => $request->filled('status') ? $request->status : null,
        ], fn ($v) => $v !== null);
        $cacheKey = $this->gisCacheKey('tickets', $accessibleIds, $bbox, $extra);

        $features = Cache::remember($cacheKey, now()->addMinutes(60), function () use ($accessibleIds, $request) {
            // Only the columns the GeoJSON feature serializes are hydrated — the
            // ticket body (`content`) is never selected. Any new `properties`
            // field must be added here AND in the map below.
            $query = Ticket::query()
                ->with('unit:id,name,lat,lng')
                ->select(
                    'tickets.id',
                    'tickets.ticket_code',
                    'tickets.subject',
                    'tickets.priority',
                    'tickets.status',
                    'tickets.unit_id',
                )
                ->whereIn('unit_id', $accessibleIds)
                ->whereHas('unit', function ($q) use ($request) {
                    $q->whereNotNull('lat')->whereNotNull('lng');
                    $this->applyBbox($q, $request);
                });

            if ($request->filled('priority')) {
                $query->where('priority', (string) $request->priority);
            }
            if ($request->filled('status')) {
                $query->where('status', (string) $request->status);
            }

            $tickets = $query->limit(1000)->get();

            return $tickets->map(function ($ticket) {
                $unit = $ticket->unit;

                return [
                    'type' => 'Feature',
                    'id' => $ticket->id,
                    'geometry' => $unit ? [
                        'type' => 'Point',
                        'coordinates' => [(float) $unit->lng, (float) $unit->lat],
                    ] : null,
                    'properties' => [
                        'id' => $ticket->id,
                        'ticket_code' => $ticket->ticket_code,
                        'title' => $ticket->subject,
                        'priority' => $ticket->priority,
                        'status' => $ticket->status,
                        'unit' => $unit ? [
                            'id' => $unit->id,
                            'name' => $unit->name,
                        ] : null,
                    ],
                ];
            })->values()->all();
        });

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
        ]);
    }

    /**
     * Get summary stats for current viewport.
     * Query params: bbox
     */
    public function stats(GisRequest $request): JsonResponse
    {
        $accessibleIds = $request->accessibleIds();
        $bbox = $this->normalizedBbox($request);
        $cacheKey = $this->gisCacheKey('stats', $accessibleIds, $bbox);

        $data = Cache::remember($cacheKey, now()->addMinutes(60), function () use ($accessibleIds, $request) {
            // Build bbox conditions once and reuse across all three counts (#402)
            $bboxConditions = [];
            if (($box = $request->bboxOrNull()) !== null) {
                $bboxConditions = [
                    ['units.lat', '>=', $box['minLat']],
                    ['units.lat', '<=', $box['maxLat']],
                    ['units.lng', '>=', $box['minLon']],
                    ['units.lng', '<=', $box['maxLon']],
                ];
            }

            // Units count (in bbox)
            $unitsCount = Unit::whereIn('id', $accessibleIds)
                ->whereNotNull('lat')->whereNotNull('lng')
                ->when($bboxConditions, fn ($q) => $q->where($bboxConditions))
                ->count();

            // Hardware count (in bbox via person.unit) — direct JOIN instead of whereHas (#402)
            $hardwareCount = Hardware::join('persons', 'hardwares.n_code', '=', 'persons.n_code')
                ->join('units', 'persons.u_id', '=', 'units.id')
                ->whereIn('persons.u_id', $accessibleIds)
                ->whereNotNull('units.lat')->whereNotNull('units.lng')
                ->when($bboxConditions, fn ($q) => $q->where($bboxConditions))
                ->count();

            // Open tickets count (in bbox via unit) — direct JOIN instead of whereHas (#402)
            // #1728: "open" is Ticket::openSql()'s predicate — rejected is closed.
            $ticketsCount = Ticket::join('units', 'tickets.unit_id', '=', 'units.id')
                ->whereIn('tickets.unit_id', $accessibleIds)
                ->open()
                ->whereNotNull('units.lat')->whereNotNull('units.lng')
                ->when($bboxConditions, fn ($q) => $q->where($bboxConditions))
                ->count();

            return [
                'units' => $unitsCount,
                'hardware' => $hardwareCount,
                'open_tickets' => $ticketsCount,
            ];
        });

        return response()->json($data);
    }

    /**
     * Get clustered units for low zoom levels.
     * Query params: zoom, bbox
     */
    public function clusters(GisRequest $request): JsonResponse
    {
        $accessibleIds = $request->accessibleIds();
        $bbox = $this->normalizedBbox($request);
        $zoom = (int) $request->get('zoom', 10);
        $cacheKey = $this->gisCacheKey('clusters', $accessibleIds, $bbox, ['zoom' => $zoom]);

        $features = Cache::remember($cacheKey, now()->addMinutes(60), function () use ($accessibleIds, $request, $zoom) {
            // Grid size in degrees, adjusted by zoom
            $gridSize = max(0.005, 0.5 / pow(2, $zoom - 2));

            // Build query with raw SQL for grouping (#400)
            // Portable grid bucketing: snap to the nearest grid line via ROUND(l/g)*g —
            // equivalent to PostGIS ST_SnapToGrid but works on sqlite/MySQL/PG.
            $selectRaw = sprintf(
                'COUNT(*) as count,
                ROUND(lng / %f) * %f as lng_key,
                ROUND(lat / %f) * %f as lat_key,
                AVG(lat) as lat,
                AVG(lng) as lng',
                $gridSize, $gridSize, $gridSize, $gridSize
            );

            $query = Unit::whereIn('id', $accessibleIds)
                ->whereNotNull('lat')->whereNotNull('lng')
                ->selectRaw($selectRaw);

            $this->applyBbox($query, $request);

            $clusters = $query
                ->groupBy('lat_key', 'lng_key')
                ->get();

            return $clusters->map(function ($cluster) {
                return [
                    'type' => 'Feature',
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [(float) $cluster->lng, (float) $cluster->lat],
                    ],
                    'properties' => [
                        'count' => (int) $cluster->count,
                    ],
                ];
            })->values()->all();
        });

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
        ]);
    }
}
