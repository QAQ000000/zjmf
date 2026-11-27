<?php

namespace think;

use Illuminate\Http\UploadedFile;

/**
 * ThinkPHP 5.1 Uploaded File compatibility wrapper around Laravel's UploadedFile.
 */
class ThinkUploadedFile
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
        if (!$this->file->isValid()) {
            $this->error = $this->file->getErrorMessage();
            return false;
        }

        if (!empty($this->rules['size']) && $this->file->getSize() > (int) $this->rules['size']) {
            $this->error = '上传文件大小不符';
            return false;
        }

        $ext = strtolower($this->file->getClientOriginalExtension() ?: $this->file->guessExtension() ?: '');
        if (!empty($this->rules['ext'])) {
            $allowed = is_array($this->rules['ext'])
                ? array_map('strtolower', $this->rules['ext'])
                : array_map('trim', explode(',', strtolower((string) $this->rules['ext'])));
            if (!in_array($ext, $allowed, true)) {
                $this->error = '上传文件后缀不允许';
                return false;
            }
        }

        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }

        // TP5 only applies the naming rule when no explicit save name is supplied.
        if ($savename === false || $savename === '') {
            $targetName = $this->file->getClientOriginalName();
        } elseif (is_string($savename)) {
            $targetName = $savename;
        } elseif (is_callable($this->namingRule)) {
            $targetName = is_string($this->namingRule)
                ? (string) ($this->namingRule)()
                : (string) ($this->namingRule)($this->file);
        } else {
            $dateDir = date('Ymd');
            $subDir = rtrim($path, '/\\') . DIRECTORY_SEPARATOR . $dateDir;
            if (!is_dir($subDir)) {
                mkdir($subDir, 0755, true);
            }
            $fileName = md5(uniqid('', true)) . ($ext !== '' ? '.' . $ext : '');
            $this->file->move($subDir, $fileName);
            $this->saveName = $dateDir . '/' . $fileName;
            $this->filename = $fileName;
            return $this;
        }

        if ($ext !== '' && !str_contains($targetName, '.')) {
            $targetName .= '.' . $ext;
        }
        $this->file->move($path, $targetName);
        $this->saveName = $targetName;
        $this->filename = basename($targetName);
        return $this;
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
