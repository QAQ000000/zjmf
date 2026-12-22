<?php

namespace App\Services\Cart;

use Illuminate\Support\Facades\DB;

final readonly class CheckoutCartSnapshot
{
    private function __construct(public ?array $stored, private int $lastOrderId) {}

    public static function capture(int $uid): self
    {
        // An order can consume a guest-only cart or be followed by an identical re-add.
        // The cart contents and its second-resolution timestamp can then repeat.
        $lastOrderId = self::lastOrderId($uid);

        return new self(self::readCart($uid), $lastOrderId);
    }

    public static function readCart(int $uid, bool $lock = false): ?array
    {
        $row = DB::table('cart_session')->where('uid', (string) $uid)->first();
        if ($lock && $row !== null && DB::connection()->getDriverName() !== 'sqlite') {
            // Lock the actual row by primary key. The client lock covers absent rows
            // between checkouts without taking a gap lock in cart_session.
            $row = DB::table('cart_session')->where('id', $row->id)->lockForUpdate()->first();
        }

        return $row === null ? null : (array) $row;
    }

    public function isCurrent(int $uid, ?array $stored): bool
    {
        return $this->stored === $stored && $this->lastOrderId === self::lastOrderId($uid);
    }

    private static function lastOrderId(int $uid): int
    {
        return (int) DB::table('orders')->where('uid', $uid)->orderByDesc('id')->value('id');
    }
}
