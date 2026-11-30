<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

interface UploadInput
{
    public function getUploadedFile(): UploadedFile;

    public function getUploadValidationError(string $clientExtension, string $extension): ?string;
}
