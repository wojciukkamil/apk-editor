<?php

declare(strict_types=1);

namespace App\Form\Dto;

use App\Entity\Apk;
use Symfony\Component\Validator\Constraints as Assert;

final class ApkData
{
    #[Assert\NotNull(message: 'Podaj poprawną datę utworzenia (created_at).')]
    public ?\DateTimeImmutable $createdAt = null;

    public static function fromEntity(Apk $apk): self
    {
        $dto = new self();
        $dto->createdAt = $apk->getCreatedAt();

        return $dto;
    }
}
