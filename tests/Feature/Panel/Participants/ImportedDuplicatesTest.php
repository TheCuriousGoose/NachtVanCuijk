<?php

namespace Tests\Feature\Panel\Participants;

use App\Http\Controllers\Panel\System\UserController;
use App\Http\Requests\Panel\System\UserRequest;
use App\Models\Signup;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Panel\PanelTestCase;

class ImportedDuplicatesTest extends PanelTestCase
{
    private const DUPLICATE_MESSAGE = 'Dit e-mailadres is al ingeschreven voor deze editie.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->panelUser());
    }

    /** @return array<string, mixed> */
    private function form(Signup $signup, array $overrides = []): array
    {
        return array_merge([
            'first_name' => $signup->first_name,
            'last_name' => $signup->last_name,
            'student_number' => $signup->student_number,
            'email' => $signup->email,
            'visitor' => '1',
            'snack_car' => '0',
        ], $overrides);
    }

    public function test_an_unchanged_email_of_an_imported_duplicate_can_still_be_saved(): void
    {
        $edition = $this->activeEvent();
        $first = $this->signup($edition, ['email' => 'dubbel@example.test', 'first_name' => 'Oud']);
        $this->signup($edition, ['email' => 'dubbel@example.test']);

        $this->put(route('panel.signups.save', $first), $this->form($first, ['first_name' => 'Nieuw']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Nieuw', $first->fresh()->first_name);
    }

    public function test_a_case_only_change_of_the_own_email_is_not_a_duplicate(): void
    {
        $edition = $this->activeEvent();
        $signup = $this->signup($edition, ['email' => 'Eigen@example.test']);
        $this->signup($edition, ['email' => 'dubbel@example.test']);
        $this->signup($edition, ['email' => 'dubbel@example.test']);

        $this->put(route('panel.signups.save', $signup), $this->form($signup, ['email' => 'EIGEN@example.test']))
            ->assertSessionHasNoErrors();
    }

    public function test_changing_to_an_address_that_is_taken_still_fails(): void
    {
        $edition = $this->activeEvent();
        $first = $this->signup($edition, ['email' => 'dubbel@example.test']);
        $this->signup($edition, ['email' => 'dubbel@example.test']);
        $this->signup($edition, ['email' => 'bezet@example.test']);

        $this->put(route('panel.signups.save', $first), $this->form($first, ['email' => 'BEZET@example.test']))
            ->assertSessionHasErrors(['email' => self::DUPLICATE_MESSAGE]);

        $this->assertSame('dubbel@example.test', $first->fresh()->email);
    }

    public function test_store_still_refuses_an_address_that_exists_in_the_edition(): void
    {
        $edition = $this->activeEvent();
        $this->signup($edition, ['email' => 'bezet@example.test']);

        $this->post(route('panel.signups.store'), [
            'first_name' => 'Nieuw', 'last_name' => 'Persoon', 'student_number' => '1',
            'email' => 'bezet@example.test', 'visitor' => '1', 'snack_car' => '0',
        ])->assertSessionHasErrors(['email' => self::DUPLICATE_MESSAGE]);
    }

    public function test_snack_car_message_is_the_agreed_dutch_text(): void
    {
        $signup = $this->signup($this->activeEvent());

        $this->put(route('panel.signups.save', $signup), $this->form($signup, ['snack_car' => null]))
            ->assertSessionHasErrors(['snack_car' => 'Maak een keuze voor de frietkar.']);
    }

    public function test_a_username_taken_after_validation_gives_the_validation_message(): void
    {
        $admin = $this->panelUser('admin');

        // The form request validates first; another request then takes the username before the transaction.
        $request = UserRequest::create('/panel/users', 'POST', [
            'name' => 'Nieuw', 'username' => 'beheerder', 'password' => 'nieuw-wachtwoord-12',
            'password_confirmation' => 'nieuw-wachtwoord-12', 'current_password' => 'password',
        ]);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $admin);
        $request->validateResolved();

        User::factory()->create(['username' => 'beheerder']);

        try {
            app(UserController::class)->store($request);
            $this->fail('A taken username must not be saved.');
        } catch (ValidationException $exception) {
            $this->assertSame(['username' => ['Er bestaat al een gebruiker met deze gebruikersnaam.']], $exception->errors());
        }

        $this->assertSame(1, User::query()->where('username', 'beheerder')->count());
    }
}
