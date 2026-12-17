<?php

declare(strict_types=1);

namespace App\Form\Dto;

use App\Entity\Survey;
use Symfony\Component\Validator\Constraints as Assert;

final class MigrationRequestData
{
    #[Assert\NotNull(message: 'Podaj poprawną datę końca obecnie obowiązującego APK.')]
    public ?\DateTimeImmutable $previousExpiredAt = null;

    #[Assert\NotNull(message: 'Podaj poprawną datę rozpoczęcia nowego APK.')]
    public ?\DateTimeImmutable $newStartedAt = null;

    #[Assert\NotNull(message: 'Podaj poprawną datę wygaśnięcia nowego APK.')]
    #[Assert\GreaterThan(propertyPath: 'newStartedAt', message: 'Data wygaśnięcia nowego APK musi być późniejsza niż data rozpoczęcia.')]
    public ?\DateTimeImmutable $newExpiredAt = null;

    #[Assert\Length(max: 255, maxMessage: 'Opis migracji może mieć maksymalnie {{ limit }} znaków.')]
    public ?string $description = null;

    public static function createDefault(Survey $survey, ?\DateTimeImmutable $now = null): self
    {
        $now ??= new \DateTimeImmutable();
        $dto = new self();
        $dto->previousExpiredAt = $now;
        $dto->newStartedAt = $now->modify('+1 second');
        $dto->newExpiredAt = new \DateTimeImmutable('2099-12-31 23:59:59');
        $dto->description = \sprintf(
            'Nowa wersja APK dla taryfy %d (%s)',
            $survey->getTariffId(),
            $survey->getSourceType()->label(),
        );

        return $dto;
    }
}
