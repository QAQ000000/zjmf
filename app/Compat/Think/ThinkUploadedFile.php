<?php

namespace think;

use App\Support\UploadFilename;
use App\Support\UploadInput;
use Illuminate\Http\UploadedFile;

/**
 * ThinkPHP 5.1 Uploaded File compatibility wrapper around Laravel's UploadedFile.
 */
class ThinkUploadedFile implements UploadInput
{
    protected UploadedFile $file;
    protected array $rules = [];
    protected mixed $namingRule = null;
    protected string $error = '';
    protected string $saveName = '';
    protected string $filename = '';

    public function __construct(UploadedFile $file)
    {
        $this->file = $file;
    }

    public function getUploadedFile(): UploadedFile
    {
        return $this->file;
    }

    public function validate(array $rules = []): static
    {
        $this->rules = $rules;
        return $this;
    }

    public function rule(string|callable $rule): static
    {
        $this->namingRule = $rule;
        return $this;
    }

    public function move(string $path, string|bool $savename = true, bool $replace = true): static|false
    {
        $this->error = '';
        if (!$this->file->isValid()) {
            $this->error = $this->file->getErrorMessage();
            return false;
        }

        $originalName = $this->file->getClientOriginalName();
        if (self::hasDangerousFilename($originalName)) {
            $this->error = '上传文件后缀不允许';
            return false;
        }

        $clientExtension = strtolower($this->file->getClientOriginalExtension());
        $extension = $clientExtension ?: ($this->file->guessExtension() ?? '');
        if ($this->getUploadValidationError($clientExtension, $extension) !== null) {
            return false;
        }

        $subDirectory = '';
        // TP5 only applies the naming rule when no explicit save name is supplied.
        if ($savename === false || $savename === '') {
            $targetName = $originalName;
        } elseif (is_string($savename)) {
            $targetName = $savename;
        } elseif (is_callable($this->namingRule)) {
            $targetName = is_string($this->namingRule)
                ? (string) ($this->namingRule)()
                : (string) ($this->namingRule)($this->file);
        } else {
            $subDirectory = date('Ymd') . '/';
            $targetName = md5(uniqid('', true));
        }

        if ($extension !== '' && !str_contains($targetName, '.')) {
            $targetName .= '.' . $extension;
        }
        if (self::hasDangerousFilename($targetName)) {
            $this->error = '上传文件后缀不允许';
            return false;
        }
        $directory = $subDirectory !== '' ? rtrim($path, '/\\') . DIRECTORY_SEPARATOR . $subDirectory : $path;
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $this->file->move($directory, $targetName);
        $this->saveName = $subDirectory . $targetName;
        $this->filename = basename($targetName);
        return $this;
    }

    public static function hasDangerousFilename(string $filename): bool
    {
        return UploadFilename::isDangerous($filename);
    }

    public function getUploadValidationError(string $clientExtension, string $extension): ?string
    {
        $this->error = '';
        return $this->passesRules($clientExtension, $extension) ? null : $this->error;
    }

    private function passesRules(string $clientExtension, string $extension): bool
    {
        $fileType = [];
        if (array_key_exists('file_types', $this->rules)) {
            $fileType = $this->matchFileType($clientExtension);
            if ($fileType === null) {
                $this->error = '上传文件后缀不允许';
                return false;
            }
        }

        $allowedExtensions = $this->rules['ext'] ?? $this->rules['fileExt'] ?? [];
        if ($allowedExtensions && !in_array($extension, self::ruleValues($allowedExtensions), true)) {
            $this->error = '上传文件后缀不允许';
            return false;
        }

        $maxBytes = (int) ($this->rules['size'] ?? $this->rules['fileSize'] ?? 0);
        $fileTypeMaxBytes = (int) ($fileType['upload_max_filesize'] ?? 0) * 1024;
        $size = $this->file->getSize();
        if (($maxBytes > 0 && $size > $maxBytes) || ($fileTypeMaxBytes > 0 && $size > $fileTypeMaxBytes)) {
            $this->error = '上传文件大小不符';
            return false;
        }

        $mimeTypes = $this->rules['type'] ?? $this->rules['mime'] ?? $this->rules['fileMime'] ?? [];
        if ($mimeTypes && !in_array((string) $this->file->getMimeType(), self::ruleValues($mimeTypes), true)) {
            $this->error = '上传文件类型不允许';
            return false;
        }

        return true;
    }

    private function matchFileType(string $extension): ?array
    {
        foreach ((array) $this->rules['file_types'] as $rules) {
            if (is_array($rules) && in_array($extension, self::ruleValues($rules['extensions'] ?? []), true)) {
                return $rules;
            }
        }

        return null;
    }

    private static function ruleValues($values): array
    {
        $values = is_array($values) ? $values : explode(',', (string) $values);

        return array_map(static fn (string $value) => strtolower(trim($value)), array_filter($values, 'is_string'));
    }

    public function getSaveName(): string
    {
        return $this->saveName;
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function getError(): string
    {
        return $this->error;
    }

    public function getInfo(?string $name = null): mixed
    {
        $info = [
            'name' => $this->file->getClientOriginalName(),
            'type' => $this->file->getClientMimeType(),
            'size' => $this->file->isValid() ? $this->file->getSize() : 0,
        ];
        return $name !== null && $name !== '' ? ($info[$name] ?? null) : $info;
    }
}
