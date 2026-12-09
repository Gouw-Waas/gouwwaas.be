<?php

namespace App\Models;

use App\Models\Concerns\HasLogo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A scouting group of the gouw, on the map on /districten. Admins manage them.
 */
#[Fillable(['district', 'number', 'name', 'type', 'akabe', 'akabe_note', 'street', 'postal_code', 'city', 'latitude', 'longitude', 'website'])]
class ScoutGroup extends Model
{
    use HasLogo;

    public const TYPES = [
        'gemengd' => 'Scouts en Gidsen (gemengd)',
        'scouts' => 'Scouts',
        'gidsen' => 'Gidsen',
        'zeescouts' => 'Zeescouts',
    ];

    /**
     * Akabe ("Anders KAn BEst!"), separate from the type. No value: no Akabe.
     */
    public const AKABE = [
        'groep' => 'Akabegroep',
        'tak' => 'Akabetak',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    /**
     * The districts by key, in their order (App\Models\District).
     *
     * @return array<string, array{name: string, color: string, code: string}>
     */
    public static function districts(): array
    {
        return District::ordered()
            ->mapWithKeys(fn (District $district) => [$district->key => $district->only(['name', 'color', 'code'])])
            ->all();
    }

    /**
     * All groups by district name (both alphabetical), for a dropdown (e.g. the responsible group
     * on a certificate).
     *
     * @return array<string, list<self>>
     */
    public static function byDistrict(): array
    {
        $districts = static::districts();
        $groups = [];
        foreach (static::orderBy('name')->get() as $group) {
            $groups[$districts[$group->district]['name'] ?? $group->district][] = $group;
        }
        ksort($groups);

        return $groups;
    }

    public function districtName(): string
    {
        return District::where('key', $this->district)->value('name') ?? $this->district;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function hasAkabe(): bool
    {
        return isset(self::AKABE[$this->akabe]);
    }

    public function akabeLabel(): ?string
    {
        return self::AKABE[$this->akabe] ?? null;
    }

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /**
     * Anchor on /districten that opens this group on the map, e.g. "groep-o3101g".
     */
    public function anchor(): string
    {
        return 'groep-'.Str::lower($this->number);
    }

    public function websiteLabel(): ?string
    {
        if (! $this->website) {
            return null;
        }

        $host = (string) parse_url($this->website, PHP_URL_HOST);

        return preg_replace('/^www\./', '', $host) ?: $this->website;
    }

    protected function logoDirectory(): string
    {
        return 'logos/groepen';
    }

    /**
     * Route planner link to the meeting place.
     */
    public function directionsUrl(): string
    {
        $destination = $this->hasLocation()
            ? $this->latitude.','.$this->longitude
            : "{$this->street}, {$this->postal_code} {$this->city}";

        return 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($destination);
    }
}
