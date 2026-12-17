<?php

declare(strict_types=1);

namespace App\Apk;

use App\Entity\Answer;
use App\Entity\AnswerSequence;
use App\Entity\AnswerSequenceFunction;
use App\Entity\Question;
use App\Entity\Survey;
use App\Enum\SurveyStatus;

final readonly class SurveyVersionCloner
{
    /**
     * Clones the entire survey tree with fresh UUIDs and deactivates the previous survey version.
     * Callers must persist the returned survey and flush the EntityManager.
     */
    public function createNewVersion(Survey $original, ?\DateTimeImmutable $now = null): SurveyCloneResult
    {
        $now ??= new \DateTimeImmutable();
        $result = $this->cloneSurvey($original, $now);
        $this->deactivateOriginal($original, $now);

        return $result;
    }

    /**
     * Clones the entire survey tree with fresh UUIDs without modifying the original survey.
     * Useful when callers need to validate the resulting tree before deactivating the original.
     */
    public function cloneSurvey(Survey $original, ?\DateTimeImmutable $now = null): SurveyCloneResult
    {
        $now ??= new \DateTimeImmutable();
        $originalExpiredAt = $original->getExpiredAt();

        $clone = (new Survey())
            ->setCreatedAt($now)
            ->setStartedAt($original->getStartedAt())
            ->setExpiredAt($originalExpiredAt > $now ? $originalExpiredAt : $now->modify('+1 year'))
            ->setTariffId($original->getTariffId())
            ->setStatus(SurveyStatus::ACTIVE)
            ->setSourceType($original->getSourceType())
            ->setPersonalDataProcessingUrl($original->getPersonalDataProcessingUrl());

        /** @var array<string, Question> $questionMap */
        $questionMap = [];
        foreach ($original->getQuestions() as $oldQuestion) {
            $newQuestion = (new Question())
                ->setQuestionName($oldQuestion->getQuestionName())
                ->setQuestionType($oldQuestion->getQuestionType())
                ->setPosition($oldQuestion->getPosition());
            $clone->addQuestion($newQuestion);
            $questionMap[$oldQuestion->getUuid()] = $newQuestion;
        }

        /** @var array<string, Answer> $answerMap */
        $answerMap = [];
        foreach ($original->getQuestions() as $oldQuestion) {
            $newQuestion = $questionMap[$oldQuestion->getUuid()];
            foreach ($oldQuestion->getAnswers() as $oldAnswer) {
                $oldNextQuestion = $oldAnswer->getNextQuestion();
                $newNextQuestion = null !== $oldNextQuestion
                    ? ($questionMap[$oldNextQuestion->getUuid()] ?? $oldNextQuestion)
                    : null;

                $newAnswer = (new Answer())
                    ->setAnswerName($oldAnswer->getAnswerName())
                    ->setPosition($oldAnswer->getPosition())
                    ->setAnswerActionType($oldAnswer->getAnswerActionType())
                    ->setNextQuestion($newNextQuestion)
                    ->setMessage($oldAnswer->getMessage());
                $newQuestion->addAnswer($newAnswer);
                $answerMap[$oldAnswer->getUuid()] = $newAnswer;
            }
        }

        /** @var array<string, AnswerSequenceFunction> $sequenceFunctionMap */
        $sequenceFunctionMap = [];
        /** @var array<string, AnswerSequence> $sequenceMap */
        $sequenceMap = [];
        foreach ($original->getAnswerSequenceFunctions() as $oldFunction) {
            $newFunction = (new AnswerSequenceFunction())
                ->setMessage($oldFunction->getMessage())
                ->setAnswerActionType($oldFunction->getAnswerActionType());
            $clone->addAnswerSequenceFunction($newFunction);
            $sequenceFunctionMap[$oldFunction->getUuid()] = $newFunction;

            foreach ($oldFunction->getAnswerSequences() as $oldSequence) {
                $oldAnswer = $oldSequence->getAnswer();
                $newAnswer = $answerMap[$oldAnswer->getUuid()] ?? $oldAnswer;

                $newSequence = (new AnswerSequence())
                    ->setAnswer($newAnswer);
                $newFunction->addAnswerSequence($newSequence);
                $sequenceMap[$oldSequence->getUuid()] = $newSequence;
            }
        }

        return new SurveyCloneResult(
            survey: $clone,
            questionMap: $questionMap,
            answerMap: $answerMap,
            sequenceFunctionMap: $sequenceFunctionMap,
            sequenceMap: $sequenceMap,
        );
    }

    public function deactivateOriginal(Survey $original, ?\DateTimeImmutable $now = null): void
    {
        $original
            ->setStatus(SurveyStatus::INACTIVE)
            ->setExpiredAt($now ?? new \DateTimeImmutable());
    }
}
