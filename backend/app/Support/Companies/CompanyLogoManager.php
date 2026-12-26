<?php

namespace App\Support\Companies;

use App\Exceptions\CompanyOperationException;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CompanyLogoManager
{
    public function inspect(\SplFileInfo $file): array
    {
        $size = $file->getSize();
        if ($size > 5242880) {
            throw new CompanyOperationException('LOGO_TOO_LARGE', 'El logotipo supera los 5 MiB.', 413);
        }

        $path = $file->getPathname();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
        $info = @getimagesize($path);
        if (! $ext || ! $info || $info['mime'] !== $mime) {
            throw new CompanyOperationException('INVALID_LOGO_TYPE', 'Selecciona una imagen PNG, JPEG o WebP.', 415);
        }
        if ($info[0] * $info[1] > 16000000) {
            throw ValidationException::withMessages(['file' => 'La imagen supera los 16 megapíxeles.']);
        }
        $bytes = file_get_contents($path);
        if (! @imagecreatefromstring($bytes)) {
            throw new CompanyOperationException('INVALID_LOGO_TYPE', 'La imagen está dañada.', 415);
        }

        return ['bytes' => $bytes, 'mime' => $mime, 'ext' => $ext];
    }

    public function attach(Company $company, User $actor, string $id, string $path, array $image): void
    {
        if (! Storage::disk('local')->put($path, $image['bytes'], 'private')) {
            throw new CompanyOperationException('LOGO_STORAGE_FAILED', 'No se pudo guardar el logotipo.', 503);
        }

        // La referencia temporal queda consumida desde la creación.
        $now = now()->format('Y-m-d H:i:s.u');
        DB::table('logo_uploads')->insert([
            'id' => $id, 'owner_id' => $actor->id, 'object_key' => $path,
            'media_type' => $image['mime'], 'size_bytes' => strlen($image['bytes']),
            'expires_at' => $now, 'claimed_at' => $now,
        ]);
        $company->logo_id = $id;
        $company->updated_by = $actor->id;
        $company->version++;
        $company->saveOrFail();
    }

    /** @return array{bytes: string, mime: string} */
    public function read(Company $company): array
    {
        $logo = $company->logo_id === null ? null : DB::table('logo_uploads')
            ->where('id', $company->logo_id)->whereNotNull('claimed_at')->first();
        if (! $logo || ! preg_match('~\Acompany-logos/[A-Za-z0-9/_-]+\.(png|jpe?g|webp)\z~iD', $logo->object_key)) {
            throw new ModelNotFoundException;
        }

        $bytes = Storage::disk('local')->get($logo->object_key);
        if (! is_string($bytes) || strlen($bytes) !== (int) $logo->size_bytes
            || ! in_array($logo->media_type, ['image/png', 'image/jpeg', 'image/webp'], true)
            || (@getimagesizefromstring($bytes)['mime'] ?? null) !== $logo->media_type) {
            throw new ModelNotFoundException;
        }

        return ['mime' => $logo->media_type, 'bytes' => $bytes];
    }

    public function discard(string $path): void
    {
        if (! Storage::disk('local')->delete($path)) {
            report(new \RuntimeException('No se pudo retirar el logotipo tras revertir la carga.'));
        }
    }

    public function lockLogo(?string $id, User $actor): ?object
    {
        if ($id === null) {
            return null;
        }

        $logo = DB::table('logo_uploads')->where('id', $id)->where('owner_id', $actor->id)
            ->whereNull('claimed_at')->where('expires_at', '>', now()->format('Y-m-d H:i:s.u'))->lockForUpdate()->first();
        if ($logo === null || preg_match('~\Acompany-logos/[A-Za-z0-9/_-]+\.(png|jpe?g|webp)\z~iD', $logo->object_key) !== 1
            || ! Storage::disk('local')->exists($logo->object_key)) {
            throw ValidationException::withMessages(['logo_id' => 'El logotipo no está disponible para esta cuenta.']);
        }

        $path = Storage::disk('local')->path($logo->object_key);
        $image = @getimagesize($path);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $expectedMime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'][$extension];
        if ($image === false || ($image['mime'] ?? null) !== $expectedMime || $logo->media_type !== $expectedMime
            || filesize($path) !== (int) $logo->size_bytes || $logo->size_bytes < 1 || $logo->size_bytes > 5242880) {
            throw ValidationException::withMessages(['logo_id' => 'El contenido del logotipo no es válido.']);
        }

        return $logo;
    }

    public function claim(string $id): void
    {
        DB::table('logo_uploads')->where('id', $id)->update(['claimed_at' => now()->format('Y-m-d H:i:s.u')]);
    }
}
