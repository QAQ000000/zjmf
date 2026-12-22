<?php

namespace App\Services\Cart;

use App\Support\Credentials\CredentialCipher;
use InvalidArgumentException;
use SensitiveParameter;
use stdClass;

final class CartCredentials
{
    private const STORED_PASSWORD = '__zjmf_cart_ciphertext_v1';

    private const GUEST_SESSION = 'cart.credentials.guest';

    private const GUEST_PREFIX = 'cart-v1:';

    public static function encodeAccount(#[SensitiveParameter] ?array $cart, int $uid): string
    {
        foreach (is_array($cart['products'] ?? null) ? $cart['products'] : [] as $position => $line) {
            if (is_array($line) && isset($line['password'])) {
                $cart['products'][$position]['password'] = self::sealPassword($line['password'], $uid, $line['pid'] ?? null, $position);
            }
        }

        return json_encode($cart, JSON_THROW_ON_ERROR);
    }

    public static function decodeAccount(#[SensitiveParameter] string $json, int $uid): array
    {
        $cart = json_decode($json, true);
        if (! is_array($cart)) {
            return [];
        }
        foreach (is_array($cart['products'] ?? null) ? $cart['products'] : [] as $position => $line) {
            if (is_array($line) && isset($line['password'])) {
                $password = $line['password'];
                $cart['products'][$position]['password'] = is_array($password) && array_key_exists(self::STORED_PASSWORD, $password)
                    ? self::open($password[self::STORED_PASSWORD], self::accountPurpose($uid, $line['pid'] ?? null, $position))
                    : self::plainPassword($password);
            }
        }

        return $cart;
    }

    public static function encodeGuest(#[SensitiveParameter] ?array $cart): string
    {
        $json = json_encode($cart, JSON_THROW_ON_ERROR);
        foreach (is_array($cart['products'] ?? null) ? $cart['products'] : [] as $line) {
            if (is_array($line) && self::plainPassword($line['password'] ?? '') !== '') {
                if (! request()->hasSession()) {
                    throw new InvalidArgumentException('A browser session is required to store cart credentials');
                }
                // Keep large encrypted carts out of the browser's per-cookie size limit.
                $id = bin2hex(random_bytes(24));
                $ciphertext = CredentialCipher::encrypt($json, 'cart.guest.'.$id);
                request()->session()->put(self::GUEST_SESSION, ['id' => $id, 'cart' => $ciphertext]);

                return self::GUEST_PREFIX.$id;
            }
        }

        self::forgetGuestContext();

        return $json;
    }

    public static function decodeGuest(#[SensitiveParameter] mixed $cookie): array
    {
        if (! is_string($cookie) || $cookie === '') {
            return [];
        }
        if (str_starts_with($cookie, self::GUEST_PREFIX)) {
            $guest = request()->hasSession() ? request()->session()->get(self::GUEST_SESSION) : null;
            $id = substr($cookie, strlen(self::GUEST_PREFIX));
            if (! is_array($guest) || ($guest['id'] ?? null) !== $id) {
                return [];
            }
            $cookie = self::open($guest['cart'] ?? null, 'cart.guest.'.$id);
        }
        $cart = json_decode($cookie, true);
        if (! is_array($cart)) {
            return [];
        }
        foreach (is_array($cart['products'] ?? null) ? $cart['products'] : [] as $position => $line) {
            if (is_array($line) && isset($line['password'])) {
                // Legacy cookie JSON only supplies plaintext, including ciphertext-looking strings.
                $cart['products'][$position]['password'] = self::plainPassword($line['password']);
            }
        }

        return $cart;
    }

    public static function forgetGuest(): void
    {
        self::forgetGuestContext();
        think_cookie('shop_cookie', null);
    }

    /** Convert a trusted cart_session row without changing bytes when no password needs migration. */
    public static function migrate(#[SensitiveParameter] string $json, int $uid): string
    {
        if ($uid <= 0) {
            throw new InvalidArgumentException('An account cart requires a positive user ID');
        }
        if ($json === '') {
            return $json;
        }
        $cart = json_decode($json, false, flags: JSON_THROW_ON_ERROR);
        $products = $cart->products ?? null;
        if (! is_array($products) && ! $products instanceof stdClass) {
            return $json;
        }
        $changed = false;
        foreach ($products as $position => $line) {
            if (! $line instanceof stdClass || ! isset($line->password)) {
                continue;
            }
            $password = $line->password;
            if ($password instanceof stdClass && property_exists($password, self::STORED_PASSWORD)) {
                self::open($password->{self::STORED_PASSWORD}, self::accountPurpose($uid, $line->pid ?? null, $position));
            } elseif (is_scalar($password) && $password !== '') {
                $line->password = self::sealPassword($password, $uid, $line->pid ?? null, $position);
                $changed = true;
            }
        }

        return $changed ? json_encode($cart, JSON_THROW_ON_ERROR) : $json;
    }

    private static function plainPassword(#[SensitiveParameter] mixed $password): string
    {
        return is_scalar($password) ? (string) $password : '';
    }

    private static function sealPassword(#[SensitiveParameter] mixed $password, int $uid, mixed $pid, int|string $position): array|string
    {
        $plain = self::plainPassword($password);

        return $plain === '' ? '' : [self::STORED_PASSWORD => CredentialCipher::encrypt($plain, self::accountPurpose($uid, $pid, $position))];
    }

    private static function accountPurpose(int $uid, mixed $pid, int|string $position): string
    {
        $product = CheckoutCartInput::positiveInteger($pid);

        return "cart.password.account.{$uid}.product.{$product}.position.{$position}";
    }

    private static function forgetGuestContext(): void
    {
        if (request()->hasSession()) {
            request()->session()->forget(self::GUEST_SESSION);
        }
    }

    private static function open(#[SensitiveParameter] mixed $ciphertext, string $purpose): string
    {
        try {
            if (is_string($ciphertext) && CredentialCipher::isEncrypted($ciphertext)) {
                return CredentialCipher::decrypt($ciphertext, $purpose);
            }
        } catch (\Exception) {
            // Do not expose details from the cipher or continue with corrupted credentials.
        }

        throw new InvalidArgumentException('Cart credentials cannot be read');
    }
}
