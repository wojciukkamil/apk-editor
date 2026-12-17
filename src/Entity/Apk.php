<?php

declare(strict_types=1);

namespace App\Entity;

use App\Apk\UuidGenerator;
use App\Repository\ApkRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ApkRepository::class)]
#[ORM\Table(name: 'apk')]
#[ORM\Index(name: 'created_at_index', fields: ['createdAt'])]
class Apk
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $uuid;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Response> */
    #[ORM\OneToMany(targetEntity: Response::class, mappedBy: 'apk', cascade: ['persist'], orphanRemoval: true)]
    private Collection $responses;

    public function __construct()
    {
        $this->uuid = UuidGenerator::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->responses = new ArrayCollection();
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

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    /** @return Collection<int, Response> */
    public function getResponses(): Collection
    {
        return $this->responses;
    }

    public function addResponse(Response $response): static
    {
        if (!$this->responses->contains($response)) {
            $this->responses->add($response);
            $response->setApk($this);
        }

        return $this;
    }

    public function removeResponse(Response $response): static
    {
        $this->responses->removeElement($response);

        return $this;
    }
}
