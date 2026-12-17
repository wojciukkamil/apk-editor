<?php

declare(strict_types=1);

namespace App\Entity;

use App\Apk\UuidGenerator;
use App\Enum\AnswerActionType;
use App\Repository\AnswerSequenceFunctionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: AnswerSequenceFunctionRepository::class)]
#[ORM\Table(name: 'answer_sequence_function')]
class AnswerSequenceFunction
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $uuid;

    #[ORM\ManyToOne(inversedBy: 'answerSequenceFunctions')]
    #[ORM\JoinColumn(name: 'survey_uuid', referencedColumnName: 'uuid', nullable: false)]
    private Survey $survey;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'Komunikat może mieć maksymalnie {{ limit }} znaków.')]
    private ?string $message = null;

    #[ORM\Column(enumType: AnswerActionType::class, nullable: true)]
    private ?AnswerActionType $answerActionType = null;

    /** @var Collection<int, AnswerSequence> */
    #[ORM\OneToMany(targetEntity: AnswerSequence::class, mappedBy: 'answerSequenceFunction', cascade: ['persist'], orphanRemoval: true)]
    private Collection $answerSequences;

    public function __construct()
    {
        $this->uuid = UuidGenerator::v7();
        $this->answerSequences = new ArrayCollection();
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

    public function getSurvey(): Survey
    {
        return $this->survey;
    }

    public function setSurvey(Survey $survey): static
    {
        $this->survey = $survey;

        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function getAnswerActionType(): ?AnswerActionType
    {
        return $this->answerActionType;
    }

    public function setAnswerActionType(?AnswerActionType $answerActionType): static
    {
        $this->answerActionType = $answerActionType;

        return $this;
    }

    /** @return Collection<int, AnswerSequence> */
    public function getAnswerSequences(): Collection
    {
        return $this->answerSequences;
    }

    public function addAnswerSequence(AnswerSequence $answerSequence): static
    {
        if (!$this->answerSequences->contains($answerSequence)) {
            $this->answerSequences->add($answerSequence);
            $answerSequence->setAnswerSequenceFunction($this);
        }

        return $this;
    }

    public function removeAnswerSequence(AnswerSequence $answerSequence): static
    {
        $this->answerSequences->removeElement($answerSequence);

        return $this;
    }
}
