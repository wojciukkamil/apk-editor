<?php

declare(strict_types=1);

namespace App\Enum;

enum QuestionType: int
{
    case SINGLE_CHOICE_QUESTION = 1;
    case MULTIPLE_CHOICE_QUESTION = 2;

    public function label(): string
    {
        return match ($this) {
            self::SINGLE_CHOICE_QUESTION => 'Jednokrotny wybór (SINGLE_CHOICE_QUESTION)',
            self::MULTIPLE_CHOICE_QUESTION => 'Wielokrotny wybór (MULTIPLE_CHOICE_QUESTION)',
        };
    }
}
