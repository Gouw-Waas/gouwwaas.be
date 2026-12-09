<?php

namespace Tests\Feature;

use App\Certificates\Stamp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Concerns\SetsUpCertificates;
use Tests\TestCase;

class CertificateSettingsTest extends TestCase
{
    use RefreshDatabase, SetsUpCertificates;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCertificates();
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function details(array $overrides = []): array
    {
        return [
            'name' => 'Gouw Test',
            'street' => 'Teststraat 1',
            'city' => '9000 Gent',
            'email' => 'bureau@example.com',
            ...$overrides,
        ];
    }

    private function png(int $kilobytes = 1): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('stempel.png', base64_decode(self::PNG).str_repeat("\0", max(0, $kilobytes * 1024 - 70)));
    }

    public function test_only_admins(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/organisatie', $this->details(['stamp' => $this->png()]))->assertForbidden();
        $this->actingAs($user)->get('/organisatie/attest/voorbeeld.pdf')->assertForbidden();
    }

    public function test_the_old_attest_tab_redirects_to_the_details(): void
    {
        $this->actingAs($this->admin)->get('/organisatie/attest')->assertRedirect('/organisatie');
    }

    public function test_upload_replaces_stamp(): void
    {
        Stamp::delete();

        $this->actingAs($this->admin)->put('/organisatie', $this->details(['stamp' => $this->png()]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/organisatie');

        $this->assertTrue(Stamp::exists());
    }

    public function test_saving_without_a_stamp_keeps_the_current_one(): void
    {
        $before = Stamp::dataUri();

        $this->actingAs($this->admin)->put('/organisatie', $this->details())->assertSessionHasNoErrors();

        $this->assertSame($before, Stamp::dataUri());
    }

    public function test_upload_validation(): void
    {
        $message = 'Laad een PNG-afbeelding op van maximaal 2 MB.';

        $this->actingAs($this->admin)->put('/organisatie', $this->details(['stamp' => UploadedFile::fake()->create('stempel.pdf', 10, 'application/pdf')]))
            ->assertSessionHasErrors(['stamp' => $message]);
        $this->actingAs($this->admin)->put('/organisatie', $this->details(['stamp' => $this->png(2100)]))->assertSessionHasErrors(['stamp' => $message]);
    }

    public function test_details_page_shows_the_stamp_and_warns_when_missing(): void
    {
        $this->actingAs($this->admin)->get('/organisatie')
            ->assertOk()
            ->assertSee('alt="Huidige stempel"', false)
            ->assertSee('Voorbeeld bekijken');

        Stamp::delete();

        $this->actingAs($this->admin)->get('/organisatie')
            ->assertOk()
            ->assertSee('Er is nog geen stempel opgeladen.')
            ->assertDontSee('Voorbeeld bekijken');
    }

    public function test_preview_is_a_pdf(): void
    {
        $response = $this->actingAs($this->admin)->get('/organisatie/attest/voorbeeld.pdf')->assertOk();
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        Stamp::delete();
        $this->actingAs($this->admin)->from('/organisatie')->get('/organisatie/attest/voorbeeld.pdf')
            ->assertRedirect('/organisatie')
            ->assertSessionHasErrors('certificate');
    }
}
