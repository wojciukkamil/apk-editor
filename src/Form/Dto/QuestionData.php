<?php

declare(strict_types=1);

namespace App\Form\Dto;

use App\Entity\Question;
use App\Entity\Survey;
use App\Enum\QuestionType;
use Symfony\Component\Validator\Constraints as Assert;

final class QuestionData
{
    #[Assert\NotNull(message: 'Wybierz istniejącą ankietę.', groups: ['crud'])]
    public ?Survey $survey = null;

    #[Assert\NotBlank(message: 'Treść pytania jest wymagana.')]
    public ?string $questionName = '';

    #[Assert\NotNull(message: 'Wybierz poprawny typ pytania.')]
    public ?QuestionType $questionType = QuestionType::SINGLE_CHOICE_QUESTION;

    #[Assert\NotNull(message: 'Podaj pozycję pytania.')]
    public ?int $position = 0;

    public static function fromEntity(Question $question): self
    {
        $dto = new self();
        $dto->survey = $question->getSurvey();
        $dto->questionName = $question->getQuestionName();
        $dto->questionType = $question->getQuestionType();
        $dto->position = $question->getPosition();

        return $dto;
    }
}
