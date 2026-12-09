<?php

namespace App\Models;

use App\Models\Concerns\HasLogo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A district of the gouw: name, colour on the map, Groepsadmin code and logo, edited by admins
 * on /districten. The set of districts is fixed (seeded by a migration); the key is used in
 * URLs, in scout_groups.district and to find the outline in resources/geo/district-borders.geojson
 * (App\Support\DistrictBoundaries).
 *
 * @property string $key
 * @property string $name
 * @property string $color
 * @property string $code
 * @property int $position
 */
#[Fillable(['key', 'name', 'color', 'code', 'position'])]
class District extends Model
{
    use HasLogo;

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    /**
     * All districts in their fixed order.
     *
     * @return Collection<int, self>
     */
    public static function ordered(): Collection
    {
        return self::query()->orderBy('position')->orderBy('id')->get();
    }

    public static function forKey(string $key): self
    {
        return self::where('key', $key)->firstOrFail();
    }

    public function name(): string
    {
        return $this->name;
    }

    protected function logoDirectory(): string
    {
        return 'logos/districten';
    }
}
