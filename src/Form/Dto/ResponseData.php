<?php

declare(strict_types=1);

namespace App\Form\Dto;

use App\Entity\Answer;
use App\Entity\Apk;
use App\Entity\Response;
use Symfony\Component\Validator\Constraints as Assert;

final class ResponseData
{
    #[Assert\NotNull(message: 'Wybierz istniejący rekord APK.')]
    public ?Apk $apk = null;

    #[Assert\NotNull(message: 'Wybierz istniejącą odpowiedź.')]
    public ?Answer $answer = null;

    public static function fromEntity(Response $response): self
    {
        $dto = new self();
        $dto->apk = $response->getApk();
        $dto->answer = $response->getAnswer();

        return $dto;
    }
}
