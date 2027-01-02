<?php

namespace App\Services\Database;

use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The business database upgrade stopped. It says whether a write had already happened,
 * so the caller can decide if maintenance has to stay or the site may serve again.
 */
final class DatabaseUpgradeFailed extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $phase,
        public readonly bool $writesStarted,
        public readonly ?string $backupManifest,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /** The deepest cause as one bounded line, for the operator and the application log. */
    public function cause(): string
    {
        return self::describe($this);
    }

    public static function describe(Throwable $error): string
    {
        for ($root = $error; $root->getPrevious() !== null; $root = $root->getPrevious()) {
            // Walk to the original cause.
        }
        $message = trim($root->getMessage());
        // Collapse whitespace; fall back without the UTF-8 flag when the message holds raw bytes.
        $message = (string) (preg_replace('/\s+/u', ' ', $message) ?? preg_replace('/\s+/', ' ', $message));

        // Str::limit() appends "..." by default; the single-character ellipsis keeps one line short.
        return $root::class.': '.Str::limit((string) preg_replace('/[\x00-\x1f\x7f]/', '', $message), 300, '…');
    }
}
