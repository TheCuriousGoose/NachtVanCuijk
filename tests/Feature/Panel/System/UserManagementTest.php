<?php

namespace Tests\Feature\Panel\System;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Panel\PanelTestCase;

class UserManagementTest extends PanelTestCase
{
    private const PASSWORD = 'wachtwoord-van-12-tekens';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->panelUser('admin');
        $this->actingAs($this->admin);
    }

    /** @return array<string, string> */
    private function newUser(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Nieuwe beheerder',
            'username' => 'beheerder',
            'password' => 'nieuw-wachtwoord-12',
            'password_confirmation' => 'nieuw-wachtwoord-12',
            'current_password' => 'password',
        ], $overrides);
    }

    public function test_settings_lists_the_users_and_escapes_names(): void
    {
        User::factory()->create(['username' => '<script>alert(1)</script>']);

        $response = $this->get(route('panel.settings.index'))->assertOk();

        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_user_can_be_added_with_the_current_password(): void
    {
        $this->post(route('panel.users.store'), $this->newUser())
            ->assertRedirect(route('panel.settings.index'))
            ->assertSessionHas('success');

        $user = User::query()->where('username', 'beheerder')->firstOrFail();
        $this->assertTrue(Hash::check('nieuw-wachtwoord-12', $user->password));
    }

    public function test_adding_needs_the_own_current_password(): void
    {
        $this->post(route('panel.users.store'), $this->newUser(['current_password' => 'fout']))
            ->assertSessionHasErrors('current_password');

        $this->assertFalse(User::query()->where('username', 'beheerder')->exists());
    }

    public function test_password_rules_for_adding(): void
    {
        $this->post(route('panel.users.store'), $this->newUser(['password' => 'te-kort', 'password_confirmation' => 'te-kort']))
            ->assertSessionHasErrors(['password' => 'Het wachtwoord moet minimaal 12 tekens lang zijn.']);

        $this->post(route('panel.users.store'), $this->newUser(['password_confirmation' => 'anders-dan-hier-12']))
            ->assertSessionHasErrors(['password' => 'De wachtwoorden komen niet overeen.']);
    }

    public function test_username_is_unique(): void
    {
        $this->post(route('panel.users.store'), $this->newUser(['username' => $this->admin->username]))
            ->assertSessionHasErrors('username');
    }

    public function test_passwords_are_never_flashed_back(): void
    {
        $this->post(route('panel.users.store'), $this->newUser(['password' => 'kort', 'password_confirmation' => 'kort', 'current_password' => 'fout']));

        $old = session('_old_input', []);
        $this->assertArrayNotHasKey('password', $old);
        $this->assertArrayNotHasKey('password_confirmation', $old);
        $this->assertArrayNotHasKey('current_password', $old);
    }

    public function test_password_can_be_changed_with_the_own_current_password(): void
    {
        $other = User::factory()->create(['username' => 'ander']);

        $this->put(route('panel.users.password', $other), [
            'current_password' => 'password',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertRedirect(route('panel.settings.index'))->assertSessionHas('success');

        $this->assertTrue(Hash::check(self::PASSWORD, $other->fresh()->password));
    }

    public function test_password_change_needs_the_current_password_and_a_long_enough_new_one(): void
    {
        $other = User::factory()->create(['username' => 'ander']);
        $before = $other->fresh()->password;

        $this->put(route('panel.users.password', $other), [
            'current_password' => 'fout',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertSessionHasErrors('current_password');

        $this->put(route('panel.users.password', $other), [
            'current_password' => 'password',
            'password' => 'te-kort',
            'password_confirmation' => 'te-kort',
        ])->assertSessionHasErrors('password');

        $this->assertSame($before, $other->fresh()->password);
    }

    public function test_changed_password_is_not_flashed_and_not_logged(): void
    {
        $other = User::factory()->create(['username' => 'ander']);

        $this->put(route('panel.users.password', $other), [
            'current_password' => 'password',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ]);

        foreach (session()->all() as $value) {
            $this->assertNotContains(self::PASSWORD, is_array($value) ? $value : [$value]);
        }
    }

    public function test_changing_a_password_ends_the_other_sessions_of_that_user(): void
    {
        $other = User::factory()->create(['username' => 'ander', 'password' => 'oud-wachtwoord-12']);
        // Another device still holds a session with the old password hash.
        $this->actingAs($this->admin)->put(route('panel.users.password', $other), [
            'current_password' => 'password',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ]);

        $this->actingAs($other)->withSession(['password_hash_web' => 'hash-van-oud-wachtwoord'])
            ->get(route('panel.home'))
            ->assertRedirect(route('panel.login'));
        $this->assertGuest();
    }

    public function test_a_session_with_the_current_hash_stays_logged_in(): void
    {
        $this->get(route('panel.home'))->assertOk();
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_you_cannot_delete_yourself(): void
    {
        $this->delete(route('panel.users.destroy', $this->admin), ['current_password' => 'password'])
            ->assertRedirect(route('panel.settings.index'))
            ->assertSessionHas('error', 'Je kunt je eigen account niet verwijderen.');

        $this->assertNotNull(User::query()->find($this->admin->getKey()));
    }

    public function test_another_user_is_deleted_with_the_current_password(): void
    {
        $other = User::factory()->create(['username' => 'ander']);

        $this->delete(route('panel.users.destroy', $other), ['current_password' => 'password'])
            ->assertRedirect(route('panel.settings.index'))
            ->assertSessionHas('success');

        $this->assertNull(User::query()->find($other->getKey()));
    }

    public function test_deleting_needs_the_current_password(): void
    {
        $other = User::factory()->create(['username' => 'ander']);

        $this->delete(route('panel.users.destroy', $other), ['current_password' => 'fout'])
            ->assertSessionHasErrors('current_password');

        $this->assertNotNull(User::query()->find($other->getKey()));
    }

    public function test_the_last_user_is_never_deleted(): void
    {
        $other = User::factory()->create(['username' => 'ander']);

        // The admin row disappears (as if another request removed it): the other user is then the last one.
        DB::table('users')->where('id', $this->admin->getKey())->delete();

        $this->delete(route('panel.users.destroy', $other), ['current_password' => 'password'])
            ->assertSessionHas('error', 'De laatste gebruiker kan niet worden verwijderd.');

        $this->assertNotNull(User::query()->find($other->getKey()));
    }

    public function test_adding_password_change_and_deleting_are_throttled(): void
    {
        $other = User::factory()->create(['username' => 'ander']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->put(route('panel.users.password', $other), ['current_password' => 'fout']);
        }

        $this->put(route('panel.users.password', $other), ['current_password' => 'fout'])->assertStatus(429);
        $this->delete(route('panel.users.destroy', $other), ['current_password' => 'fout'])->assertStatus(429);
    }

    public function test_guests_are_sent_to_login(): void
    {
        auth()->logout();
        $other = User::factory()->create(['username' => 'ander']);

        $this->get(route('panel.settings.index'))->assertRedirect(route('panel.login'));
        $this->get(route('panel.users.edit', $other))->assertRedirect(route('panel.login'));
        $this->post(route('panel.users.store'), [])->assertRedirect(route('panel.login'));
        $this->put(route('panel.users.password', $other), [])->assertRedirect(route('panel.login'));
        $this->delete(route('panel.users.destroy', $other), [])->assertRedirect(route('panel.login'));
        $this->assertNotNull(User::query()->find($other->getKey()));
    }
}
