<?php

namespace Tests\Feature\Identity;

use App\Actions\Identity\BootstrapSuperuser;
use App\Exceptions\InitialSuperuserException;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BootstrapSuperuserTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const PASSWORD = 'Initial-superuser-A1!';

    public function test_bootstrap_creates_only_one_enabled_superuser_with_hashed_password(): void
    {
        $user = app(BootstrapSuperuser::class)->execute('Initial admin', 'ADMIN@example.test', self::PASSWORD);

        $this->assertTrue(Str::isUuid($user->id));
        $this->assertSame('admin@example.test', $user->email);
        $this->assertTrue($user->enabled);
        $this->assertTrue($user->is_superadmin);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertNotSame(self::PASSWORD, $user->password);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email_verified_at' => null]);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('company_users', 0);
        $this->assertDatabaseCount('companies', 0);
    }

    public function test_repeating_bootstrap_does_not_create_or_modify_an_account(): void
    {
        $original = app(BootstrapSuperuser::class)->execute('Initial admin', 'admin@example.test', self::PASSWORD);
        $passwordHash = $original->password;

        try {
            app(BootstrapSuperuser::class)->execute('Another admin', 'another@example.test', self::PASSWORD);
            $this->fail('No se deberia crear otro superusuario.');
        } catch (InitialSuperuserException $exception) {
            $this->assertStringContainsString('Ya existe un superusuario', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertSame('admin@example.test', $original->fresh()->email);
        $this->assertSame($passwordHash, $original->fresh()->password);
    }

    public function test_existing_nonprivileged_account_is_not_promoted_or_overwritten(): void
    {
        $existing = User::factory()->create(['email' => 'ordinary@example.test', 'is_superadmin' => false]);
        $passwordHash = $existing->password;

        try {
            app(BootstrapSuperuser::class)->execute('New name', $existing->email, self::PASSWORD);
            $this->fail('No se deberia promover una cuenta existente.');
        } catch (InitialSuperuserException $exception) {
            $this->assertStringContainsString('No se modificó ni promovió', $exception->getMessage());
        }

        $this->assertFalse($existing->fresh()->is_superadmin);
        $this->assertSame($passwordHash, $existing->fresh()->password);
        $this->assertDatabaseCount('users', 1);
    }

    #[DataProvider('invalidBootstrapInputs')]
    public function test_initial_credentials_are_validated_before_creation(array $overrides, string $field): void
    {
        $data = array_replace(['name' => 'Initial admin', 'email' => 'admin@example.test', 'password' => self::PASSWORD], $overrides);

        try {
            app(BootstrapSuperuser::class)->execute($data['name'], $data['email'], $data['password']);
            $this->fail('Los datos invalidos no deben crear una cuenta.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }

        $this->assertDatabaseCount('users', 0);
    }

    public static function invalidBootstrapInputs(): array
    {
        return [
            'empty name' => [['name' => ' '], 'name'],
            'invalid email' => [['email' => 'invalid-email'], 'email'],
            'weak password' => [['password' => 'weak'], 'password'],
            'overlong password' => [['password' => str_repeat('a', 72).'A1!'], 'password'],
        ];
    }

    public function test_bootstrap_is_rejected_outside_local_or_testing_environment(): void
    {
        $this->app->instance('env', 'production');

        try {
            app(BootstrapSuperuser::class)->execute('Initial admin', 'admin@example.test', self::PASSWORD);
            $this->fail('El bootstrap local no debe ejecutarse en produccion.');
        } catch (InitialSuperuserException $exception) {
            $this->assertStringContainsString('entorno local autorizado', $exception->getMessage());
        } finally {
            $this->app->instance('env', 'testing');
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_command_reads_private_file_and_never_prints_password(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'ga-bootstrap-');
        file_put_contents($path, json_encode([
            'name' => 'Initial admin', 'email' => 'admin@example.test', 'password' => self::PASSWORD,
        ], JSON_THROW_ON_ERROR));

        try {
            $exitCode = Artisan::call('identity:bootstrap-superuser', ['--credentials-file' => $path, '--no-interaction' => true]);

            $this->assertSame(0, $exitCode);
            $this->assertStringContainsString('admin@example.test', Artisan::output());
            $this->assertStringNotContainsString(self::PASSWORD, Artisan::output());
            $this->assertDatabaseCount('users', 1);
        } finally {
            unlink($path);
        }
    }

    public function test_command_rejects_invalid_json_without_printing_file_contents(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'ga-bootstrap-');
        file_put_contents($path, '{"password":"'.self::PASSWORD.'"');

        try {
            $exitCode = Artisan::call('identity:bootstrap-superuser', ['--credentials-file' => $path, '--no-interaction' => true]);

            $this->assertSame(1, $exitCode);
            $this->assertStringNotContainsString(self::PASSWORD, Artisan::output());
            $this->assertDatabaseCount('users', 0);
        } finally {
            unlink($path);
        }
    }

    public function test_command_without_interaction_or_private_file_does_not_create_account(): void
    {
        $exitCode = Artisan::call('identity:bootstrap-superuser', ['--no-interaction' => true]);

        $this->assertSame(1, $exitCode);
        $this->assertDatabaseCount('users', 0);
    }
}
