<?php

declare(strict_types=1);

namespace App\Apk;

use App\Entity\Survey;
use App\Enum\SurveyStatus;

final readonly class SurveyMigrationGenerator
{
    /**
     * @return array{filename: string, className: string, code: string, sqlFilename: string, sqlCode: string}
     */
    public function generate(
        Survey $survey,
        \DateTimeImmutable $previousExpiredAt,
        \DateTimeImmutable $newStartedAt,
        \DateTimeImmutable $newExpiredAt,
        ?string $description = null,
        ?\DateTimeImmutable $now = null,
    ): array {
        $now ??= new \DateTimeImmutable();
        $className = 'Version'.$now->format('YmdHis');
        $filename = $className.'.php';
        $sqlFilename = \sprintf(
            '%s_tariff_%d_%s.sql',
            $className,
            $survey->getTariffId(),
            $survey->getSourceType()->name,
        );
        $resolvedDescription = null !== $description && '' !== trim($description)
            ? trim($description)
            : \sprintf('Nowa wersja APK dla taryfy %d (%s)', $survey->getTariffId(), $survey->getSourceType()->name);

        $newSurveyUuid = UuidGenerator::v7();

        /** @var array<string, string> $questionUuidMap */
        $questionUuidMap = [];
        foreach ($survey->getQuestions() as $question) {
            $questionUuidMap[$question->getUuid()] = UuidGenerator::v7();
        }

        /** @var array<string, string> $answerUuidMap */
        $answerUuidMap = [];
        foreach ($survey->getQuestions() as $question) {
            foreach ($question->getAnswers() as $answer) {
                $answerUuidMap[$answer->getUuid()] = UuidGenerator::v7();
            }
        }

        $previousExpiredAtSql = $previousExpiredAt->format('Y-m-d H:i:s');
        $newStartedAtSql = $newStartedAt->format('Y-m-d H:i:s');
        $newExpiredAtSql = $newExpiredAt->format('Y-m-d H:i:s');
        $createdAtSql = $now->format('Y-m-d H:i:s');

        $upStatements = [];
        $sqlSections = [];

        // 1. Zamknięcie obecnie obowiązującego APK dla danej taryfy i source_type
        $closeOldSql = <<<'SQL'
        UPDATE survey
        SET expired_at = :previousExpiredAt
        WHERE tariff_id = :tariffId
          AND source_type = :sourceType
          AND status = :status
          AND started_at <= :startedBefore
          AND expired_at > :expiredAfter
        SQL;
        $closeOldParams = [
            'previousExpiredAt' => $previousExpiredAtSql,
            'tariffId' => $survey->getTariffId(),
            'sourceType' => $survey->getSourceType()->value,
            'status' => SurveyStatus::ACTIVE->value,
            'startedBefore' => $previousExpiredAtSql,
            'expiredAfter' => $previousExpiredAtSql,
        ];
        $upStatements[] = $this->formatAddSql($closeOldSql, $closeOldParams);
        $sqlSections[] = "-- 1. Zamknięcie obecnie obowiązującego APK\n".$this->formatRawSql($closeOldSql, $closeOldParams);

        // 2. Dodanie nowej ankiety
        $insertSurveySql = <<<'SQL'
        INSERT INTO survey (
            uuid,
            started_at,
            expired_at,
            tariff_id,
            created_at,
            status,
            source_type,
            personal_data_processing_url
        ) VALUES (
            :uuid,
            :startedAt,
            :expiredAt,
            :tariffId,
            :createdAt,
            :status,
            :sourceType,
            :personalDataProcessingUrl
        )
        SQL;
        $insertSurveyParams = [
            'uuid' => $newSurveyUuid,
            'startedAt' => $newStartedAtSql,
            'expiredAt' => $newExpiredAtSql,
            'tariffId' => $survey->getTariffId(),
            'createdAt' => $createdAtSql,
            'status' => SurveyStatus::ACTIVE->value,
            'sourceType' => $survey->getSourceType()->value,
            'personalDataProcessingUrl' => $survey->getPersonalDataProcessingUrl(),
        ];
        $upStatements[] = $this->formatAddSql($insertSurveySql, $insertSurveyParams);
        $sqlSections[] = "-- 2. Dodanie nowej ankiety\n".$this->formatRawSql($insertSurveySql, $insertSurveyParams);

        // 3. Dodanie pytań
        $insertQuestionSql = <<<'SQL'
        INSERT INTO question (
            uuid,
            survey_uuid,
            question_name,
            question_type,
            "position"
        ) VALUES (
            :uuid,
            :surveyUuid,
            :questionName,
            :questionType,
            :position
        )
        SQL;
        $questionSqlRows = [];
        foreach ($survey->getQuestions() as $question) {
            $params = [
                'uuid' => $questionUuidMap[$question->getUuid()],
                'surveyUuid' => $newSurveyUuid,
                'questionName' => $question->getQuestionName(),
                'questionType' => $question->getQuestionType()->value,
                'position' => $question->getPosition(),
            ];
            $upStatements[] = $this->formatAddSql($insertQuestionSql, $params);
            $questionSqlRows[] = $this->formatRawSql($insertQuestionSql, $params);
        }
        if ([] !== $questionSqlRows) {
            $sqlSections[] = "-- 3. Dodanie pytań\n".implode("\n\n", $questionSqlRows);
        }

        // 4. Dodanie odpowiedzi (wszystkie pytania są już w bazie, więc next_question_uuid jest poprawne)
        $insertAnswerSql = <<<'SQL'
        INSERT INTO answer (
            uuid,
            question_uuid,
            answer_name,
            "position",
            answer_action_type,
            next_question_uuid,
            message
        ) VALUES (
            :uuid,
            :questionUuid,
            :answerName,
            :position,
            :answerActionType,
            :nextQuestionUuid,
            :message
        )
        SQL;
        $answerSqlRows = [];
        foreach ($survey->getQuestions() as $question) {
            $mappedQuestionUuid = $questionUuidMap[$question->getUuid()];
            foreach ($question->getAnswers() as $answer) {
                $oldNextQuestion = $answer->getNextQuestion();
                $mappedNextQuestionUuid = null !== $oldNextQuestion
                    ? ($questionUuidMap[$oldNextQuestion->getUuid()] ?? null)
                    : null;

                $params = [
                    'uuid' => $answerUuidMap[$answer->getUuid()],
                    'questionUuid' => $mappedQuestionUuid,
                    'answerName' => $answer->getAnswerName(),
                    'position' => $answer->getPosition(),
                    'answerActionType' => $answer->getAnswerActionType()->value,
                    'nextQuestionUuid' => $mappedNextQuestionUuid,
                    'message' => $answer->getMessage(),
                ];
                $upStatements[] = $this->formatAddSql($insertAnswerSql, $params);
                $answerSqlRows[] = $this->formatRawSql($insertAnswerSql, $params);
            }
        }
        if ([] !== $answerSqlRows) {
            $sqlSections[] = "-- 4. Dodanie odpowiedzi\n".implode("\n\n", $answerSqlRows);
        }

        // 5. Dodanie funkcji sekwencji odpowiedzi oraz sekwencji
        $insertFunctionSql = <<<'SQL'
        INSERT INTO answer_sequence_function (
            uuid,
            survey_uuid,
            message,
            answer_action_type
        ) VALUES (
            :uuid,
            :surveyUuid,
            :message,
            :answerActionType
        )
        SQL;
        $insertSequenceSql = <<<'SQL'
        INSERT INTO answer_sequence (
            uuid,
            answer_uuid,
            answer_sequence_function_uuid
        ) VALUES (
            :uuid,
            :answerUuid,
            :answerSequenceFunctionUuid
        )
        SQL;
        $sequenceSqlRows = [];
        foreach ($survey->getAnswerSequenceFunctions() as $function) {
            $newFunctionUuid = UuidGenerator::v7();
            $fnParams = [
                'uuid' => $newFunctionUuid,
                'surveyUuid' => $newSurveyUuid,
                'message' => $function->getMessage(),
                'answerActionType' => $function->getAnswerActionType()?->value,
            ];
            $upStatements[] = $this->formatAddSql($insertFunctionSql, $fnParams);
            $sequenceSqlRows[] = $this->formatRawSql($insertFunctionSql, $fnParams);

            foreach ($function->getAnswerSequences() as $sequence) {
                $mappedAnswerUuid = $answerUuidMap[$sequence->getAnswer()->getUuid()] ?? null;
                if (null === $mappedAnswerUuid) {
                    continue;
                }

                $seqParams = [
                    'uuid' => UuidGenerator::v7(),
                    'answerUuid' => $mappedAnswerUuid,
                    'answerSequenceFunctionUuid' => $newFunctionUuid,
                ];
                $upStatements[] = $this->formatAddSql($insertSequenceSql, $seqParams);
                $sequenceSqlRows[] = $this->formatRawSql($insertSequenceSql, $seqParams);
            }
        }
        if ([] !== $sequenceSqlRows) {
            $sqlSections[] = "-- 5. Dodanie funkcji sekwencji odpowiedzi oraz sekwencji\n".implode("\n\n", $sequenceSqlRows);
        }

        $downStatements = [
            $this->formatAddSql(
                <<<'SQL'
                DELETE FROM answer_sequence
                WHERE answer_sequence_function_uuid IN (
                    SELECT uuid
                    FROM answer_sequence_function
                    WHERE survey_uuid = :surveyUuid
                )
                SQL,
                ['surveyUuid' => $newSurveyUuid],
            ),
            $this->formatAddSql(
                <<<'SQL'
                DELETE FROM answer_sequence_function
                WHERE survey_uuid = :surveyUuid
                SQL,
                ['surveyUuid' => $newSurveyUuid],
            ),
            $this->formatAddSql(
                <<<'SQL'
                DELETE FROM answer
                WHERE question_uuid IN (
                    SELECT uuid
                    FROM question
                    WHERE survey_uuid = :surveyUuid
                )
                SQL,
                ['surveyUuid' => $newSurveyUuid],
            ),
            $this->formatAddSql(
                <<<'SQL'
                DELETE FROM question
                WHERE survey_uuid = :surveyUuid
                SQL,
                ['surveyUuid' => $newSurveyUuid],
            ),
            $this->formatAddSql(
                <<<'SQL'
                DELETE FROM survey
                WHERE uuid = :surveyUuid
                SQL,
                ['surveyUuid' => $newSurveyUuid],
            ),
            $this->formatAddSql(
                <<<'SQL'
                UPDATE survey
                SET expired_at = :restoredExpiredAt
                WHERE tariff_id = :tariffId
                  AND source_type = :sourceType
                  AND status = :status
                  AND expired_at = :previousExpiredAt
                SQL,
                [
                    'restoredExpiredAt' => $newExpiredAtSql,
                    'tariffId' => $survey->getTariffId(),
                    'sourceType' => $survey->getSourceType()->value,
                    'status' => SurveyStatus::ACTIVE->value,
                    'previousExpiredAt' => $previousExpiredAtSql,
                ],
            ),
        ];

        $upBody = implode("\n\n", $upStatements);
        $downBody = implode("\n\n", $downStatements);
        $exportedDescription = var_export($resolvedDescription, true);

        $code = <<<PHP
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class {$className} extends AbstractMigration
{
    public function getDescription(): string
    {
        return {$exportedDescription};
    }

    public function up(Schema \$schema): void
    {
{$upBody}
    }

    public function down(Schema \$schema): void
    {
{$downBody}
    }
}

PHP;

        $sqlBody = implode("\n\n", $sqlSections);
        $sqlHeader = implode("\n", [
            '-- '.$resolvedDescription,
            \sprintf('-- Taryfa: %d | Wariant: %s (%d)', $survey->getTariffId(), $survey->getSourceType()->label(), $survey->getSourceType()->value),
            \sprintf('-- Koniec poprzedniego APK: %s', $previousExpiredAtSql),
            \sprintf('-- Nowe APK: %s -> %s', $newStartedAtSql, $newExpiredAtSql),
        ]);
        $sqlCode = $sqlHeader."\n\nBEGIN;\n\n".$sqlBody."\n\nCOMMIT;\n";

        return [
            'filename' => $filename,
            'className' => $className,
            'code' => $code,
            'sqlFilename' => $sqlFilename,
            'sqlCode' => $sqlCode,
        ];
    }

    /**
     * @param array<string, int|string|null> $params
     */
    private function formatAddSql(string $sql, array $params): string
    {
        $indentedSql = implode(
            "\n",
            array_map(
                static fn (string $line): string => '            '.$line,
                explode("\n", trim($sql)),
            ),
        );

        $lines = [
            '        $this->addSql(',
            "            <<<'SQL'",
            $indentedSql,
            '            SQL,',
            '            [',
        ];

        foreach ($params as $key => $value) {
            $exportedKey = var_export($key, true);
            $exportedValue = null === $value ? 'null' : var_export($value, true);
            $lines[] = \sprintf('                %s => %s,', $exportedKey, $exportedValue);
        }

        $lines[] = '            ],';
        $lines[] = '        );';

        return implode("\n", $lines);
    }

    /**
     * @param array<string, int|string|null> $params
     */
    private function formatRawSql(string $sql, array $params): string
    {
        $formatted = (string) preg_replace_callback(
            '/:([a-zA-Z_][a-zA-Z0-9_]*)/',
            function (array $matches) use ($params): string {
                $key = $matches[1];
                if (!\array_key_exists($key, $params)) {
                    return $matches[0];
                }

                return $this->quoteSqlValue($params[$key]);
            },
            trim($sql),
        );

        return $formatted.';';
    }

    private function quoteSqlValue(int|string|null $value): string
    {
        if (null === $value) {
            return 'NULL';
        }

        if (\is_int($value)) {
            return (string) $value;
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $value);

        return "'".str_replace("'", "''", $normalized)."'";
    }
}
