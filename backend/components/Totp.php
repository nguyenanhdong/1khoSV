<?php

namespace backend\components;

/** Mã xác thực 6 số theo thời gian (RFC 6238), dùng với Google Authenticator, Microsoft Authenticator... */
class Totp
{
    const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret()
    {
        $s = '';
        for ($i = 0; $i < 32; $i++) {
            $s .= self::ALPHABET[random_int(0, 31)];
        }
        return $s;
    }

    public static function code($secret, $step = null)
    {
        $bits = '';
        foreach (str_split($secret) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr(bindec($byte));
            }
        }
        $hash = hash_hmac('sha1', pack('J', $step ?? intdiv(time(), 30)), $key, true);
        $offset = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
        return str_pad((string)($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Chấp nhận lệch đồng hồ ±30 giây. */
    public static function verify($secret, $input)
    {
        $input = preg_replace('/\D/', '', (string)$input);
        foreach ([0, -1, 1] as $d) {
            if (hash_equals(self::code($secret, intdiv(time(), 30) + $d), $input)) {
                return true;
            }
        }
        return false;
    }
}
