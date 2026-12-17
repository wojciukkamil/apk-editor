<?php

declare(strict_types=1);

namespace App\Entity;

use App\Apk\UuidGenerator;
use App\Repository\ResponseRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ResponseRepository::class)]
#[ORM\Table(name: 'response')]
class Response
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $uuid;

    #[ORM\ManyToOne(inversedBy: 'responses')]
    #[ORM\JoinColumn(name: 'answer_uuid', referencedColumnName: 'uuid', nullable: false)]
    private Answer $answer;

    #[ORM\ManyToOne(inversedBy: 'responses')]
    #[ORM\JoinColumn(name: 'apk_uuid', referencedColumnName: 'uuid', nullable: false)]
    private Apk $apk;

    public function __construct()
    {
        $this->uuid = UuidGenerator::v7();
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function setUuid(string $uuid): static
    {
        $this->uuid = $uuid;

        return $this;
    }

    public function getAnswer(): Answer
    {
        return $this->answer;
    }

    public function setAnswer(Answer $answer): static
    {
        $this->answer = $answer;

        return $this;
    }

    public function getApk(): Apk
    {
        return $this->apk;
    }

    public function setApk(Apk $apk): static
    {
        $this->apk = $apk;

        return $this;
    }
}
