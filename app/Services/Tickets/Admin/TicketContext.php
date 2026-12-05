<?php

namespace App\Services\Tickets\Admin;

use Closure;

/** Keeps controller scope checks, attachment overrides, and legacy effects at their original call sites. */
final class TicketContext
{
    public function __construct(
        public readonly mixed $language,
        private readonly Closure $requestBody,
        private readonly Closure $clientAccess,
        private readonly Closure $removeAttachments,
        private readonly Closure $dispatchHook,
        private readonly Closure $writeActivity,
        private readonly Closure $pushTicketReply,
        private readonly Closure $asyncCurlMulti,
        private readonly Closure $checkSmsPolicy,
    ) {}

    public function body(): array
    {
        return ($this->requestBody)();
    }

    public function mayAccessClientId(int $uid): bool
    {
        return ($this->clientAccess)($uid);
    }

    public function deleteAttachments($attachment = [])
    {
        return ($this->removeAttachments)($attachment);
    }

    public function hook(...$arguments)
    {
        return ($this->dispatchHook)(...$arguments);
    }

    public function activeLog(...$arguments)
    {
        return ($this->writeActivity)(...$arguments);
    }

    public function pushReply(...$arguments)
    {
        return ($this->pushTicketReply)(...$arguments);
    }

    public function dispatchAsync(...$arguments)
    {
        return ($this->asyncCurlMulti)(...$arguments);
    }

    public function smsPolicy(...$arguments)
    {
        return ($this->checkSmsPolicy)(...$arguments);
    }
}
