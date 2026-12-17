<?php

declare(strict_types=1);

namespace App\Apk;

final class UuidGenerator
{
    public const string PATTERN = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}';

    public static function v7(): string
    {
        $ms = (int) floor(microtime(true) * 1000);
        $timeHex = str_pad(dechex($ms), 12, '0', \STR_PAD_LEFT);
        $rand = random_bytes(10);

        $rand[0] = \chr((\ord($rand[0]) & 0x0F) | 0x70);
        $rand[2] = \chr((\ord($rand[2]) & 0x3F) | 0x80);

        return \sprintf(
            '%s-%s-%s-%s-%s',
            substr($timeHex, 0, 8),
            substr($timeHex, 8, 4),
            bin2hex(substr($rand, 0, 2)),
            bin2hex(substr($rand, 2, 2)),
            bin2hex(substr($rand, 4, 6)),
        );
    }
}
