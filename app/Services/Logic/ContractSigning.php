<?php

namespace App\Services\Logic;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use stdClass;

class ContractSigning
{
    private const STATUS_CHANGED = '合同状态已变更，请刷新后重试';
    private const NOT_PENDING = '合同不存在或非待签订状态';

    public function upload(int $id, int $uid, string $source): array
    {
        $query = $this->contract($id, $uid)->where('status', 2);
        $contract = (clone $query)->first(['sign_addr']);
        if (!$contract) {
            return ['status' => 400, 'msg' => self::NOT_PENDING];
        }

        $directory = config('contract_sign');
        $signature = $this->writeSignature($source, $directory);
        if (!$signature) {
            return ['status' => 400, 'msg' => '签名失败'];
        }

        $updated = 0;
        try {
            $updated = $query->where('sign_addr', $contract->sign_addr)->update(['sign_addr' => $signature]);
        } finally {
            if (!$updated) {
                $this->removeFile($directory, $signature);
            }
        }
        if (!$updated) {
            return ['status' => 400, 'msg' => self::STATUS_CHANGED];
        }

        $this->removeFile($directory, $contract->sign_addr ?? '', $signature);
        return ['status' => 200, 'msg' => '签名成功', 'data' => ['addr' => config('contract_sign_get').$signature]];
    }

    /**
     * Render using the locked row's signature. The renderer returns an error
     * message on validation failure, or null after writing the PDF.
     */
    public function generate(
        int $id,
        ?int $uid,
        bool $preview,
        string $source,
        Closure $render,
        bool $requireSignature = true,
    ): ?string {
        $signDirectory = config('contract_sign');
        $pdfDirectory = config('contract');
        $newSignature = '';
        $newPdf = '';
        $published = false;

        try {
            $result = DB::transaction(function () use (
                $id, $uid, $preview, $source, $render, $requireSignature, $signDirectory, $pdfDirectory,
                &$newSignature, &$newPdf,
            ): stdClass|string {
                $query = $this->contract($id, $uid);
                $contract = (clone $query)->lockForUpdate()->first();
                if (!$contract) {
                    return $uid === null ? '合同不存在' : self::NOT_PENDING;
                }
                if ((int) $contract->status !== 2) {
                    return $uid === null ? '合同非待签订状态' : self::NOT_PENDING;
                }

                if ($source !== '') {
                    $newSignature = $this->writeSignature($source, $signDirectory);
                    if ($newSignature === '') {
                        return '签名失败';
                    }
                }
                $signature = $newSignature !== '' ? $newSignature : ($contract->sign_addr ?? '');
                $signPath = $signature !== '' && is_file($signDirectory.$signature) ? $signDirectory.$signature : null;
                if (!$preview && $requireSignature && $signPath === null) {
                    return '请先提交签名';
                }

                $newPdf = bin2hex(random_bytes(16)).'.pdf';
                $path = $pdfDirectory.$newPdf;
                File::ensureDirectoryExists(dirname($path));
                $error = $render((array) $contract, $path, $signPath);
                if ($error !== null) {
                    return $error;
                }
                if (!is_file($path)) {
                    return '签订失败';
                }

                $updates = ['pdf_address' => $newPdf];
                if (!$preview) {
                    $updates += ['sign_addr' => $signature, 'status' => 1];
                }
                if (!$query->where('status', 2)->update($updates)) {
                    return self::STATUS_CHANGED;
                }

                return $contract;
            });
            $published = $result instanceof stdClass;
        } finally {
            if (!$published || $preview) {
                $this->removeFile($signDirectory, $newSignature);
            }
            if (!$published) {
                $this->removeFile($pdfDirectory, $newPdf);
            }
        }
        if (!$published) {
            return $result;
        }

        if (!$preview && $newSignature !== '') {
            $this->removeFile($signDirectory, $result->sign_addr ?? '', $newSignature);
        }
        $this->removeFile($pdfDirectory, $result->pdf_address ?? '', $newPdf);
        return null;
    }

    private function contract(int $id, ?int $uid): Builder
    {
        $query = DB::table('contract_pdf')->where('id', $id);
        if ($uid !== null) {
            $query->where('uid', $uid);
        }

        return $query;
    }

    private function writeSignature(string $source, string $directory): string
    {
        if (!preg_match('~^data:image/(png|jpe?g|gif);base64,~i', $source, $header)) {
            return '';
        }
        $image = base64_decode(substr($source, strlen($header[0])), true);
        $info = $image === false || $image === '' ? false : @getimagesizefromstring($image);
        $extension = str_replace('jpeg', 'jpg', strtolower($header[1]));
        $expected = ['png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG, 'gif' => IMAGETYPE_GIF];
        if (!$info || $info[2] !== $expected[$extension]) {
            return '';
        }

        File::ensureDirectoryExists($directory);
        $signature = bin2hex(random_bytes(16)).'.'.$extension;
        if (File::put($directory.$signature, $image) !== strlen($image)) {
            $this->removeFile($directory, $signature);
            return '';
        }

        return $signature;
    }

    private function removeFile(string $directory, string $name, string $retained = ''): void
    {
        if ($name !== '' && $name !== $retained && is_file($directory.$name)) {
            unlink($directory.$name);
        }
    }
}
