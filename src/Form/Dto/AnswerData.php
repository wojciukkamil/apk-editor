<?php

declare(strict_types=1);

namespace App\Form\Dto;

use App\Entity\Answer;
use App\Entity\Question;
use App\Enum\AnswerActionType;
use Symfony\Component\Validator\Constraints as Assert;

final class AnswerData
{
    #[Assert\NotNull(message: 'Wybierz istniejące pytanie.', groups: ['crud'])]
    public ?Question $question = null;

    #[Assert\NotBlank(message: 'Treść odpowiedzi jest wymagana.')]
    #[Assert\Length(max: 255, maxMessage: 'Treść odpowiedzi może mieć maksymalnie {{ limit }} znaków.')]
    public ?string $answerName = '';

    #[Assert\NotNull(message: 'Podaj pozycję odpowiedzi.')]
    public ?int $position = 0;

    #[Assert\NotNull(message: 'Wybierz poprawny typ akcji odpowiedzi.')]
    public ?AnswerActionType $answerActionType = AnswerActionType::NO_ACTION;

    public ?Question $nextQuestion = null;

    public ?string $message = null;

    public static function fromEntity(Answer $answer): self
    {
        $dto = new self();
        $dto->question = $answer->getQuestion();
        $dto->answerName = $answer->getAnswerName();
        $dto->position = $answer->getPosition();
        $dto->answerActionType = $answer->getAnswerActionType();
        $dto->nextQuestion = $answer->getNextQuestion();
        $dto->message = $answer->getMessage();

        return $dto;
    }
}
