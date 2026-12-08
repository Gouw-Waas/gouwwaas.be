<?php

namespace Tests\Feature\Concerns;

use App\Certificates\Stamp;
use App\Models\ScoutGroup;
use Illuminate\Support\Facades\Storage;

/**
 * A stamp on the (fake) private disk and a group to be the responsible organiser.
 */
trait SetsUpCertificates
{
    /** A 1×1 PNG. */
    protected const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC';

    protected ScoutGroup $group;

    protected function setUpCertificates(): void
    {
        Storage::fake(Stamp::DISK);
        Storage::disk(Stamp::DISK)->put(Stamp::PATH, base64_decode(self::PNG));

        $this->group = ScoutGroup::create([
            'district' => 'lelie', 'number' => 'T9901X', 'name' => 'Scouts Testdorp', 'type' => 'gemengd',
            'street' => 'Kerkstraat 1', 'postal_code' => '9120', 'city' => 'Beveren',
        ]);
    }

    /**
     * What an activity with vormingsuren needs for its certificates.
     *
     * @return array{organiser_group_id: int, training_lead: string}
     */
    protected function certificateDetails(): array
    {
        return ['organiser_group_id' => $this->group->id, 'training_lead' => 'lelie'];
    }
}
