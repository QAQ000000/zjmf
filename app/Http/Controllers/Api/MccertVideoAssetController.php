<?php

namespace App\Http\Controllers\Api;

use App\Services\Clients\Home\MccertVerification;
use Illuminate\Http\Response;

final class MccertVideoAssetController
{
    public function __invoke(string $token, string $extension, string $expires, string $signature, MccertVerification $verification): Response|\Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $asset = $verification->videoAsset($token, $extension, (int) $expires, $signature);
        if ($asset === null) {
            return response('Not found', 404, ['Cache-Control' => 'no-store']);
        }

        return response()->file($asset['path'], [
            'Content-Type' => $asset['mime'],
            'Content-Disposition' => 'inline; filename="capture.'.$extension.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
