<?php

namespace App\Domain\Security;

/** RFC 6238 time-based one-time passwords (Google/Microsoft Authenticator compatible). */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secret(): string
    {
        return implode('', array_map(fn () => self::ALPHABET[random_int(0, 31)], range(1, 32)));
    }

    public static function code(string $secret, ?int $time = null): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = implode('', array_map(fn ($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
        $hash = hash_hmac('sha1', pack('J', intdiv($time ?? time(), 30)), $key, true);
        $offset = ord($hash[19]) & 0xF;

        return str_pad((string) ((unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function verify(string $secret, string $code): bool
    {
        foreach ([-1, 0, 1] as $drift) {
            if (hash_equals(self::code($secret, time() + $drift * 30), $code)) {
                return true;
            }
        }

        return false;
    }

    public static function uri(string $secret, string $account): string
    {
        return 'otpauth://totp/'.rawurlencode('MSPL HRMS:'.$account).'?secret='.$secret.'&issuer='.rawurlencode('MSPL HRMS');
    }
}
