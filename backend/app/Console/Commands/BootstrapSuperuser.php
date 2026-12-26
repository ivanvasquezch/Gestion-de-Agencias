<?php

namespace App\Console\Commands;

use App\Actions\Identity\BootstrapSuperuser as CreateInitialSuperuser;
use App\Exceptions\InitialSuperuserException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

class BootstrapSuperuser extends Command
{
    protected $signature = 'identity:bootstrap-superuser {--credentials-file= : Archivo JSON privado con name, email y password}';

    protected $description = 'Crea una sola cuenta de superusuario inicial en el entorno local; no administra usuarios existentes.';

    public function handle(CreateInitialSuperuser $create): int
    {
        try {
            $file = $this->option('credentials-file');
            if (is_string($file) && $file !== '') {
                if (! is_file($file) || ! is_readable($file)) {
                    $this->error('No se puede leer el archivo privado de credenciales.');

                    return self::FAILURE;
                }
                $credentials = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($credentials)) {
                    $this->error('El archivo de credenciales no tiene un formato válido.');

                    return self::FAILURE;
                }
            } else {
                if (! $this->input->isInteractive()) {
                    $this->error('Use el modo interactivo o un archivo privado de credenciales.');

                    return self::FAILURE;
                }
                $credentials = [
                    'name' => $this->ask('Nombre del superusuario'),
                    'email' => $this->ask('Correo del superusuario'),
                    'password' => $this->secret('Contraseña (12 caracteres, mayúsculas, minúsculas, números y símbolos)'),
                ];
                if ($credentials['password'] !== $this->secret('Confirme la contraseña')) {
                    $this->error('Las contraseñas no coinciden.');

                    return self::FAILURE;
                }
            }
            foreach (['name', 'email', 'password'] as $field) {
                if (! isset($credentials[$field]) || ! is_string($credentials[$field])) {
                    $this->error('El archivo o los datos deben incluir nombre, correo y contraseña válidos.');

                    return self::FAILURE;
                }
            }
            $user = $create->execute($credentials['name'], $credentials['email'], $credentials['password']);
            $this->info('Superusuario inicial creado: '.$user->email);

            return self::SUCCESS;
        } catch (InitialSuperuserException $exception) {
            $this->error($exception->getMessage());
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }
        } catch (JsonException $exception) {
            $this->error('El archivo privado no contiene JSON válido.');
        } catch (Throwable $exception) {
            Log::error('identity_bootstrap_failed', ['exception_type' => get_class($exception)]);
            $this->error('No se pudo completar la inicialización. No se mostrarán detalles sensibles.');
        }

        return self::FAILURE;
    }
}
