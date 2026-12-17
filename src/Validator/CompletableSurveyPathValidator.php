<?php

declare(strict_types=1);

namespace App\Validator;

use App\Apk\SurveyPathValidator;
use App\Entity\Survey;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class CompletableSurveyPathValidator extends ConstraintValidator
{
    public function __construct(
        private readonly SurveyPathValidator $surveyPathValidator,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof CompletableSurveyPath) {
            throw new UnexpectedTypeException($constraint, CompletableSurveyPath::class);
        }

        if (null === $value) {
            return;
        }

        if (!$value instanceof Survey) {
            throw new UnexpectedValueException($value, Survey::class);
        }

        $result = $this->surveyPathValidator->validate($value);
        if ($result->isValid()) {
            return;
        }

        foreach ($result->errors as $error) {
            $this->context->buildViolation($error)->addViolation();
        }
    }
}
