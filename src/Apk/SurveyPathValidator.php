<?php

declare(strict_types=1);

namespace App\Apk;

use App\Entity\Answer;
use App\Entity\AnswerSequenceFunction;
use App\Entity\Question;
use App\Entity\Survey;
use App\Enum\AnswerActionType;
use App\Enum\SourceType;

/**
 * Mirrors QuestionnaireComponent finish-button unlock rules (requiredAnswersSelected = true)
 * from apk-manager-front and ensures at least one reachable path unlocks the submit button.
 */
final readonly class SurveyPathValidator
{
    private const array DIRECT_FIRST_QUESTION_HIDDEN_TARIFFS = [16, 40, 43, 44, 46];
    private const array DIRECT_SECOND_QUESTION_HIDDEN_TARIFFS = [46];
    private const string DIRECT_FIRST_AUTO_ANSWER = 'NIE';
    private const string DIRECT_SECOND_AUTO_ANSWER = 'TAK';
    private const int MAX_EXPLORED_STATES = 5000;

    public function validate(Survey $survey): SurveyValidationResult
    {
        $questions = $this->sortQuestions($survey);
        if ([] === $questions) {
            return new SurveyValidationResult(
                valid: false,
                errors: ['Ankieta nie zawiera żadnych pytań — żaden scenariusz nie odblokuje przycisku kończącego.'],
            );
        }

        /** @var array<string, Question> $questionsByUuid */
        $questionsByUuid = [];
        foreach ($questions as $question) {
            $questionsByUuid[$question->getUuid()] = $question;
        }

        $currentQuestion = $questions[0];
        /** @var array<string, true> $visitedQuestionUuids */
        $visitedQuestionUuids = [$currentQuestion->getUuid() => true];
        /** @var array<string, true> $selectedAnswerUuids */
        $selectedAnswerUuids = [];
        /** @var list<array{questionPosition: int, answerName: string, auto: bool}> $pathSteps */
        $pathSteps = [];

        $isDirect = \in_array($survey->getSourceType(), [SourceType::DIRECT, SourceType::DIRECT_RESIGNATION], true);

        if ($isDirect && \in_array($survey->getTariffId(), self::DIRECT_FIRST_QUESTION_HIDDEN_TARIFFS, true)) {
            $step = $this->advanceDirectAutoQuestion(
                question: $currentQuestion,
                expectedAnswerName: self::DIRECT_FIRST_AUTO_ANSWER,
                questionsByUuid: $questionsByUuid,
                visitedQuestionUuids: $visitedQuestionUuids,
                selectedAnswerUuids: $selectedAnswerUuids,
                pathSteps: $pathSteps,
                survey: $survey,
                ordinalLabel: 'pierwsze',
            );
            if (\is_string($step)) {
                return new SurveyValidationResult(valid: false, errors: [$step]);
            }
            $currentQuestion = $step;
        }

        if ($isDirect && \in_array($survey->getTariffId(), self::DIRECT_SECOND_QUESTION_HIDDEN_TARIFFS, true)) {
            $step = $this->advanceDirectAutoQuestion(
                question: $currentQuestion,
                expectedAnswerName: self::DIRECT_SECOND_AUTO_ANSWER,
                questionsByUuid: $questionsByUuid,
                visitedQuestionUuids: $visitedQuestionUuids,
                selectedAnswerUuids: $selectedAnswerUuids,
                pathSteps: $pathSteps,
                survey: $survey,
                ordinalLabel: 'drugie',
            );
            if (\is_string($step)) {
                return new SurveyValidationResult(valid: false, errors: [$step]);
            }
            $currentQuestion = $step;
        }

        $activeSequenceFunctions = $this->extractActiveSequenceFunctions($survey);
        $diagnostics = [
            'explored' => 0,
            'emptyQuestions' => [],
            'cycles' => [],
            'breakBySequence' => 0,
            'breakByAnswer' => 0,
        ];

        $completingPath = $this->findCompletingPath(
            question: $currentQuestion,
            questionsByUuid: $questionsByUuid,
            activeSequenceFunctions: $activeSequenceFunctions,
            visitedQuestionUuids: $visitedQuestionUuids,
            selectedAnswerUuids: $selectedAnswerUuids,
            pathSteps: $pathSteps,
            diagnostics: $diagnostics,
        );

        if (null !== $completingPath) {
            return new SurveyValidationResult(
                valid: true,
                sampleCompletingPath: $completingPath,
            );
        }

        $errors = [
            'Nie można zapisać APK: żadna osiągalna ścieżka w ankiecie nie odblokowuje przycisku kończącego.',
        ];

        if ([] !== $diagnostics['emptyQuestions']) {
            $positions = array_keys($diagnostics['emptyQuestions']);
            sort($positions);
            $errors[] = \sprintf(
                'Pytania bez żadnych odpowiedzi na ścieżce: %s.',
                implode(', ', array_map(static fn (int $p): string => '#'.$p, $positions)),
            );
        }

        if ([] !== $diagnostics['cycles']) {
            $errors[] = \sprintf(
                'Wykryto pętle w przejściach między pytaniami: %s.',
                implode(', ', array_slice(array_keys($diagnostics['cycles']), 0, 5)),
            );
        }

        if ($diagnostics['breakBySequence'] > 0 || $diagnostics['breakByAnswer'] > 0) {
            $errors[] = 'Wszystkie pozostałe gałęzie zostały zablokowane przez akcję BREAK_SURVEY (na odpowiedzi lub w funkcji sekwencji).';
        }

        return new SurveyValidationResult(valid: false, errors: $errors);
    }

    /**
     * @param array<string, Question>                                            $questionsByUuid
     * @param array<string, true>                                                $visitedQuestionUuids
     * @param array<string, true>                                                $selectedAnswerUuids
     * @param list<array{questionPosition: int, answerName: string, auto: bool}> $pathSteps
     */
    private function advanceDirectAutoQuestion(
        Question $question,
        string $expectedAnswerName,
        array $questionsByUuid,
        array &$visitedQuestionUuids,
        array &$selectedAnswerUuids,
        array &$pathSteps,
        Survey $survey,
        string $ordinalLabel,
    ): Question|string {
        $matchedAnswer = null;
        foreach ($this->sortAnswers($question) as $answer) {
            if ($answer->getAnswerName() === $expectedAnswerName) {
                $matchedAnswer = $answer;
                break;
            }
        }

        if (null === $matchedAnswer) {
            return \sprintf(
                'Nie można zapisać APK: dla taryfy %d (%s) %s pytanie (#%d) jest ukryte w widgecie i wymaga odpowiedzi "%s", aby przejść dalej.',
                $survey->getTariffId(),
                $survey->getSourceType()->label(),
                $ordinalLabel,
                $question->getPosition(),
                $expectedAnswerName,
            );
        }

        $selectedAnswerUuids[$matchedAnswer->getUuid()] = true;
        $pathSteps[] = [
            'questionPosition' => $question->getPosition(),
            'answerName' => $matchedAnswer->getAnswerName(),
            'auto' => true,
        ];

        $nextQuestion = $matchedAnswer->getNextQuestion();
        if (null === $nextQuestion || !isset($questionsByUuid[$nextQuestion->getUuid()])) {
            return \sprintf(
                'Nie można zapisać APK: dla taryfy %d (%s) odpowiedź "%s" w ukrytym pytaniu #%d musi prowadzić do kolejnego pytania (next_question_uuid).',
                $survey->getTariffId(),
                $survey->getSourceType()->label(),
                $expectedAnswerName,
                $question->getPosition(),
            );
        }

        if (isset($visitedQuestionUuids[$nextQuestion->getUuid()])) {
            return \sprintf(
                'Nie można zapisać APK: wykryto pętlę z ukrytego pytania #%d do pytania #%d.',
                $question->getPosition(),
                $nextQuestion->getPosition(),
            );
        }

        $resolvedNext = $questionsByUuid[$nextQuestion->getUuid()];
        $visitedQuestionUuids[$resolvedNext->getUuid()] = true;

        return $resolvedNext;
    }

    /**
     * @param array<string, Question>                                            $questionsByUuid
     * @param list<array{function: AnswerSequenceFunction, answerUuids: list<string>}> $activeSequenceFunctions
     * @param array<string, true>                                                $visitedQuestionUuids
     * @param array<string, true>                                                $selectedAnswerUuids
     * @param list<array{questionPosition: int, answerName: string, auto: bool}> $pathSteps
     * @param array{explored: int, emptyQuestions: array<int, true>, cycles: array<string, true>, breakBySequence: int, breakByAnswer: int} $diagnostics
     *
     * @return list<array{questionPosition: int, answerName: string, auto: bool}>|null
     */
    private function findCompletingPath(
        Question $question,
        array $questionsByUuid,
        array $activeSequenceFunctions,
        array $visitedQuestionUuids,
        array $selectedAnswerUuids,
        array $pathSteps,
        array &$diagnostics,
    ): ?array {
        if ($diagnostics['explored'] >= self::MAX_EXPLORED_STATES) {
            return null;
        }
        ++$diagnostics['explored'];

        $answers = $this->sortAnswers($question);
        if ([] === $answers) {
            $diagnostics['emptyQuestions'][$question->getPosition()] = true;

            return null;
        }

        foreach ($answers as $answer) {
            $nextSelected = $selectedAnswerUuids;
            $nextSelected[$answer->getUuid()] = true;

            $nextSteps = $pathSteps;
            $nextSteps[] = [
                'questionPosition' => $question->getPosition(),
                'answerName' => $answer->getAnswerName(),
                'auto' => false,
            ];

            $matchedFunction = $this->matchSequenceFunction($activeSequenceFunctions, $nextSelected);
            if (null !== $matchedFunction) {
                if (AnswerActionType::BREAK_SURVEY === $matchedFunction->getAnswerActionType()) {
                    ++$diagnostics['breakBySequence'];
                    continue;
                }

                return $nextSteps;
            }

            if (AnswerActionType::BREAK_SURVEY === $answer->getAnswerActionType()) {
                ++$diagnostics['breakByAnswer'];
                continue;
            }

            $nextQuestion = $answer->getNextQuestion();
            if (null === $nextQuestion || !isset($questionsByUuid[$nextQuestion->getUuid()])) {
                return $nextSteps;
            }

            if (isset($visitedQuestionUuids[$nextQuestion->getUuid()])) {
                $cycleLabel = \sprintf('#%d -> #%d', $question->getPosition(), $nextQuestion->getPosition());
                $diagnostics['cycles'][$cycleLabel] = true;
                continue;
            }

            $nextVisited = $visitedQuestionUuids;
            $nextVisited[$nextQuestion->getUuid()] = true;

            $found = $this->findCompletingPath(
                question: $questionsByUuid[$nextQuestion->getUuid()],
                questionsByUuid: $questionsByUuid,
                activeSequenceFunctions: $activeSequenceFunctions,
                visitedQuestionUuids: $nextVisited,
                selectedAnswerUuids: $nextSelected,
                pathSteps: $nextSteps,
                diagnostics: $diagnostics,
            );

            if (null !== $found) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @return list<Question>
     */
    private function sortQuestions(Survey $survey): array
    {
        $indexed = [];
        $order = 0;
        foreach ($survey->getQuestions() as $question) {
            $indexed[] = ['order' => $order++, 'question' => $question];
        }

        usort(
            $indexed,
            static fn (array $a, array $b): int => $a['question']->getPosition() <=> $b['question']->getPosition()
                ?: $a['order'] <=> $b['order'],
        );

        return array_map(static fn (array $item): Question => $item['question'], $indexed);
    }

    /**
     * @return list<Answer>
     */
    private function sortAnswers(Question $question): array
    {
        $indexed = [];
        $order = 0;
        foreach ($question->getAnswers() as $answer) {
            $indexed[] = ['order' => $order++, 'answer' => $answer];
        }

        usort(
            $indexed,
            static fn (array $a, array $b): int => $a['answer']->getPosition() <=> $b['answer']->getPosition()
                ?: $a['order'] <=> $b['order'],
        );

        return array_map(static fn (array $item): Answer => $item['answer'], $indexed);
    }

    /**
     * @return list<array{function: AnswerSequenceFunction, answerUuids: list<string>}>
     */
    private function extractActiveSequenceFunctions(Survey $survey): array
    {
        $result = [];
        foreach ($survey->getAnswerSequenceFunctions() as $function) {
            $answerUuids = [];
            foreach ($function->getAnswerSequences() as $sequence) {
                $answerUuids[] = $sequence->getAnswer()->getUuid();
            }

            if ([] === $answerUuids) {
                continue;
            }

            $result[] = [
                'function' => $function,
                'answerUuids' => $answerUuids,
            ];
        }

        return $result;
    }

    /**
     * @param list<array{function: AnswerSequenceFunction, answerUuids: list<string>}> $activeSequenceFunctions
     * @param array<string, true>                                                      $selectedAnswerUuids
     */
    private function matchSequenceFunction(array $activeSequenceFunctions, array $selectedAnswerUuids): ?AnswerSequenceFunction
    {
        foreach ($activeSequenceFunctions as $entry) {
            $allMatched = true;
            foreach ($entry['answerUuids'] as $requiredUuid) {
                if (!isset($selectedAnswerUuids[$requiredUuid])) {
                    $allMatched = false;
                    break;
                }
            }

            if ($allMatched) {
                return $entry['function'];
            }
        }

        return null;
    }
}
