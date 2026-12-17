<?php

declare(strict_types=1);

namespace App\Entity;

use App\Apk\UuidGenerator;
use App\Enum\AnswerActionType;
use App\Repository\AnswerRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: AnswerRepository::class)]
#[ORM\Table(name: 'answer')]
class Answer
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $uuid;

    #[ORM\ManyToOne(inversedBy: 'answers')]
    #[ORM\JoinColumn(name: 'question_uuid', referencedColumnName: 'uuid', nullable: false)]
    private Question $question;

    #[ORM\ManyToOne(targetEntity: Question::class)]
    #[ORM\JoinColumn(name: 'next_question_uuid', referencedColumnName: 'uuid', nullable: true)]
    private ?Question $nextQuestion = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Treść odpowiedzi jest wymagana.')]
    #[Assert\Length(max: 255, maxMessage: 'Treść odpowiedzi może mieć maksymalnie {{ limit }} znaków.')]
    private string $answerName = '';

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column(enumType: AnswerActionType::class)]
    private AnswerActionType $answerActionType = AnswerActionType::NO_ACTION;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $message = null;

    /** @var Collection<int, Response> */
    #[ORM\OneToMany(targetEntity: Response::class, mappedBy: 'answer')]
    private Collection $responses;

    public function __construct()
    {
        $this->uuid = UuidGenerator::v7();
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

    public function getQuestion(): Question
    {
        return $this->question;
    }

    public function setQuestion(Question $question): static
    {
        $this->question = $question;

        return $this;
    }

    public function getNextQuestion(): ?Question
    {
        return $this->nextQuestion;
    }

    public function setNextQuestion(?Question $nextQuestion): static
    {
        $this->nextQuestion = $nextQuestion;

        return $this;
    }

    public function getAnswerName(): string
    {
        return $this->answerName;
    }

    public function setAnswerName(string $answerName): static
    {
        $this->answerName = $answerName;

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

    public function getAnswerActionType(): AnswerActionType
    {
        return $this->answerActionType;
    }

    public function setAnswerActionType(AnswerActionType $answerActionType): static
    {
        $this->answerActionType = $answerActionType;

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

    /** @return Collection<int, Response> */
    public function getResponses(): Collection
    {
        return $this->responses;
    }
}
