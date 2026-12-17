<?php

declare(strict_types=1);

namespace App\Enum;

use App\Apk\Model\ApkVariant;

enum SourceType: int
{
    case SOBOL = 1;
    case DIRECT = 2;
    case SOBOL_RESIGNATION = 3;
    case DIRECT_RESIGNATION = 4;

    public const string ROUTE_PATTERN = 'SOBOL|DIRECT|SOBOL_RESIGNATION|DIRECT_RESIGNATION';

    public function label(): string
    {
        return $this->name;
    }

    public static function fromVariant(ApkVariant $variant): self
    {
        return match ($variant) {
            ApkVariant::SOBOL => self::SOBOL,
            ApkVariant::DIRECT => self::DIRECT,
            ApkVariant::SOBOL_RESIGNATION => self::SOBOL_RESIGNATION,
            ApkVariant::DIRECT_RESIGNATION => self::DIRECT_RESIGNATION,
        };
    }

    public static function fromName(string $name): ?self
    {
        return match (strtoupper($name)) {
            'SOBOL' => self::SOBOL,
            'DIRECT' => self::DIRECT,
            'SOBOL_RESIGNATION' => self::SOBOL_RESIGNATION,
            'DIRECT_RESIGNATION' => self::DIRECT_RESIGNATION,
            default => null,
        };
    }
}
