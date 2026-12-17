<?php

declare(strict_types=1);

namespace App\Entity;

use App\Apk\UuidGenerator;
use App\Enum\SourceType;
use App\Enum\SurveyStatus;
use App\Repository\SurveyRepository;
use App\Validator\CompletableSurveyPath;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: SurveyRepository::class)]
#[ORM\Table(name: 'survey')]
#[CompletableSurveyPath(groups: ['completable_path'])]
class Survey
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $uuid;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Assert\GreaterThan(propertyPath: 'startedAt', message: 'Data wygaśnięcia musi być późniejsza niż data rozpoczęcia.')]
    private \DateTimeImmutable $expiredAt;

    #[ORM\Column]
    #[Assert\Positive(message: 'Identyfikator taryfy musi być liczbą dodatnią.')]
    private int $tariffId = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(enumType: SurveyStatus::class)]
    private SurveyStatus $status = SurveyStatus::ACTIVE;

    #[ORM\Column(enumType: SourceType::class, options: ['default' => SourceType::SOBOL->value])]
    private SourceType $sourceType = SourceType::SOBOL;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'URL klauzuli RODO może mieć maksymalnie {{ limit }} znaków.')]
    #[Assert\Url(message: 'Podaj poprawny adres URL klauzuli RODO.')]
    private ?string $personalDataProcessingUrl = null;

    /** @var Collection<int, Question> */
    #[ORM\OneToMany(targetEntity: Question::class, mappedBy: 'survey', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $questions;

    /** @var Collection<int, AnswerSequenceFunction> */
    #[ORM\OneToMany(targetEntity: AnswerSequenceFunction::class, mappedBy: 'survey', cascade: ['persist'], orphanRemoval: true)]
    private Collection $answerSequenceFunctions;

    public function __construct()
    {
        $this->uuid = UuidGenerator::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->startedAt = $this->createdAt;
        $this->expiredAt = $this->createdAt->modify('+1 year');
        $this->questions = new ArrayCollection();
        $this->answerSequenceFunctions = new ArrayCollection();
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

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function setStartedAt(\DateTimeImmutable $startedAt): static
    {
        $this->startedAt = $startedAt;

        return $this;
    }

    public function getExpiredAt(): \DateTimeImmutable
    {
        return $this->expiredAt;
    }

    public function setExpiredAt(\DateTimeImmutable $expiredAt): static
    {
        $this->expiredAt = $expiredAt;

        return $this;
    }

    public function getTariffId(): int
    {
        return $this->tariffId;
    }

    public function setTariffId(int $tariffId): static
    {
        $this->tariffId = $tariffId;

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

    public function getStatus(): SurveyStatus
    {
        return $this->status;
    }

    public function setStatus(SurveyStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getSourceType(): SourceType
    {
        return $this->sourceType;
    }

    public function setSourceType(SourceType $sourceType): static
    {
        $this->sourceType = $sourceType;

        return $this;
    }

    public function getPersonalDataProcessingUrl(): ?string
    {
        return $this->personalDataProcessingUrl;
    }

    public function setPersonalDataProcessingUrl(?string $personalDataProcessingUrl): static
    {
        $this->personalDataProcessingUrl = $personalDataProcessingUrl;

        return $this;
    }

    /** @return Collection<int, Question> */
    public function getQuestions(): Collection
    {
        return $this->questions;
    }

    public function addQuestion(Question $question): static
    {
        if (!$this->questions->contains($question)) {
            $this->questions->add($question);
            $question->setSurvey($this);
        }

        return $this;
    }

    public function removeQuestion(Question $question): static
    {
        $this->questions->removeElement($question);

        return $this;
    }

    /** @return Collection<int, AnswerSequenceFunction> */
    public function getAnswerSequenceFunctions(): Collection
    {
        return $this->answerSequenceFunctions;
    }

    public function addAnswerSequenceFunction(AnswerSequenceFunction $answerSequenceFunction): static
    {
        if (!$this->answerSequenceFunctions->contains($answerSequenceFunction)) {
            $this->answerSequenceFunctions->add($answerSequenceFunction);
            $answerSequenceFunction->setSurvey($this);
        }

        return $this;
    }

    public function removeAnswerSequenceFunction(AnswerSequenceFunction $answerSequenceFunction): static
    {
        $this->answerSequenceFunctions->removeElement($answerSequenceFunction);

        return $this;
    }
}
