<?php

namespace App\Actions\Identity;

use App\Exceptions\InitialSuperuserException;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use SensitiveParameter;

class BootstrapSuperuser
{
    public function execute(string $name, string $email, #[SensitiveParameter] string $password): User
    {
        $this->ensureLocalTarget();
        $data = ['name' => trim($name), 'email' => mb_strtolower(trim($email)), 'password' => $password];
        Validator::make($data, [
            'name' => ['required', 'string', 'max:200'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'min:12', 'max:72',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^a-zA-Z0-9]).+$/sD',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('La contraseña no puede superar 72 bytes.');
                    }
                },
            ],
        ], [
            'required' => 'El campo :attribute es obligatorio.',
            'name.max' => 'El nombre no puede superar 200 caracteres.',
            'email.email' => 'El correo electrónico no es válido.',
            'email.max' => 'El correo electrónico es demasiado largo.',
            'password.min' => 'La contraseña debe tener al menos 12 caracteres.',
            'password.max' => 'La contraseña no puede superar 72 caracteres.',
            'password.regex' => 'La contraseña debe incluir mayúsculas, minúsculas, números y símbolos.',
        ])->validate();

        $connection = config('database.connections.'.config('database.default'));
        $lockKey = 'identity:bootstrap:'.hash('sha256', $connection['host'].'|'.$connection['port'].'|'.$connection['database']);

        try {
            return Cache::lock($lockKey, 30)->block(5, function () use ($data): User {
                return DB::transaction(function () use ($data): User {
                    if (User::query()->where('is_superadmin', true)->exists()) {
                        throw new InitialSuperuserException('Ya existe un superusuario. No se creó ni modificó ninguna cuenta.');
                    }
                    if (User::query()->where('email', $data['email'])->exists()) {
                        throw new InitialSuperuserException('Ese correo ya pertenece a una cuenta. No se modificó ni promovió.');
                    }
                    $user = User::forceCreate([
                        'name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'],
                        'enabled' => true, 'is_superadmin' => true, 'email_verified_at' => null,
                    ]);
                    Log::info('identity_initial_superuser_created', ['user_id' => $user->id]);

                    return $user;
                });
            });
        } catch (LockTimeoutException $exception) {
            throw new InitialSuperuserException('Hay otra inicialización en curso. Espere antes de volver a intentarlo.');
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new InitialSuperuserException('La cuenta ya existe. No se modificó ni promovió.');
            }

            throw $exception;
        }
    }

    private function ensureLocalTarget(): void
    {
        $connection = config('database.connections.'.config('database.default'));
        $expected = app()->environment('local') ? ['ga_local', 'ga_dev'] : (app()->environment('testing') ? ['ga_pruebas', 'ga_test'] : null);

        if ($expected === null || config('database.default') !== 'mariadb'
            || $connection['database'] !== $expected[0] || $connection['username'] !== $expected[1]
            || $connection['host'] !== '127.0.0.1' || (int) $connection['port'] !== 3307) {
            throw new InitialSuperuserException('La creación inicial solo está habilitada en el entorno local autorizado.');
        }
    }
}
