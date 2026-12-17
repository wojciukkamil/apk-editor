<?php

declare(strict_types=1);

namespace App\Enum;

enum SurveyStatus: int
{
    case INACTIVE = 0;
    case ACTIVE = 1;

    public function label(): string
    {
        return match ($this) {
            self::INACTIVE => 'Nieaktywna (0)',
            self::ACTIVE => 'Aktywna (1)',
        };
    }
}
