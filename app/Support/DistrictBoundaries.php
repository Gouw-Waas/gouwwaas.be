<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The district outlines on the map on /districten, read from the GeoJSON file in
 * config('gouw.boundaries') (resources/geo/district-borders.geojson).
 *
 * Features are matched to the districts in config/gouw.php by their "District" property
 * (the district's name). Coordinates are turned around to Leaflet's [latitude, longitude]
 * and simplified: the source has a point every few metres, which would make the page
 * ten times heavier without a visible difference. Rings without area (drawing leftovers)
 * are dropped. The result is cached until the file changes.
 */
class DistrictBoundaries
{
    /** Points closer than this to the simplified line are left out, in metres. */
    private const TOLERANCE = 2.0;

    /** Rings smaller than this are drawing leftovers, in square metres. */
    private const MIN_AREA = 1.0;

    /** Decimals kept: 5 is about a metre. */
    private const PRECISION = 5;

    private const METRES_PER_DEGREE = 111_320;

    /**
     * Per district key: a list of rings (outline, then holes) for a district in one piece,
     * or a list of such lists for one in several parts; both as Leaflet's L.polygon takes them.
     *
     * @return array<string, array<mixed>>
     */
    public static function all(): array
    {
        $file = config('gouw.boundaries');

        if (! $file || ! is_file($file)) {
            return [];
        }

        // Not for security: only so the key changes with the file.
        $key = 'district-boundaries:'.hash('xxh128', $file.'|'.filemtime($file).'|'.filesize($file));

        return Cache::rememberForever($key, fn () => self::read($file));
    }

    /** @return array<string, array<mixed>> */
    private static function read(string $file): array
    {
        /** @var array<string, array{name: string, color: string}> $districts */
        $districts = config('gouw.districts');
        $keys = [];
        foreach ($districts as $key => $district) {
            $keys[Str::lower($district['name'])] = $key;
        }

        $geojson = json_decode((string) file_get_contents($file), true);
        $boundaries = [];

        foreach ($geojson['features'] ?? [] as $feature) {
            $key = $keys[Str::lower(trim($feature['properties']['District'] ?? ''))] ?? null;
            $geometry = $feature['geometry'] ?? [];

            if (! $key) {
                continue;
            }

            $boundary = match ($geometry['type'] ?? null) {
                'Polygon' => self::polygon($geometry['coordinates']),
                'MultiPolygon' => array_values(array_filter(array_map(self::polygon(...), $geometry['coordinates']))),
                default => [],
            };

            if ($boundary) {
                $boundaries[$key] = $boundary;
            }
        }

        return $boundaries;
    }

    /**
     * @param  array<int, array<int, array{0: float, 1: float}>>  $rings  GeoJSON [longitude, latitude]
     * @return array<int, array<int, array{0: float, 1: float}>> [latitude, longitude]; empty without an outline
     */
    private static function polygon(array $rings): array
    {
        $result = [];

        foreach ($rings as $index => $ring) {
            if (abs(self::area($ring)) < self::MIN_AREA) {
                if ($index === 0) {
                    return []; // without an outer ring the holes mean nothing
                }

                continue;
            }

            $result[] = array_map(
                fn (array $point) => [round($point[1], self::PRECISION), round($point[0], self::PRECISION)],
                self::simplify($ring),
            );
        }

        return $result;
    }

    /**
     * Ring area in square metres (shoelace formula, flat projection around the ring).
     *
     * @param  array<int, array{0: float, 1: float}>  $ring
     */
    private static function area(array $ring): float
    {
        if (count($ring) < 4) {
            return 0.0;
        }

        $scale = cos(deg2rad($ring[0][1]));
        $sum = 0.0;

        for ($i = 1, $n = count($ring); $i < $n; $i++) {
            $sum += $ring[$i - 1][0] * $ring[$i][1] - $ring[$i][0] * $ring[$i - 1][1];
        }

        return $sum / 2 * $scale * self::METRES_PER_DEGREE ** 2;
    }

    /**
     * Douglas-Peucker: keeps the points that matter for the shape (iterative, the
     * rings have thousands of points). The first and last point (the same one) stay.
     *
     * @param  array<int, array{0: float, 1: float}>  $ring
     * @return array<int, array{0: float, 1: float}>
     */
    private static function simplify(array $ring): array
    {
        $count = count($ring);
        if ($count < 5) {
            return $ring;
        }

        // Work in metres, so the tolerance means the same east-west as north-south.
        $scale = cos(deg2rad($ring[0][1])) * self::METRES_PER_DEGREE;
        $points = array_map(fn (array $p) => [$p[0] * $scale, $p[1] * self::METRES_PER_DEGREE], $ring);

        $keep = [0 => true, $count - 1 => true];
        $stack = [[0, $count - 1]];

        while ($stack) {
            [$first, $last] = array_pop($stack);
            [$ax, $ay] = $points[$first];
            [$bx, $by] = $points[$last];
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $length = $dx * $dx + $dy * $dy;

            $furthest = null;
            $distance = 0.0;

            for ($i = $first + 1; $i < $last; $i++) {
                [$px, $py] = $points[$i];
                // Distance to the segment; for a closed ring the first "segment" is a single point.
                $t = $length > 0 ? max(0, min(1, (($px - $ax) * $dx + ($py - $ay) * $dy) / $length)) : 0;
                $d = hypot($px - $ax - $t * $dx, $py - $ay - $t * $dy);

                if ($d > $distance) {
                    $distance = $d;
                    $furthest = $i;
                }
            }

            if ($furthest !== null && $distance > self::TOLERANCE) {
                $keep[$furthest] = true;
                $stack[] = [$first, $furthest];
                $stack[] = [$furthest, $last];
            }
        }

        ksort($keep);

        return array_values(array_intersect_key($ring, $keep));
    }
}
