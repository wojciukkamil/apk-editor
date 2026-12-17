<?php

declare(strict_types=1);

namespace App\Entity;

use App\Apk\UuidGenerator;
use App\Enum\QuestionType;
use App\Repository\QuestionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: QuestionRepository::class)]
#[ORM\Table(name: 'question')]
class Question
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $uuid;

    #[ORM\ManyToOne(inversedBy: 'questions')]
    #[ORM\JoinColumn(name: 'survey_uuid', referencedColumnName: 'uuid', nullable: false)]
    private Survey $survey;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Treść pytania jest wymagana.')]
    private string $questionName = '';

    #[ORM\Column(enumType: QuestionType::class)]
    private QuestionType $questionType = QuestionType::SINGLE_CHOICE_QUESTION;

    #[ORM\Column]
    private int $position = 0;

    /** @var Collection<int, Answer> */
    #[ORM\OneToMany(targetEntity: Answer::class, mappedBy: 'question', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $answers;

    public function __construct()
    {
        $this->uuid = UuidGenerator::v7();
        $this->answers = new ArrayCollection();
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

    public function getQuestionName(): string
    {
        return $this->questionName;
    }

    public function setQuestionName(string $questionName): static
    {
        $this->questionName = $questionName;

        return $this;
    }

    public function getQuestionType(): QuestionType
    {
        return $this->questionType;
    }

    public function setQuestionType(QuestionType $questionType): static
    {
        $this->questionType = $questionType;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    /** @return Collection<int, Answer> */
    public function getAnswers(): Collection
    {
        return $this->answers;
    }

    public function addAnswer(Answer $answer): static
    {
        if (!$this->answers->contains($answer)) {
            $this->answers->add($answer);
            $answer->setQuestion($this);
        }

        return $this;
    }

    public function removeAnswer(Answer $answer): static
    {
        $this->answers->removeElement($answer);

        return $this;
    }
}
