<?php

declare(strict_types=1);

namespace App\Apk;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class SurveyValidationResult
{
    /**
     * @param list<string>                                                            $errors
     * @param list<array{questionPosition: int, answerName: string, auto: bool}>|null $sampleCompletingPath
     */
    public function __construct(
        public bool $valid,
        public array $errors = [],
        public ?array $sampleCompletingPath = null,
    ) {
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    public function firstError(): string
    {
        return $this->errors[0] ?? 'Ankieta nie posiada scenariusza odblokowującego przycisk kończący.';
    }

    public function formatSamplePath(): ?string
    {
        if (null === $this->sampleCompletingPath || [] === $this->sampleCompletingPath) {
            return null;
        }

        $parts = [];
        foreach ($this->sampleCompletingPath as $step) {
            $suffix = $step['auto'] ? ' [auto]' : '';
            $parts[] = \sprintf('#%d %s%s', $step['questionPosition'], $step['answerName'], $suffix);
        }

        return implode(' -> ', $parts).' -> Dalej';
    }
}
