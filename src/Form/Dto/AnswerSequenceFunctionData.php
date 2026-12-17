<?php

declare(strict_types=1);

namespace App\Form\Dto;

use App\Entity\AnswerSequenceFunction;
use App\Entity\Survey;
use App\Enum\AnswerActionType;
use Symfony\Component\Validator\Constraints as Assert;

final class AnswerSequenceFunctionData
{
    #[Assert\NotNull(message: 'Wybierz istniejącą ankietę.', groups: ['crud'])]
    public ?Survey $survey = null;

    public ?AnswerActionType $answerActionType = null;

    #[Assert\Length(max: 255, maxMessage: 'Komunikat może mieć maksymalnie {{ limit }} znaków.')]
    public ?string $message = null;

    public static function fromEntity(AnswerSequenceFunction $function): self
    {
        $dto = new self();
        $dto->survey = $function->getSurvey();
        $dto->answerActionType = $function->getAnswerActionType();
        $dto->message = $function->getMessage();

        return $dto;
    }
}
