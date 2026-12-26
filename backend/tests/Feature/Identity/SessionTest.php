<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const PASSWORD = 'Correct-password-A1!';

    #[DataProvider('csrfProtectedEndpoints')]
    public function test_session_endpoints_reject_get_with_a_clear_method_error(string $endpoint): void
    {
        $this->getJson($endpoint)->assertStatus(405)
            ->assertJsonPath('code', 'METHOD_NOT_ALLOWED')
            ->assertJsonPath('message', 'Esta operación requiere el método HTTP indicado en Allow.')
            ->assertHeader('Allow', 'POST')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_login_returns_only_public_profile_and_authenticates_web_session(): void
    {
        $user = User::factory()->create(['is_superadmin' => true, 'password' => self::PASSWORD]);

        $response = $this->postJson('/login', ['email' => mb_strtoupper($user->email), 'password' => self::PASSWORD]);

        $response->assertOk()->assertExactJson(['data' => [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'is_superadmin' => true,
        ]])->assertHeader('Cache-Control', 'no-store, private');
        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson('/api/v1/user')->assertOk()->assertExactJson($response->json());
        $this->assertDatabaseCount('users', 1);
    }

    public function test_login_rotates_session_identifier_and_csrf_token(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->withSession(['_token' => 'old-csrf-token', 'guest_marker' => 'kept']);
        $oldId = $this->app['session']->getId();
        $oldToken = $this->app['session']->token();

        $this->postJson('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();

        $this->assertNotSame($oldId, $this->app['session']->getId());
        $this->assertNotSame($oldToken, $this->app['session']->token());
        $this->assertAuthenticatedAs($user, 'web');
    }

    #[DataProvider('rejectedLogins')]
    public function test_wrong_unknown_and_disabled_credentials_have_the_same_error(string $scenario): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD, 'enabled' => $scenario !== 'disabled']);
        $email = $scenario === 'unknown' ? 'unknown@example.test' : $user->email;
        $password = $scenario === 'wrong' ? 'Wrong-password-A1!' : self::PASSWORD;

        $response = $this->postJson('/login', ['email' => $email, 'password' => $password]);

        $response->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.email.0', 'Las credenciales no son válidas.');
        $this->assertGuest('web');
        $this->assertStringNotContainsString($password, $response->getContent());
        $this->assertDatabaseCount('users', 1);
    }

    public static function rejectedLogins(): array
    {
        return [['wrong'], ['unknown'], ['disabled']];
    }

    #[DataProvider('invalidLoginInputs')]
    public function test_login_validates_inputs_without_modifying_accounts(array $overrides, string $field): void
    {
        $user = User::factory()->create(['is_superadmin' => true, 'password' => self::PASSWORD]);
        $payload = array_replace(['email' => $user->email, 'password' => self::PASSWORD], $overrides);

        $this->postJson('/login', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_superadmin' => 1]);
    }

    public static function invalidLoginInputs(): array
    {
        return [
            'missing email' => [['email' => ''], 'email'],
            'invalid email' => [['email' => 'not-an-email'], 'email'],
            'missing password' => [['password' => ''], 'password'],
            'array password' => [['password' => ['bad']], 'password'],
            'privilege injection' => [['is_superadmin' => false], 'is_superadmin'],
            'unsupported remember' => [['remember' => true], 'remember'],
        ];
    }

    public function test_login_does_not_trim_the_password(): void
    {
        $password = ' Correct-password-A1! ';
        $user = User::factory()->create(['password' => $password]);

        $this->postJson('/login', ['email' => $user->email, 'password' => $password])->assertOk();

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_unverified_initial_account_can_login_without_marking_email_verified(): void
    {
        $user = User::factory()->unverified()->create(['is_superadmin' => true, 'password' => self::PASSWORD]);

        $this->postJson('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email_verified_at' => null]);
    }

    public function test_sixth_login_attempt_is_throttled(): void
    {
        $user = User::factory()->create();
        $payload = ['email' => $user->email, 'password' => 'Wrong-password-A1!'];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/login', $payload)->assertUnprocessable();
        }

        $this->postJson('/login', $payload)->assertStatus(429)->assertJsonPath('code', 'TOO_MANY_REQUESTS')->assertHeader('Retry-After');

        $this->assertGuest('web');
    }

    public function test_logout_invalidates_session_data_and_current_user_access(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->postJson('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->getJson('/api/v1/user')->assertOk();
        $this->withSession(['private_marker' => 'discard']);
        $oldId = $this->app['session']->getId();
        $oldToken = $this->app['session']->token();

        $this->postJson('/logout')->assertNoContent()->assertSessionMissing('private_marker');

        $this->assertGuest('web');
        $this->assertNotSame($oldId, $this->app['session']->getId());
        $this->assertNotSame($oldToken, $this->app['session']->token());
        $this->getJson('/api/v1/user')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_guest_cannot_logout_or_read_user_profile(): void
    {
        $this->postJson('/logout')->assertUnauthorized();
        $this->getJson('/api/v1/user')->assertUnauthorized();
    }

    public function test_disabling_an_account_blocks_an_existing_session(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->postJson('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        DB::table('users')->where('id', $user->id)->update(['enabled' => false]);

        $this->withHeaders(['Origin' => 'http://localhost:5173'])->getJson('/api/v1/user')->assertForbidden();

        $this->assertGuest('web');
    }

    public function test_session_can_use_company_endpoints_and_loses_access_after_logout(): void
    {
        $user = User::factory()->create(['is_superadmin' => true, 'password' => self::PASSWORD]);
        $this->postJson('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();

        $this->getJson('/api/v1/companies')->assertOk()->assertJsonPath('total', 0);
        $this->postJson('/logout')->assertNoContent();
        $this->getJson('/api/v1/companies')->assertUnauthorized();
    }

    #[DataProvider('csrfProtectedEndpoints')]
    public function test_session_endpoints_require_csrf_in_normal_runtime(string $endpoint): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        if ($endpoint === '/logout') {
            $this->actingAs($user, 'web');
        }
        $this->app->instance('env', 'local');

        try {
            $this->postJson($endpoint, ['email' => $user->email, 'password' => self::PASSWORD])->assertStatus(419)
                ->assertJsonPath('code', 'CSRF_MISMATCH');
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public static function csrfProtectedEndpoints(): array
    {
        return [['/login'], ['/logout']];
    }

    public function test_valid_csrf_allows_login_and_logout_in_normal_runtime(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->withSession(['_token' => 'known-csrf-token']);
        $this->app->instance('env', 'local');

        try {
            $this->postJson('/login', ['email' => $user->email, 'password' => self::PASSWORD], ['X-CSRF-TOKEN' => 'known-csrf-token'])->assertOk();
            $token = $this->app['session']->token();
            $this->postJson('/logout', [], ['X-CSRF-TOKEN' => $token])->assertNoContent();
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    #[DataProvider('csrfProtectedEndpoints')]
    public function test_frontend_origin_can_send_credentialed_session_requests(string $endpoint): void
    {
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Access-Control-Request-Method' => 'POST'])
            ->options($endpoint)->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_no_public_registration_endpoint_is_added(): void
    {
        $this->postJson('/register', ['email' => 'new@example.test', 'password' => self::PASSWORD])->assertNotFound();
        $this->postJson('/api/v1/users', ['email' => 'new@example.test', 'password' => self::PASSWORD])->assertNotFound();

        $this->assertDatabaseCount('users', 0);
    }
}
