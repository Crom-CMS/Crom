<?php

declare(strict_types=1);

namespace Crom\Forms;

use Crom\Blueprints\Field;
use Crom\Fieldtypes\Files;
use Crom\Support\Files as PathFiles;
use Crom\Support\UploadGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores uploaded form files on the assets disk under form-uploads/{form}/.
 */
final class FormUploader
{
    /**
     * @return string|list<string>|null
     */
    public function store(Form $form, Field $field, mixed $uploaded): string|array|null
    {
        $fieldtype = $field->fieldtype();
        if (! $fieldtype instanceof Files) {
            return null;
        }

        $files = array_values(array_filter(
            is_array($uploaded) ? $uploaded : [$uploaded],
            fn ($file) => $file instanceof UploadedFile && $file->isValid(),
        ));

        if ($files === []) {
            return $fieldtype->single() ? null : [];
        }

        $allowed = array_map('strtolower', (array) ($field->get('extensions') ?: config('crom.assets.allowed_extensions', [])));
        $maxKb = (int) ($field->get('max_filesize') ?: config('crom.assets.max_upload_kb', 10240));

        $disk = Storage::disk((string) config('crom.assets.disk', 'public'));
        $root = trim((string) config('crom.assets.path', 'assets'), '/');
        $handle = PathFiles::safeHandle($form->handle());
        $folder = trim($root.'/form-uploads/'.$handle, '/');
        $paths = [];

        foreach ($files as $file) {
            UploadGuard::assertAllowed($file, $allowed, $maxKb > 0 ? $maxKb : null);

            $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());
            $base = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file';
            $name = strtolower((string) Str::ulid()).'-'.$base.($extension !== '' ? '.'.$extension : '');

            if (UploadGuard::isSvg($extension, $file->getMimeType())) {
                $contents = UploadGuard::sanitizeSvg((string) file_get_contents($file->getRealPath()));
                $disk->put($folder.'/'.$name, $contents, [
                    'visibility' => 'public',
                    'ContentType' => UploadGuard::safeSvgContentType(),
                    'Content-Type' => UploadGuard::safeSvgContentType(),
                ]);
            } else {
                $disk->putFileAs($folder, $file, $name);
            }

            $paths[] = ltrim(Str::after($folder.'/'.$name, $root.'/'), '/');
        }

        return $fieldtype->single() ? ($paths[0] ?? null) : $paths;
    }
}
