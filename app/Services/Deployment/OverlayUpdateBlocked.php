<?php

namespace App\Services\Deployment;

use RuntimeException;

/** A deployment condition that can be shown to the authenticated operator. */
final class OverlayUpdateBlocked extends RuntimeException {}
