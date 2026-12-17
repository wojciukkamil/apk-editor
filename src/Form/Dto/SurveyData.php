<?php

declare(strict_types=1);

namespace App\Form\Dto;

use App\Entity\Survey;
use App\Enum\SourceType;
use App\Enum\SurveyStatus;
use Symfony\Component\Validator\Constraints as Assert;

final class SurveyData
{
    #[Assert\NotNull(message: 'Podaj identyfikator taryfy.', groups: ['crud'])]
    #[Assert\Positive(message: 'Podaj poprawny identyfikator taryfy.', groups: ['crud'])]
    public ?int $tariffId = null;

    #[Assert\NotNull(message: 'Wybierz poprawny typ źródła (source_type).', groups: ['crud'])]
    public ?SourceType $sourceType = SourceType::SOBOL;

    #[Assert\NotNull(message: 'Wybierz poprawny status ankiety.')]
    public ?SurveyStatus $status = SurveyStatus::ACTIVE;

    #[Assert\NotNull(message: 'Podaj poprawną datę rozpoczęcia (started_at).')]
    public ?\DateTimeImmutable $startedAt = null;

    #[Assert\NotNull(message: 'Podaj poprawną datę wygaśnięcia (expired_at).')]
    #[Assert\GreaterThan(propertyPath: 'startedAt', message: 'Data wygaśnięcia musi być późniejsza niż data rozpoczęcia.')]
    public ?\DateTimeImmutable $expiredAt = null;

    #[Assert\Length(max: 255, maxMessage: 'URL klauzuli RODO może mieć maksymalnie {{ limit }} znaków.')]
    #[Assert\Url(message: 'Podaj poprawny adres URL klauzuli RODO.')]
    public ?string $personalDataProcessingUrl = null;

    public static function fromEntity(Survey $survey): self
    {
        $dto = new self();
        $dto->tariffId = $survey->getTariffId() > 0 ? $survey->getTariffId() : null;
        $dto->sourceType = $survey->getSourceType();
        $dto->status = $survey->getStatus();
        $dto->startedAt = $survey->getStartedAt();
        $dto->expiredAt = $survey->getExpiredAt();
        $dto->personalDataProcessingUrl = $survey->getPersonalDataProcessingUrl();

        return $dto;
    }

    public static function createDefault(?\DateTimeImmutable $now = null): self
    {
        $now ??= new \DateTimeImmutable();
        $dto = new self();
        $dto->status = SurveyStatus::ACTIVE;
        $dto->sourceType = SourceType::SOBOL;
        $dto->startedAt = $now;
        $dto->expiredAt = $now->modify('+1 year');

        return $dto;
    }
}
