<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Passkeys are bound to the domain without "www.", so they work on gouwwaas.be and
 * www.gouwwaas.be (the site answers on both; APP_URL is the www one).
 */
class PasskeyDomainTest extends TestCase
{
    /** @return array<string, mixed> */
    private function configFor(string $appUrl): array
    {
        $previous = $_ENV['APP_URL'] ?? null;
        $_ENV['APP_URL'] = $_SERVER['APP_URL'] = $appUrl;

        try {
            return require config_path('passkeys.php');
        } finally {
            $_ENV['APP_URL'] = $_SERVER['APP_URL'] = $previous;
        }
    }

    public function test_production_works_with_and_without_www(): void
    {
        $config = $this->configFor('https://www.gouwwaas.be');

        $this->assertSame('gouwwaas.be', $config['relying_party_id']);
        $this->assertSame(['https://www.gouwwaas.be', 'https://gouwwaas.be'], $config['allowed_origins']);
    }

    public function test_an_app_url_without_www_also_allows_www(): void
    {
        $config = $this->configFor('https://gouwwaas.be');

        $this->assertSame('gouwwaas.be', $config['relying_party_id']);
        $this->assertSame(['https://gouwwaas.be', 'https://www.gouwwaas.be'], $config['allowed_origins']);
    }

    public function test_locally_it_is_localhost_with_the_port(): void
    {
        $config = $this->configFor('http://localhost:8000');

        $this->assertSame('localhost', $config['relying_party_id']);
        $this->assertContains('http://localhost:8000', $config['allowed_origins']);
    }

    public function test_the_login_options_use_the_configured_domain(): void
    {
        $this->getJson('/login/passkey/opties')->assertJsonPath('options.rpId', config('passkeys.relying_party_id'));
    }
}
