<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Only the host of APP_URL is answered: links in mails are built from the request's host,
 * so a forged Host header must never get as far as a password reset.
 */
class TrustedHostsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://www.gouwwaas.be']);

        // Laravel leaves trusted hosts off in tests; switch them on as on the server.
        $this->app->bind(TrustHosts::class, fn ($app) => new class($app) extends TrustHosts
        {
            protected function shouldSpecifyTrustedHosts()
            {
                return true;
            }
        });
    }

    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);

        parent::tearDown();
    }

    public function test_the_site_answers_on_its_own_host(): void
    {
        $this->get('https://www.gouwwaas.be/privacy')->assertOk();
    }

    public function test_another_host_is_refused(): void
    {
        $this->get('https://evil.example/privacy')->assertStatus(400);
    }

    public function test_a_password_reset_with_a_forged_host_is_refused(): void
    {
        $this->post('https://evil.example/wachtwoord-vergeten', ['email' => 'admin@gouwwaas.be'])
            ->assertStatus(400);
    }
}
