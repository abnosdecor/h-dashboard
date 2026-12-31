<?php

namespace HDashboard\Hardware\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\SharesGisQueryHelpers;
use App\Http\Controllers\Controller;
use App\Http\Requests\GisRequest;
use App\Services\CacheInvalidationServiceInterface;
use App\Traits\PersianNormalizer;
use HDashboard\Hardware\Models\Hardware;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class GisHardwareController extends Controller
{
    use PersianNormalizer;
    use SharesGisQueryHelpers;

    public function __construct(
        protected CacheInvalidationServiceInterface $cache
    ) {}

    /**
     * Get hardware as GeoJSON FeatureCollection with parent unit location.
     * Query params: bbox, type, shutdown, mark
     */
    public function index(GisRequest $request): JsonResponse
    {
        $accessibleIds = $request->accessibleIds();
        $bbox = $this->normalizedBbox($request);
        $extra = array_filter([
            'type' => $request->filled('type') ? $request->type : null,
            'shutdown' => $request->filled('shutdown') ? $request->boolean('shutdown') : null,
            'mark' => $request->filled('mark') ? $request->boolean('mark') : null,
        ], fn ($v) => $v !== null); // only remove null, keep false/0
        $cacheKey = $this->gisCacheKey('hardware', $accessibleIds, $bbox, $extra);

        $features = Cache::remember($cacheKey, now()->addMinutes(60), function () use ($accessibleIds, $request) {
            // Direct JOIN instead of eager-loading 3 model layers — collects only the
            // columns the GeoJSON needs (unit name/coords + person name) (#404)
            $query = Hardware::join('persons', 'hardwares.n_code', '=', 'persons.n_code')
                ->join('units', 'persons.u_id', '=', 'units.id')
                ->whereIn('persons.u_id', $accessibleIds)
                ->whereNotNull('units.lat')->whereNotNull('units.lng')
                ->select(
                    'hardwares.id',
                    'hardwares.n_code',
                    'hardwares.pc_name',
                    'hardwares.type',
                    'hardwares.os',
                    'hardwares.cpu',
                    'hardwares.ram',
                    'hardwares.hdd',
                    'hardwares.shutdown',
                    'hardwares.mark',
                    'units.id as unit_id',
                    'units.name as unit_name',
                    'units.lat as unit_lat',
                    'units.lng as unit_lng',
                    'persons.f_name',
                    'persons.l_name'
                );

            $this->applyBboxAliased($query, $request);

            if ($request->filled('type')) {
                $type = self::normalizeForQuery((string) $request->type);
                $query->where('hardwares.type', 'LIKE', "%{$type}%");
            }
            if ($request->filled('shutdown')) {
                $query->where('hardwares.shutdown', $request->boolean('shutdown'));
            }
            if ($request->filled('mark')) {
                $query->where('hardwares.mark', $request->boolean('mark'));
            }

            $hardware = $query->limit(1000)->get();

            return $hardware->map(function ($hw) {
                return [
                    'type' => 'Feature',
                    'id' => $hw->id,
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [(float) $hw->unit_lng, (float) $hw->unit_lat],
                    ],
                    'properties' => [
                        'id' => $hw->id,
                        'n_code' => $hw->n_code,
                        'pc_name' => $hw->pc_name,
                        'type' => $hw->type,
                        'os' => $hw->os,
                        'cpu' => $hw->cpu,
                        'ram' => $hw->ram,
                        'hdd' => $hw->hdd,
                        'shutdown' => (bool) $hw->shutdown,
                        'mark' => (bool) $hw->mark,
                        'unit' => [
                            'id' => $hw->unit_id,
                            'name' => $hw->unit_name,
                        ],
                        'person' => [
                            'n_code' => $hw->n_code,
                            'name' => trim($hw->f_name.' '.$hw->l_name),
                        ],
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
