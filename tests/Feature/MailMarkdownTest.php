<?php

namespace Tests\Feature;

use App\Mail\RegistrationConfirmed;
use App\Models\Activity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What someone types when registering ends up in a Markdown mail sent by us: it must stay
 * text, never become a link or an image.
 */
class MailMarkdownTest extends TestCase
{
    use RefreshDatabase;

    public function test_markdown_in_a_name_or_answer_stays_text_in_the_confirmation_mail(): void
    {
        $activity = Activity::factory()->create();
        $activity->syncFields([['label' => 'Groep', 'type' => 'text', 'required' => false]]);
        $activity->load('fields');

        $this->post("/activiteiten/{$activity->slug}/inschrijven", [
            'name' => '[Betaal hier](https://evil.example/pay) ![](https://evil.example/t.png)',
            'email' => 'jan@example.com',
            'answers' => [$activity->fields[0]->id => '[Klik](https://evil.example/answer)'],
        ])->assertRedirect();

        $html = (new RegistrationConfirmed($activity->registrations()->firstOrFail()))->render();

        $this->assertStringNotContainsString('href="https://evil.example', $html);
        $this->assertStringNotContainsString('src="https://evil.example', $html);
        // Still shown, as the text it was typed as.
        $this->assertStringContainsString('[Betaal hier](https://evil.example/pay)', $html);
    }
}
