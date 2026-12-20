<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

/** Opaque public identifiers; internal auto-increment ids never reach members. */
final class Ids
{
    private const ALPHABET = '23456789abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';

    public static function public(string $prefix = '', int $length = 16): string
    {
        $out = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < $length; $i++) $out .= self::ALPHABET[random_int(0, $max)];
        return $prefix . $out;
    }

    public static function valid(string $id, int $max = 40): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_-]{4,' . $max . '}$/', $id);
    }
}
