<?php

namespace App\Http\Controllers\Api;

use App\Services\Clients\Home\MccertVerification;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class MccertVideoAssetController
{
    public function __invoke(string $token, string $extension, string $expires, string $signature, MccertVerification $verification): Response|BinaryFileResponse
    {
        $asset = $verification->videoAsset($token, $extension, (int) $expires, $signature);
        if ($asset === null) {
            return response('Not found', 404, ['Cache-Control' => 'no-store']);
        }
        // The fourth constructor argument is $public: the default would mark a private face
        // capture as public and drop the "private" directive while preparing the response.
        $file = new BinaryFileResponse($asset['path'], 200, [
            'Content-Type' => $asset['mime'],
            'Content-Disposition' => 'inline; filename="capture.'.$extension.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ], false);

        return $file->setPrivate();
    }
}
