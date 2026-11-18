<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

/**
 * ULID generator and validator.
 */
class Ulid
{
    /**
     * Crockford base32 alphabet.
     *
     * @var string
     */
    protected const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * Generate a ULID string.
     *
     * @return string
     */
    public static function generate(): string
    {
        $time = (int)(microtime(true) * 1000);
        $encoded = '';

        for ($i = 9; $i >= 0; $i--) {
            $encoded = static::ALPHABET[$time % 32] . $encoded;
            $time = (int)($time / 32);
        }

        for ($i = 0; $i < 16; $i++) {
            $encoded .= static::ALPHABET[random_int(0, 31)];
        }

        return $encoded;
    }

    /**
     * Determine if the value is a valid ULID.
     *
     * @param mixed $value Value
     * @return bool
     */
    public static function isValid(mixed $value): bool
    {
        return is_string($value) && (bool)preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $value);
    }
}
