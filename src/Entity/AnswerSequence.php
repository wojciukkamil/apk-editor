<?php

declare(strict_types=1);

namespace App\Entity;

use App\Apk\UuidGenerator;
use App\Repository\AnswerSequenceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AnswerSequenceRepository::class)]
#[ORM\Table(name: 'answer_sequence')]
class AnswerSequence
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $uuid;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'answer_uuid', referencedColumnName: 'uuid', nullable: false)]
    private Answer $answer;

    #[ORM\ManyToOne(inversedBy: 'answerSequences')]
    #[ORM\JoinColumn(name: 'answer_sequence_function_uuid', referencedColumnName: 'uuid', nullable: false)]
    private AnswerSequenceFunction $answerSequenceFunction;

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

    public function getAnswerSequenceFunction(): AnswerSequenceFunction
    {
        return $this->answerSequenceFunction;
    }

    public function setAnswerSequenceFunction(AnswerSequenceFunction $answerSequenceFunction): static
    {
        $this->answerSequenceFunction = $answerSequenceFunction;

        return $this;
    }
}
