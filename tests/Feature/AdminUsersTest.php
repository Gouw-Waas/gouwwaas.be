<?php

namespace Tests\Feature;

use App\Models\AccountFunction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'Elke regel is een groepsnummer en een functiecode, bv. O3000P GRL.';

    public function test_non_admins_cannot_manage_users(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->get('/organisatie/gebruikers')->assertForbidden();
        $this->actingAs($user)->post('/organisatie/gebruikers', ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
        $this->actingAs($user)->delete("/organisatie/gebruikers/{$other->id}")->assertForbidden();

        $this->assertModelExists($other);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/organisatie/gebruikers')->assertRedirect('/login');
    }

    public function test_only_admins_see_the_organisation_link(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertDontSee('>Organisatie<', false);
        $this->actingAs(User::factory()->admin()->create())->get('/')->assertSee('>Organisatie<', false);
    }

    public function test_admin_creates_a_team_account_with_function_links(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', [
            'name' => 'Nieuwe Leiding',
            'email' => 'nieuw@example.com',
            'functions' => "O3000P GRL\nO3101D DC",
        ])->assertRedirect('/organisatie/gebruikers');

        $user = User::where('email', 'nieuw@example.com')->firstOrFail();
        $this->assertSame(User::KIND_TEAM, $user->kind);
        $this->assertFalse($user->is_admin);
        $this->assertEqualsCanonicalizing(
            ['O3000P GRL', 'O3101D DC'],
            $user->functionLinks->map(fn ($l) => "{$l->group_number} {$l->function_code}")->all(),
        );
        Notification::assertNothingSent();
    }

    public function test_function_links_are_normalised(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', [
            'name' => 'Nieuwe Leiding',
            'email' => 'nieuw@example.com',
            'functions' => "o3000p  GRL\nO3000P GRL\n\n",
        ])->assertSessionHasNoErrors();

        $links = User::where('email', 'nieuw@example.com')->firstOrFail()->functionLinks;
        $this->assertCount(1, $links);
        $this->assertSame('O3000P', $links[0]->group_number);
        $this->assertSame('GRL', $links[0]->function_code);
    }

    public function test_invalid_function_lines_are_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['O3000P', 'not a group GRL'] as $text) {
            $this->actingAs($admin)->post('/organisatie/gebruikers', [
                'name' => 'Nieuwe Leiding',
                'email' => 'nieuw@example.com',
                'functions' => $text,
            ])->assertSessionHasErrors(['functions' => self::MESSAGE]);
        }

        $this->assertDatabaseMissing('users', ['email' => 'nieuw@example.com']);
    }

    public function test_function_codes_are_capitalised_and_deduplicated_case_insensitively(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', [
            'name' => 'Nieuwe Leiding',
            'email' => 'nieuw@example.com',
            'functions' => 'O3000P grl
O3000P GRL
o3000p Grl',
        ])->assertSessionHasNoErrors();

        $links = User::where('email', 'nieuw@example.com')->firstOrFail()->functionLinks;
        $this->assertCount(1, $links);
        $this->assertSame('GRL', $links[0]->function_code);
    }

    public function test_an_overlong_function_code_is_a_validation_error(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', [
            'name' => 'Nieuwe Leiding',
            'email' => 'nieuw@example.com',
            'functions' => 'O3000P '.str_repeat('X', 101),
        ])->assertSessionHasErrors(['functions' => self::MESSAGE]);

        $this->assertDatabaseMissing('users', ['email' => 'nieuw@example.com']);
    }

    public function test_an_array_for_functions_is_a_validation_error_not_a_crash(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', [
            'name' => 'Nieuwe Leiding',
            'email' => 'nieuw@example.com',
            'functions' => ['O3000P GRL'],
        ])->assertSessionHasErrors('functions');

        $this->assertDatabaseMissing('users', ['email' => 'nieuw@example.com']);
    }

    public function test_email_must_be_unique(): void
    {
        $admin = User::factory()->admin()->create();
        $existing = User::factory()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', ['name' => 'Dubbel', 'email' => $existing->email])
            ->assertSessionHasErrors('email');
    }

    public function test_admin_can_update_a_team_account_and_replace_its_links(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $user->functionLinks()->create(['group_number' => 'O3000P', 'function_code' => 'GRL']);

        $this->actingAs($admin)->put("/organisatie/gebruikers/{$user->id}", [
            'name' => 'Andere Naam',
            'email' => $user->email,
            'functions' => 'O3101D DC',
        ])->assertRedirect('/organisatie/gebruikers');

        $this->assertSame('Andere Naam', $user->fresh()->name);
        $links = $user->functionLinks()->get();
        $this->assertCount(1, $links);
        $this->assertSame('O3101D', $links[0]->group_number);
        $this->assertSame('DC', $links[0]->function_code);
    }

    public function test_admin_can_delete_a_team_account_but_not_themselves(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)->delete("/organisatie/gebruikers/{$user->id}")->assertRedirect('/organisatie/gebruikers');
        $this->assertModelMissing($user);

        $this->actingAs($admin)->delete("/organisatie/gebruikers/{$admin->id}")->assertSessionHasErrors('user');
        $this->assertModelExists($admin);
    }

    public function test_team_admin_cannot_mark_accounts_as_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)->post('/organisatie/gebruikers', [
            'name' => 'Nieuwe Leiding', 'email' => 'nieuw@example.com', 'is_admin' => '1',
        ])->assertRedirect();
        $this->assertFalse(User::where('email', 'nieuw@example.com')->firstOrFail()->is_admin);

        $this->actingAs($admin)->put("/organisatie/gebruikers/{$user->id}", [
            'name' => $user->name, 'email' => $user->email, 'is_admin' => '1',
        ])->assertRedirect();
        $this->assertFalse($user->fresh()->is_admin);

        $this->actingAs($admin)->get("/organisatie/gebruikers/{$user->id}/edit")
            ->assertOk()->assertDontSee('name="is_admin"', false);
    }

    public function test_team_admin_cannot_change_or_delete_admin_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $targets = [User::factory()->admin()->create(), User::factory()->local()->create()];

        foreach ($targets as $target) {
            $this->actingAs($admin)->get("/organisatie/gebruikers/{$target->id}/edit")->assertForbidden();
            $this->actingAs($admin)->put("/organisatie/gebruikers/{$target->id}", [
                'name' => 'Gekaapt', 'email' => $target->email, 'functions' => 'O3000P GRL',
            ])->assertForbidden();
            $this->actingAs($admin)->delete("/organisatie/gebruikers/{$target->id}")->assertForbidden();

            $this->assertNotSame('Gekaapt', $target->fresh()->name);
            $this->assertSame(0, $target->functionLinks()->count());
        }
    }

    public function test_fallback_admin_marks_and_edits_admin_team_accounts(): void
    {
        $local = User::factory()->local()->create();
        $target = User::factory()->admin()->create();
        $target->functionLinks()->create(['group_number' => 'O3000P', 'function_code' => 'GRL']);

        $this->actingAs($local)->get("/organisatie/gebruikers/{$target->id}/edit")
            ->assertOk()->assertSee('name="is_admin"', false);

        $this->actingAs($local)->put("/organisatie/gebruikers/{$target->id}", [
            'name' => $target->name, 'email' => $target->email, 'functions' => 'O3101D DC',
        ])->assertRedirect();
        $target->refresh();
        $this->assertFalse($target->is_admin, 'an unchecked box removes the mark');
        $this->assertSame('O3101D', $target->functionLinks()->firstOrFail()->group_number);

        $this->actingAs($local)->put("/organisatie/gebruikers/{$target->id}", [
            'name' => $target->name, 'email' => $target->email, 'is_admin' => '1',
        ])->assertRedirect();
        $this->assertTrue($target->fresh()->is_admin);

        $this->actingAs($local)->delete("/organisatie/gebruikers/{$target->id}")->assertRedirect('/organisatie/gebruikers');
        $this->assertModelMissing($target);
    }

    public function test_nobody_edits_local_accounts_here(): void
    {
        $local = User::factory()->local()->create();
        $other = User::factory()->local()->create();

        $this->actingAs($local)->get("/organisatie/gebruikers/{$other->id}/edit")->assertForbidden();
        $this->actingAs($local)->put("/organisatie/gebruikers/{$other->id}", ['name' => 'X', 'email' => $other->email])->assertForbidden();
        $this->actingAs($local)->delete("/organisatie/gebruikers/{$other->id}")->assertForbidden();
        $this->assertModelExists($other);
    }

    public function test_index_lists_links_and_admin_marks_and_hides_actions_it_may_not_use(): void
    {
        $actor = User::factory()->admin()->create(['name' => 'Actor Admin']);
        $plain = User::factory()->create(['name' => 'Gewone Leiding']);
        $plain->functionLinks()->create(['group_number' => 'O3000P', 'function_code' => 'GRL']);
        $protected = User::factory()->admin()->create(['name' => 'Andere Beheerder']);
        $local = User::factory()->local()->create(['name' => 'Noodbeheerder']);

        $response = $this->actingAs($actor)->get('/organisatie/gebruikers')->assertOk();
        $response->assertSee('O3000P GRL')->assertSee('Beheerder')
            ->assertSee("/organisatie/gebruikers/{$plain->id}/edit", false)
            ->assertSee("/organisatie/gebruikers/{$plain->id}", false)
            ->assertDontSee("/organisatie/gebruikers/{$protected->id}/edit", false)
            ->assertDontSee("/organisatie/gebruikers/{$local->id}/edit", false)
            ->assertDontSee("/organisatie/gebruikers/{$actor->id}/edit", false)
            ->assertDontSee('wachtwoord-reset', false);
    }

    public function test_create_form_shows_the_function_hint(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/organisatie/gebruikers/create')
            ->assertOk()->assertSee('Eén regel per functie: groepsnummer en functiecode, bv. O3000P GRL.');
    }

    public function test_function_links_cascade_when_the_account_is_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $user->functionLinks()->create(['group_number' => 'O3000P', 'function_code' => 'GRL']);

        $this->actingAs($admin)->delete("/organisatie/gebruikers/{$user->id}");

        $this->assertSame(0, AccountFunction::count());
    }
}
