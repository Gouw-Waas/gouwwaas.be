<?php

namespace Tests\Feature;

use App\Models\District;
use App\Support\DistrictBoundaries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DistrictBoundariesTest extends TestCase
{
    use RefreshDatabase;

    private ?string $file = null;

    protected function tearDown(): void
    {
        if ($this->file) {
            @unlink($this->file);
        }

        parent::tearDown();
    }

    /** @param array<int, array<string, mixed>> $features */
    private function useGeoJson(array $features): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'geo');
        file_put_contents($this->file, json_encode(['type' => 'FeatureCollection', 'features' => $features]));
        config(['gouw.boundaries' => $this->file]);
    }

    /**
     * @param  array<mixed>  $coordinates
     * @return array<string, mixed>
     */
    private function feature(string $key, string $type, array $coordinates): array
    {
        return [
            'type' => 'Feature',
            'properties' => ['key' => $key],
            'geometry' => ['type' => $type, 'coordinates' => $coordinates],
        ];
    }

    public function test_every_district_gets_its_outline_on_the_map(): void
    {
        $data = json_decode((string) str($this->get('/districten')->assertOk()->getContent())
            ->between('window.districtMap = ', ';</script>'), true);

        foreach ($data['districts'] as $district) {
            $this->assertNotNull($district['boundary'], "{$district['key']} has no outline");
            $ring = $district['boundary'][0];
            $this->assertGreaterThan(100, count($ring));

            // [latitude, longitude] in the Waasland, as Leaflet expects.
            [$lat, $lng] = $ring[0];
            $this->assertTrue($lat > 50.9 && $lat < 51.4 && $lng > 3.8 && $lng < 4.4, "{$district['key']}: $lat, $lng");
        }
    }

    public function test_the_outlines_are_simplified_to_keep_the_page_light(): void
    {
        $points = collect(DistrictBoundaries::all())->flatten(2)->count() / 2;

        $this->assertLessThan(6000, $points); // the source file has over 15 000
        $this->assertLessThan(150_000, strlen(json_encode(DistrictBoundaries::all())));
    }

    public function test_it_matches_districts_by_key_and_flips_coordinates(): void
    {
        $this->useGeoJson([
            $this->feature('land-van-aymon', 'Polygon', [[[4.0, 51.0], [4.1, 51.0], [4.1, 51.1], [4.0, 51.0]]]),
            $this->feature('nergens', 'Polygon', [[[4.0, 51.0], [4.1, 51.0], [4.1, 51.1], [4.0, 51.0]]]),
        ]);

        $this->assertSame(['land-van-aymon' => [[[51.0, 4.0], [51.0, 4.1], [51.1, 4.1], [51.0, 4.0]]]], DistrictBoundaries::all());
    }

    public function test_it_drops_rings_without_area_and_keeps_multipolygons(): void
    {
        $this->useGeoJson([
            // A real outline plus a degenerate "hole" of a few centimetres.
            $this->feature('lelie', 'Polygon', [
                [[4.0, 51.0], [4.1, 51.0], [4.1, 51.1], [4.0, 51.0]],
                [[4.05, 51.05], [4.0500001, 51.0500001], [4.05, 51.0500002], [4.05, 51.05]],
            ]),
            $this->feature('durme', 'MultiPolygon', [
                [[[4.0, 51.0], [4.1, 51.0], [4.1, 51.1], [4.0, 51.0]]],
                [[[3.9, 51.0], [3.95, 51.0], [3.95, 51.05], [3.9, 51.0]]],
            ]),
        ]);

        $boundaries = DistrictBoundaries::all();
        $this->assertCount(1, $boundaries['lelie']);
        $this->assertCount(2, $boundaries['durme']);
        $this->assertSame([[51.0, 3.9], [51.0, 3.95], [51.05, 3.95], [51.0, 3.9]], $boundaries['durme'][1][0]);
    }

    public function test_a_renamed_district_keeps_its_outline(): void
    {
        District::where('key', 'klaas')->update(['name' => 'Klaasland']);
        Cache::flush();

        $this->assertArrayHasKey('klaas', DistrictBoundaries::all());
    }

    public function test_without_a_file_there_are_no_outlines(): void
    {
        config(['gouw.boundaries' => storage_path('nope.geojson')]);

        $this->assertSame([], DistrictBoundaries::all());
        $this->get('/districten')->assertOk();
    }
}
