<?php

namespace Tests\Feature\Panel\Participants;

use App\Models\Signup;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Panel\PanelTestCase;

class SignupUpdateTest extends PanelTestCase
{
    private Signup $signup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->signup = $this->signup($this->activeEvent());
        $this->actingAs($this->panelUser());
    }

    private function sendPatch(array $data)
    {
        return $this->patchJson(route('panel.signups.update', $this->signup), $data);
    }

    public function test_is_present_is_saved_and_returned_as_json(): void
    {
        $this->sendPatch(['is_present' => true])
            ->assertOk()
            ->assertExactJson([
                'id' => $this->signup->id,
                'is_present' => true,
                'has_paid_snack_car' => false,
            ]);

        $this->assertTrue($this->signup->fresh()->is_present);
    }

    public function test_is_present_can_be_unset(): void
    {
        $this->signup->update(['is_present' => true]);

        $this->sendPatch(['is_present' => false])->assertOk();

        $this->assertFalse($this->signup->fresh()->is_present);
    }

    public function test_has_paid_snack_car_is_saved(): void
    {
        $this->sendPatch(['has_paid_snack_car' => true])->assertOk();

        $this->assertTrue($this->signup->fresh()->has_paid_snack_car);
        $this->assertFalse($this->signup->fresh()->is_present);
    }

    public function test_both_fields_can_be_sent_together(): void
    {
        $this->sendPatch(['is_present' => true, 'has_paid_snack_car' => true])->assertOk();

        $this->assertTrue($this->signup->fresh()->is_present);
        $this->assertTrue($this->signup->fresh()->has_paid_snack_car);
    }

    public function test_other_fields_are_rejected_and_nothing_changes(): void
    {
        $this->sendPatch(['first_name' => 'Hack'])->assertUnprocessable()->assertJsonValidationErrors(['first_name']);
        $this->sendPatch(['email' => 'x@example.test'])->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $this->sendPatch(['classroom_id' => null])->assertUnprocessable()->assertJsonValidationErrors(['classroom_id']);
        $this->sendPatch(['is_present' => true, 'wants_snack_car' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['wants_snack_car']);

        $this->assertFalse($this->signup->fresh()->is_present);
        $this->assertNotSame('Hack', $this->signup->fresh()->first_name);
    }

    /** @return array<string, array{0: mixed}> */
    public static function nonBooleans(): array
    {
        return [
            'string true' => ['true'],
            'string one' => ['1'],
            'integer one' => [1],
            'integer zero' => [0],
            'yes' => ['yes'],
            'null' => [null],
            'array' => [[true]],
        ];
    }

    #[DataProvider('nonBooleans')]
    public function test_non_boolean_values_are_rejected(mixed $value): void
    {
        $this->sendPatch(['is_present' => $value])->assertUnprocessable()->assertJsonValidationErrors(['is_present']);

        $this->assertFalse($this->signup->fresh()->is_present);
    }

    public function test_at_least_one_field_is_required(): void
    {
        $this->sendPatch([])->assertUnprocessable()->assertJsonValidationErrors(['is_present', 'has_paid_snack_car']);
    }

    public function test_unknown_signup_gives_404(): void
    {
        $this->patchJson(route('panel.signups.update', 999999), ['is_present' => true])->assertNotFound();
    }

    public function test_guest_gets_401(): void
    {
        auth()->logout();

        $this->patchJson(route('panel.signups.update', $this->signup), ['is_present' => true])
            ->assertUnauthorized();
    }
}
