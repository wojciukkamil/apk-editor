<?php

declare(strict_types=1);

namespace App\Apk;

use App\Entity\Answer;
use App\Entity\AnswerSequence;
use App\Entity\AnswerSequenceFunction;
use App\Entity\Question;
use App\Entity\Survey;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class SurveyCloneResult
{
    /**
     * @param array<string, Question>               $questionMap
     * @param array<string, Answer>                 $answerMap
     * @param array<string, AnswerSequenceFunction> $sequenceFunctionMap
     * @param array<string, AnswerSequence>         $sequenceMap
     */
    public function __construct(
        public Survey $survey,
        public array $questionMap,
        public array $answerMap,
        public array $sequenceFunctionMap,
        public array $sequenceMap,
    ) {
    }
}
