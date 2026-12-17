<?php

declare(strict_types=1);

namespace App\Form\Dto;

use App\Entity\Answer;
use App\Entity\AnswerSequence;
use App\Entity\AnswerSequenceFunction;
use Symfony\Component\Validator\Constraints as Assert;

final class AnswerSequenceData
{
    #[Assert\NotNull(message: 'Wybierz istniejącą funkcję sekwencji.', groups: ['crud'])]
    public ?AnswerSequenceFunction $answerSequenceFunction = null;

    #[Assert\NotNull(message: 'Wybierz istniejącą odpowiedź.')]
    public ?Answer $answer = null;

    public static function fromEntity(AnswerSequence $sequence): self
    {
        $dto = new self();
        $dto->answerSequenceFunction = $sequence->getAnswerSequenceFunction();
        $dto->answer = $sequence->getAnswer();

        return $dto;
    }
}
