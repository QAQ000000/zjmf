<?php

namespace App\Services\Clients\Home;

use Illuminate\Support\Facades\Http;

/** Calls the Aliyun Market liveness and face-comparison APIs and turns their answer into a verdict. */
final class MccertFaceProvider
{
    private const LIVENESS_URL = 'https://xeliveness.market.alicloudapi.com/identity/liveness_video_verification';

    private const LIVENESS_IMAGE_URL = 'https://xeliveness.market.alicloudapi.com/liveness/liveness_image/';

    private const FACE_URL = 'https://zfa.market.alicloudapi.com/efficient/idfaceIdentity';

    private const MAX_IMAGE_BYTES = 8_388_608;

    /**
     * Every outcome is one of passed / rejected / unavailable. "unavailable" means no decision
     * was reached, so nothing about the client may be concluded from it.
     *
     * @param array{ali_liveness_code: string, ali_face_code: string, similarity_min: float} $config
     * @return array{kind: string, reason: string}
     */
    public function compare(array $config, object $record, string $videoUrl): array
    {
        $liveness = Http::asForm()->acceptJson()->withHeaders([
            'Authorization' => 'APPCODE '.$config['ali_liveness_code'],
        ])->timeout(45)->post(self::LIVENESS_URL, [
            'liveness_video_url' => $videoUrl, 'motions' => 'MOUTH', 'complexity' => '2',
        ]);
        $result = $liveness->json();
        if (!$liveness->successful() || !is_array($result) || ($result['status'] ?? null) !== 'OK') {
            return ['kind' => 'unavailable', 'reason' => 'liveness_unavailable'];
        }
        $live = $result['result'] ?? null;
        if (!is_array($live) || !($live['passed'] ?? false)) {
            return ['kind' => 'rejected', 'reason' => 'liveness_rejected'];
        }
        $motions = $live['motions'] ?? null;
        if (!is_array($motions) || $motions === []) {
            return ['kind' => 'rejected', 'reason' => 'liveness_motion_missing'];
        }
        foreach ($motions as $motion) {
            if (!is_array($motion) || !($motion['passed'] ?? false) || !is_numeric($motion['score'] ?? null)
                || (float) $motion['score'] < 0.25) {
                return ['kind' => 'rejected', 'reason' => 'liveness_motion_failed'];
            }
        }
        $imageId = $live['feature_image_id'] ?? null;
        if (!is_string($imageId) || preg_match('/\A[A-Za-z0-9._-]{1,128}\z/D', $imageId) !== 1) {
            return ['kind' => 'unavailable', 'reason' => 'feature_image_unavailable'];
        }
        $imageResponse = Http::accept('image/jpeg, image/png')->withHeaders([
            'Authorization' => 'APPCODE '.$config['ali_liveness_code'],
        ])->timeout(20)->get(self::LIVENESS_IMAGE_URL.rawurlencode($imageId));
        $image = $imageResponse->body();
        $imageMime = strtolower(trim(explode(';', (string) $imageResponse->header('Content-Type'))[0]));
        if (!$imageResponse->successful() || !in_array($imageMime, ['image/jpeg', 'image/png'], true)
            || strlen($image) < 1000 || strlen($image) > self::MAX_IMAGE_BYTES) {
            return ['kind' => 'unavailable', 'reason' => 'feature_image_unavailable'];
        }
        // The provider's Threshold parameter is a liveness threshold, not a face-similarity one,
        // so the decision relies on its verdict plus the returned Similarity instead.
        $comparison = Http::asForm()->acceptJson()->withHeaders([
            'Authorization' => 'APPCODE '.$config['ali_face_code'],
        ])->timeout(30)->post(self::FACE_URL, [
            'name' => (string) $record->auth_real_name,
            'number' => (string) $record->auth_card_number,
            'base64Str' => base64_encode($image),
            'liveChk' => '0',
        ]);
        $face = $comparison->json();
        if (!$comparison->successful() || !is_array($face) || (int) ($face['error_code'] ?? -1) !== 0) {
            return ['kind' => 'unavailable', 'reason' => 'comparison_unavailable'];
        }

        return $this->judge($face['result'] ?? null, (float) $config['similarity_min']);
    }

    /**
     * Validate_Result 1 means "same person", 2 "possibly the same person" and 3 "not the same
     * person". Only an explicit match whose thousand-scale Similarity reaches the configured
     * minimum passes; any other well-formed verdict is a refusal. A malformed answer is never
     * accepted and leaves the attempt retryable.
     *
     * @return array{kind: string, reason: string}
     */
    public function judge(mixed $result, float $similarityMin): array
    {
        $validation = is_array($result) ? filter_var($result['Validate_Result'] ?? null, FILTER_VALIDATE_INT) : false;
        if ($validation === false) {
            return ['kind' => 'unavailable', 'reason' => 'comparison_malformed'];
        }
        if ($validation !== 1) {
            return ['kind' => 'rejected', 'reason' => 'validate_result_'.$validation];
        }
        $similarity = is_array($result) ? ($result['Similarity'] ?? null) : null;
        if (!is_numeric($similarity) || !is_finite((float) $similarity)) {
            return ['kind' => 'unavailable', 'reason' => 'similarity_missing'];
        }

        return (float) $similarity >= $similarityMin
            ? ['kind' => 'passed', 'reason' => 'similarity_above_minimum']
            : ['kind' => 'rejected', 'reason' => 'similarity_below_minimum'];
    }
}
