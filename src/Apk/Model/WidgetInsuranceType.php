<?php

declare(strict_types=1);

namespace App\Apk\Model;

enum WidgetInsuranceType: string
{
    case TRAVEL = 'travel';
    case RESIGNATION = 'resignation';

    public function label(): string
    {
        return match ($this) {
            self::TRAVEL => 'Ubezpieczenie podróży zagranicznej',
            self::RESIGNATION => 'Ubezpieczenie kosztów rezygnacji z podróży',
        };
    }

    public function scriptFilename(): string
    {
        return match ($this) {
            self::TRAVEL => 'tuz-apk-manager-bts-direct.js',
            self::RESIGNATION => 'tuz-apk-manager-bts-direct-resignation.js',
        };
    }

    public function sourceType(): string
    {
        return match ($this) {
            self::TRAVEL => 'DIRECT',
            self::RESIGNATION => 'DIRECT_RESIGNATION',
        };
    }
}
