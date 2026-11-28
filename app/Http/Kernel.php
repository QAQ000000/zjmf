<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

/** Use the same compatibility request for routing, events and termination. */
class Kernel extends HttpKernel
{
    private ?\WeakMap $legacyRequests = null;

    public function handle($request)
    {
        $legacyRequest = $request instanceof LegacyRequest ? $request : LegacyRequest::createFrom($request);

        if ($request !== $legacyRequest) {
            $this->legacyRequests ??= new \WeakMap();
            $this->legacyRequests[$request] = $legacyRequest;
        }

        try {
            return parent::handle($legacyRequest);
        } finally {
            if ($request !== $legacyRequest) {
                // Callers may inspect the original request after handle() returns.
                LegacyRequest::createFrom($legacyRequest, $request);
            }
        }
    }

    public function terminate($request, $response)
    {
        try {
            parent::terminate($this->legacyRequests[$request] ?? $request, $response);
        } finally {
            unset($this->legacyRequests[$request]);
        }
    }
}
