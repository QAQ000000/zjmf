<?php

namespace App\Services\Clients\Home;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Keeps face-capture media private while reusing the native certification records and billing. */
final class MccertVerification
{
    private const PLUGIN = 'Mccert';

    private const CONSENT_MAX_AGE = 600;

    private const VIDEO_URL_TTL = 180;

    private const MAX_VIDEO_BYTES = 8_388_608;

    public function __construct(private readonly ?string $privateVideoDirectory = null) {}

    public function startSession(int $uid, int $type, array $certification): array
    {
        if ($uid <= 0 || !in_array($type, [1, 2], true)) {
            return ['status' => 400, 'msg' => '实名认证会话无效'];
        }
        if ($this->config() === null) {
            return ['status' => 400, 'msg' => '人脸实名服务尚未完成配置，请联系管理员'];
        }
        $table = $this->table($type);
        $record = DB::table($table)->where('auth_user_id', $uid)->first(['status', 'certify_id']);
        $existingId = is_string($record->certify_id ?? null) ? $record->certify_id : '';
        $log = $existingId !== ''
            ? DB::table('certifi_log')->where('uid', $uid)->where('type', $type)->where('certifi_type', self::PLUGIN)->latest('id')->first(['status', 'notes'])
            : null;
        $notes = is_string($log->notes ?? null) ? $log->notes : '';
        if ((int) ($record->status ?? 0) === 4 && (int) ($log->status ?? 0) === 4
            && $this->validSessionId($existingId) && $this->sessionIsBound($notes, $existingId)) {
            return ['status' => 200, 'certify_id' => $existingId, 'notes' => $notes];
        }

        $session = bin2hex(random_bytes(32));

        return ['status' => 200, 'certify_id' => $session,
            'notes' => 'Mccert session created:'.$session.' at '.time()];
    }

    public function getAuthStatus(string $sessionId): array
    {
        if (!$this->validSessionId($sessionId)) {
            return ['status' => 2, 'msg' => '实名认证会话无效或已过期'];
        }
        foreach (['certifi_person', 'certifi_company'] as $table) {
            $record = DB::table($table)->where('certify_id', $sessionId)->first(['status', 'auth_fail']);
            if ($record === null) {
                continue;
            }
            if ((int) $record->status === 4) {
                return ['status' => 4, 'msg' => '等待完成本次人脸核验'];
            }
            if ((int) $record->status === 1) {
                return ['status' => 1, 'msg' => '实名认证已通过'];
            }
            if ((int) $record->status === 2) {
                return ['status' => 2, 'msg' => '人脸核验未通过'];
            }
        }

        return ['status' => 2, 'msg' => '实名认证会话无效或已过期'];
    }

    public function acceptConsent(int $uid, int $type, string $sessionId): array
    {
        if (!$this->validSessionId($sessionId)) {
            return ['status' => 400, 'msg' => '实名认证会话无效或已过期'];
        }

        return DB::transaction(function () use ($uid, $type, $sessionId): array {
            $attempt = $this->pendingAttempt($uid, $type, $sessionId, lock: true);
            if (isset($attempt['error'])) {
                return $attempt['error'];
            }
            $notes = preg_replace('/(?:^|\n)Mccert consent accepted at [0-9]{10}(?=\n|$)/', '', (string) ($attempt['log']->notes ?? ''));
            $notes = trim((string) $notes."\nMccert consent accepted at ".time());
            DB::table('certifi_log')->where('id', $attempt['log']->id)->update(['notes' => $notes]);

            return ['status' => 200, 'msg' => '已记录实名核验授权'];
        }, attempts: 3);
    }

    public function verify(int $uid, int $type, string $sessionId, UploadedFile $video): array
    {
        if (!$this->validSessionId($sessionId) || !in_array($type, [1, 2], true)) {
            return ['status' => 400, 'msg' => '实名认证会话无效或已过期'];
        }
        $lock = null;
        $databaseLock = null;
        try {
            $lock = cache()->lock('mccert:verify:'.$uid.':'.$type.':'.$sessionId, 120);
            if (!$lock->get()) {
                return ['status' => 409, 'msg' => '当前核验正在处理，请稍后刷新页面'];
            }
            $databaseLock = $this->acquireDatabaseLock($uid, $type, $sessionId);
            if ($databaseLock === false) {
                return ['status' => 409, 'msg' => '当前核验正在处理，请稍后刷新页面'];
            }
            $attempt = $this->pendingAttempt($uid, $type, $sessionId);
            if (isset($attempt['error'])) {
                return $attempt['error'];
            }
            if (!$this->consentIsCurrent((string) ($attempt['log']->notes ?? ''))) {
                return ['status' => 403, 'msg' => '请先阅读并同意人脸核验的数据处理说明'];
            }
            $config = $this->config();
            if ($config === null) {
                return ['status' => 503, 'msg' => '人脸实名服务暂不可用，请联系管理员'];
            }
            $this->cleanupExpiredVideos();
            $stored = $this->storeVideo($video);
            try {
                $result = $this->compare($config, $attempt['record'], $stored);
            } finally {
                @unlink($stored['path']);
            }
            if ($result['kind'] === 'unavailable') {
                return ['status' => 503, 'msg' => '核验服务暂时不可用，请稍后重试'];
            }
            $passed = $result['kind'] === 'passed';
            if (!$this->finishAttempt($uid, $type, $sessionId, $passed)) {
                return ['status' => 409, 'msg' => '认证状态已变化，请刷新后重试'];
            }

            return $passed
                ? ['status' => 200, 'msg' => '人脸核验已完成，正在更新实名认证状态']
                : ['status' => 400, 'msg' => '人脸核验未通过，请检查后重新提交'];
        } catch (Throwable) {
            return ['status' => 503, 'msg' => '核验服务暂时不可用，请稍后重试'];
        } finally {
            if (is_array($databaseLock)) {
                $this->releaseDatabaseLock($databaseLock);
            }
            if ($lock !== null) {
                try {
                    $lock->release();
                } catch (Throwable) {
                    // Expired cache locks are released by their store.
                }
            }
        }
    }

    /** @return array{pdo: \\PDO, key: string}|false|null */
    private function acquireDatabaseLock(int $uid, int $type, string $sessionId): array|false|null
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            return null;
        }
        $pdo = $connection->getPdo();
        $key = 'zjmf:mccert:'.sha1($uid.'|'.$type.'|'.$sessionId);
        $statement = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $statement->execute([$key]);
        if ((int) $statement->fetchColumn() !== 1) {
            return false;
        }

        return ['pdo' => $pdo, 'key' => $key];
    }

    private function releaseDatabaseLock(array $lock): void
    {
        try {
            $statement = $lock['pdo']->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([$lock['key']]);
        } catch (Throwable) {
            // A disconnected MySQL session releases its advisory lock.
        }
    }

    public function videoAsset(string $token, string $extension, int $expires, string $signature): ?array
    {
        if (preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1 || !in_array($extension, ['mp4', 'webm'], true)
            || $expires < time() || $expires > time() + self::VIDEO_URL_TTL
            || preg_match('/\A[a-f0-9]{64}\z/D', $signature) !== 1) {
            return null;
        }
        $key = (string) config('app.key');
        if ($key === '' || !hash_equals(hash_hmac('sha256', $token.'|'.$extension.'|'.$expires, $key), $signature)) {
            return null;
        }
        $directory = $this->videoDirectory();
        $path = $directory.DIRECTORY_SEPARATOR.$token.'.'.$extension;
        $realDirectory = realpath($directory);
        $realPath = realpath($path);
        if (is_link($directory) || is_link($path) || $realDirectory === false || $realPath === false
            || $this->isPublicPath($realDirectory) || !str_starts_with($realPath, $realDirectory.DIRECTORY_SEPARATOR) || !is_file($realPath)) {
            return null;
        }

        return ['path' => $realPath, 'mime' => $extension === 'mp4' ? 'video/mp4' : 'video/webm'];
    }

    private function pendingAttempt(int $uid, int $type, string $sessionId, bool $lock = false): array
    {
        if ($uid <= 0 || !in_array($type, [1, 2], true)) {
            return ['error' => ['status' => 404, 'msg' => '实名认证会话无效或已过期']];
        }
        $recordQuery = DB::table($this->table($type))->where('auth_user_id', $uid);
        if ($lock) {
            $recordQuery->lockForUpdate();
        }
        $record = $recordQuery->first();
        $logQuery = DB::table('certifi_log')->where('uid', $uid)->where('type', $type)
            ->where('certifi_type', self::PLUGIN)->latest('id');
        if ($lock) {
            $logQuery->lockForUpdate();
        }
        $log = $logQuery->first();
        if ($record === null || $log === null || (int) $record->status !== 4 || (int) $log->status !== 4
            || !is_string($record->certify_id) || !hash_equals($record->certify_id, $sessionId)
            || !$this->sessionIsBound((string) ($log->notes ?? ''), $sessionId)) {
            return ['error' => ['status' => 404, 'msg' => '实名认证会话无效或已过期']];
        }
        $invoice = app(CertificationSubmission::class)->invoiceForAttempt($log);
        if (($invoice !== null && $invoice->status !== 'Paid')
            || ((int) ($log->invoice_id ?? 0) > 0 && $invoice === null)) {
            return ['error' => ['status' => 409, 'msg' => '请先完成本次实名认证付款']];
        }

        return ['record' => $record, 'log' => $log];
    }

    private function sessionIsBound(string $notes, string $sessionId): bool
    {
        $marker = preg_quote($sessionId, '/');

        return preg_match('/(?:^|\\n)Mccert session created:'.$marker.' at [0-9]{10}(?:\\n|$)/', $notes) === 1;
    }

    private function consentIsCurrent(string $notes): bool
    {
        if (preg_match('/(?:^|\n)Mccert consent accepted at ([0-9]{10})(?:\n|$)/', $notes, $matches) !== 1) {
            return false;
        }
        $acceptedAt = (int) $matches[1];

        return $acceptedAt <= time() && time() - $acceptedAt <= self::CONSENT_MAX_AGE;
    }

    private function finishAttempt(int $uid, int $type, string $sessionId, bool $passed): bool
    {
        return DB::transaction(function () use ($uid, $type, $sessionId, $passed): bool {
            $table = $this->table($type);
            $record = DB::table($table)->where('auth_user_id', $uid)->lockForUpdate()->first(['id', 'status', 'certify_id']);
            if ($record === null || (int) $record->status !== 4 || !is_string($record->certify_id)
                || !hash_equals($record->certify_id, $sessionId)) {
                return false;
            }
            $log = DB::table('certifi_log')->where('uid', $uid)->where('type', $type)->where('certifi_type', self::PLUGIN)
                ->latest('id')->lockForUpdate()->first(['id', 'status']);
            if ($log === null || (int) $log->status !== 4) {
                return false;
            }
            $now = time();
            DB::table($table)->where('id', $record->id)->update([
                'status' => $passed ? 1 : 2, 'auth_fail' => $passed ? '' : '人脸核验未通过', 'update_time' => $now,
            ]);
            DB::table('certifi_log')->where('id', $log->id)->update([
                'status' => $passed ? 1 : 2, 'error' => $passed ? '' : '人脸核验未通过',
            ]);

            return true;
        }, attempts: 3);
    }

    private function compare(array $config, object $record, array $stored): array
    {
        $videoUrl = $this->videoUrl($stored);
        $liveness = Http::asForm()->acceptJson()->withHeaders([
            'Authorization' => 'APPCODE '.$config['ali_liveness_code'],
        ])->timeout(45)->post('https://xeliveness.market.alicloudapi.com/identity/liveness_video_verification', [
            'liveness_video_url' => $videoUrl, 'motions' => 'MOUTH', 'complexity' => '2',
        ]);
        $result = $liveness->json();
        if (!$liveness->successful() || !is_array($result) || ($result['status'] ?? null) !== 'OK') {
            return ['kind' => 'unavailable'];
        }
        $live = $result['result'] ?? null;
        if (!is_array($live) || !($live['passed'] ?? false)) {
            return ['kind' => 'rejected'];
        }
        $motions = $live['motions'] ?? null;
        if (!is_array($motions) || $motions === []) {
            return ['kind' => 'rejected'];
        }
        foreach ($motions as $motion) {
            if (!is_array($motion) || !($motion['passed'] ?? false) || !is_numeric($motion['score'] ?? null)
                || (float) $motion['score'] < 0.25) {
                return ['kind' => 'rejected'];
            }
        }
        $imageId = $live['feature_image_id'] ?? null;
        if (!is_string($imageId) || preg_match('/\A[A-Za-z0-9._-]{1,128}\z/D', $imageId) !== 1) {
            return ['kind' => 'unavailable'];
        }
        $imageResponse = Http::accept('image/jpeg, image/png')->withHeaders([
            'Authorization' => 'APPCODE '.$config['ali_liveness_code'],
        ])->timeout(20)->get('https://xeliveness.market.alicloudapi.com/liveness/liveness_image/'.rawurlencode($imageId));
        $image = $imageResponse->body();
        $imageMime = strtolower(trim(explode(';', (string) $imageResponse->header('Content-Type'))[0]));
        if (!$imageResponse->successful() || !in_array($imageMime, ['image/jpeg', 'image/png'], true)
            || strlen($image) < 1000 || strlen($image) > self::MAX_VIDEO_BYTES) {
            return ['kind' => 'unavailable'];
        }
        $comparison = Http::asForm()->acceptJson()->withHeaders([
            'Authorization' => 'APPCODE '.$config['ali_face_code'],
        ])->timeout(30)->post('https://zfa.market.alicloudapi.com/efficient/idfaceIdentity', [
            'name' => (string) $record->auth_real_name,
            'number' => (string) $record->auth_card_number,
            'base64Str' => base64_encode($image),
            'liveChk' => '0',
            'Threshold' => (string) $config['threshold'],
        ]);
        $face = $comparison->json();
        if (!$comparison->successful() || !is_array($face) || (int) ($face['error_code'] ?? -1) !== 0) {
            return ['kind' => 'unavailable'];
        }
        $validation = filter_var($face['result']['Validate_Result'] ?? null, FILTER_VALIDATE_INT);
        if (in_array($validation, [1, 2], true)) {
            return ['kind' => 'passed'];
        }
        if (in_array($validation, [-7, -6, -5, -4, -3, -2, -1, 3, 4, 5, 6, 7], true)) {
            return ['kind' => 'rejected'];
        }

        return ['kind' => 'unavailable'];
    }

    private function config(): ?array
    {
        $raw = DB::table('plugin')->where('module', 'certification')->where('name', self::PLUGIN)->where('status', 1)->value('config');
        $config = json_decode((string) $raw, true);
        if (!is_array($config)) {
            return null;
        }
        $liveCode = trim((string) ($config['ali_liveness_code'] ?? ''));
        $faceCode = trim((string) ($config['ali_face_code'] ?? ''));
        if ($liveCode === '' || $faceCode === '' || strlen($liveCode) > 512 || strlen($faceCode) > 512) {
            return null;
        }
        $threshold = $config['threshold'] ?? '0.3';
        if (!is_numeric($threshold) || !is_finite((float) $threshold) || (float) $threshold < 0.1 || (float) $threshold > 1.0) {
            $threshold = '0.3';
        }

        return ['ali_liveness_code' => $liveCode, 'ali_face_code' => $faceCode, 'threshold' => (string) $threshold];
    }

    private function storeVideo(UploadedFile $video): array
    {
        $extension = match ($video->getMimeType()) {
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
            default => '',
        };
        $size = $video->getSize();
        if ($extension === '' || !is_int($size) || $size < 1024 || $size > self::MAX_VIDEO_BYTES) {
            throw new RuntimeException('Unsupported face video.');
        }
        $directory = $this->videoDirectory();
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Private face video directory unavailable.');
        }
        $realDirectory = realpath($directory);
        if (is_link($directory) || $realDirectory === false || $this->isPublicPath($realDirectory) || !is_writable($realDirectory)) {
            throw new RuntimeException('Private face video directory unavailable.');
        }
        $directory = $realDirectory;
        $token = bin2hex(random_bytes(32));
        $path = $directory.DIRECTORY_SEPARATOR.$token.'.'.$extension;
        $contents = @file_get_contents($video->getRealPath());
        if (!is_string($contents) || strlen($contents) !== $size) {
            throw new RuntimeException('Face video could not be read.');
        }
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Private face video could not be created.');
        }
        try {
            if (!@chmod($path, 0600) || fwrite($handle, $contents) !== strlen($contents) || !fflush($handle)) {
                throw new RuntimeException('Private face video could not be written.');
            }
        } catch (Throwable $error) {
            @unlink($path);
            throw $error;
        } finally {
            fclose($handle);
            unset($contents);
        }

        return ['path' => $path, 'token' => $token, 'extension' => $extension];
    }

    private function videoUrl(array $stored): string
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        if (parse_url($appUrl, PHP_URL_SCHEME) !== 'https' || !is_string(parse_url($appUrl, PHP_URL_HOST))) {
            throw new RuntimeException('HTTPS APP_URL is required for external face verification.');
        }
        $expires = time() + self::VIDEO_URL_TTL;
        $key = (string) config('app.key');
        if ($key === '') {
            throw new RuntimeException('Application signing key unavailable.');
        }
        $signature = hash_hmac('sha256', $stored['token'].'|'.$stored['extension'].'|'.$expires, $key);

        return $appUrl.route('mccert.video.asset', [
            'token' => $stored['token'], 'extension' => $stored['extension'], 'expires' => $expires, 'signature' => $signature,
        ], false);
    }

    private function videoDirectory(): string
    {
        return $this->privateVideoDirectory ?? storage_path('app/private/mccert');
    }

    private function isPublicPath(string $path): bool
    {
        $public = realpath(public_path());

        return $public !== false && ($path === $public || str_starts_with($path, $public.DIRECTORY_SEPARATOR));
    }

    public function cleanupExpiredVideos(): void
    {
        $directory = $this->videoDirectory();
        $realDirectory = realpath($directory);
        if (!is_dir($directory) || is_link($directory) || $realDirectory === false || $this->isPublicPath($realDirectory)) {
            return;
        }
        foreach (glob($realDirectory.DIRECTORY_SEPARATOR.'*.{mp4,webm}', GLOB_BRACE) ?: [] as $path) {
            if (!is_link($path) && is_file($path) && time() - (int) @filemtime($path) > 600) {
                @unlink($path);
            }
        }
    }

    private function table(int $type): string
    {
        return $type === 1 ? 'certifi_person' : 'certifi_company';
    }

    private function validSessionId(string $sessionId): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/D', $sessionId) === 1;
    }
}
