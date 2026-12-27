<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreatePanelUserTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD_QUESTION = 'Wachtwoord (minimaal 12 tekens)';

    private const CONFIRM_QUESTION = 'Herhaal het wachtwoord';

    public function test_it_creates_a_user(): void
    {
        $this->artisan('panel:user', ['username' => 'admin'])
            ->expectsQuestion(self::PASSWORD_QUESTION, 'twelve-chars')
            ->expectsQuestion(self::CONFIRM_QUESTION, 'twelve-chars')
            ->assertSuccessful();

        $this->assertSame('admin', User::sole()->name);
        $this->assertNotSame('twelve-chars', User::sole()->password);
        $this->assertTrue(Auth::attempt(['username' => 'admin', 'password' => 'twelve-chars']));
    }

    #[DataProvider('refusedPasswords')]
    public function test_it_rejects_a_password(string $password, string $confirmation): void
    {
        $this->artisan('panel:user', ['username' => 'admin'])
            ->expectsQuestion(self::PASSWORD_QUESTION, $password)
            ->expectsQuestion(self::CONFIRM_QUESTION, $confirmation)
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public static function refusedPasswords(): array
    {
        return [
            'empty' => ['', ''],
            'eleven characters' => ['eleven-char', 'eleven-char'],
            'wrong confirmation' => ['twelve-chars', 'twelve-chard'],
        ];
    }

    public function test_it_does_not_overwrite_an_existing_user(): void
    {
        $user = User::factory()->create(['username' => 'admin']);

        $this->artisan('panel:user', ['username' => 'admin'])->assertFailed();

        $this->assertSame($user->password, User::sole()->password);
    }
}
