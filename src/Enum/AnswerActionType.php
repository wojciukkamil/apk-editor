<?php

declare(strict_types=1);

namespace App\Enum;

enum AnswerActionType: int
{
    case NO_ACTION = 1;
    case BREAK_SURVEY = 2;
    case FINISH_SURVEY = 3;
    case FINISH_SURVEY_EXTERNAL_APK = 4;

    public function label(): string
    {
        return match ($this) {
            self::NO_ACTION => 'Brak akcji (NO_ACTION)',
            self::BREAK_SURVEY => 'Przerwij ankietę (BREAK_SURVEY)',
            self::FINISH_SURVEY => 'Zakończ ankietę (FINISH_SURVEY)',
            self::FINISH_SURVEY_EXTERNAL_APK => 'Zakończ - zewnętrzne APK (FINISH_SURVEY_EXTERNAL_APK)',
        };
    }
}
