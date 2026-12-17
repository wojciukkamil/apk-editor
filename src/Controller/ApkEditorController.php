<?php

declare(strict_types=1);

namespace App\Controller;

use App\Apk\SurveyCloneResult;
use App\Apk\SurveyMigrationGenerator;
use App\Apk\SurveyPathValidator;
use App\Apk\SurveyValidationResult;
use App\Apk\SurveyVersionCloner;
use App\Apk\TariffProvider;
use App\Apk\UuidGenerator;
use App\Entity\Answer;
use App\Entity\AnswerSequence;
use App\Entity\AnswerSequenceFunction;
use App\Entity\Question;
use App\Entity\Survey;
use App\Enum\SourceType;
use App\Form\AnswerFormType;
use App\Form\AnswerSequenceFormType;
use App\Form\AnswerSequenceFunctionFormType;
use App\Form\Dto\AnswerData;
use App\Form\Dto\AnswerSequenceData;
use App\Form\Dto\AnswerSequenceFunctionData;
use App\Form\Dto\MigrationRequestData;
use App\Form\Dto\QuestionData;
use App\Form\Dto\SurveyData;
use App\Form\MigrationRequestFormType;
use App\Form\QuestionFormType;
use App\Form\SurveyFormType;
use App\Repository\SurveyRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ApkEditorController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SurveyRepository $surveyRepository,
        private readonly TariffProvider $tariffProvider,
        private readonly SurveyVersionCloner $surveyVersionCloner,
        private readonly SurveyMigrationGenerator $surveyMigrationGenerator,
        private readonly SurveyPathValidator $surveyPathValidator,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route(
        '/apk/{tariffId}/{sourceType}/edit',
        name: 'app_apk_editor',
        requirements: [
            'tariffId' => '\d+',
            'sourceType' => SourceType::ROUTE_PATTERN,
        ],
        methods: ['GET'],
    )]
    public function edit(int $tariffId, string $sourceType, Request $request): Response
    {
        $resolvedSourceType = SourceType::fromName($sourceType) ?? throw $this->createNotFoundException();
        $surveys = $this->surveyRepository->findByTariffAndSourceType($tariffId, $resolvedSourceType);

        $requestedSurveyUuid = trim($request->query->getString('survey'));
        $activeSurvey = null;
        if ('' !== $requestedSurveyUuid) {
            foreach ($surveys as $candidate) {
                if ($candidate->getUuid() === $requestedSurveyUuid) {
                    $activeSurvey = $candidate;
                    break;
                }
            }
        }
        $activeSurvey ??= $surveys[0] ?? null;

        $surveyAnswers = [];
        $surveyCreateForm = null;
        $surveyForm = null;
        $questionForms = [];
        $answerForms = [];
        $answerAddForms = [];
        $questionAddForm = null;
        $sequenceFunctionForms = [];
        $sequenceAddForms = [];
        $sequenceFunctionAddForm = null;
        $migrationForm = null;

        if (null === $activeSurvey) {
            $surveyCreateForm = $this->createForm(SurveyFormType::class, SurveyData::createDefault(), [
                'include_identity' => false,
                'action' => $this->generateUrl('app_apk_editor_survey_create', [
                    'tariffId' => $tariffId,
                    'sourceType' => $resolvedSourceType->name,
                ]),
            ])->createView();
        } else {
            $surveyAnswers = $this->collectSurveyAnswers($activeSurvey);

            $surveyForm = $this->createForm(SurveyFormType::class, SurveyData::fromEntity($activeSurvey), [
                'include_identity' => false,
                'action' => $this->generateUrl('app_apk_editor_survey_save', ['uuid' => $activeSurvey->getUuid()]),
                'attr' => [
                    'data-ajax-save' => '1',
                    'class' => 'space-y-4',
                ],
            ])->createView();

            foreach ($activeSurvey->getQuestions() as $question) {
                $questionForms[$question->getUuid()] = $this->createForm(
                    QuestionFormType::class,
                    QuestionData::fromEntity($question),
                    [
                        'include_survey' => false,
                        'action' => $this->generateUrl('app_apk_editor_question_save', ['uuid' => $question->getUuid()]),
                        'attr' => [
                            'data-ajax-save' => '1',
                            'data-question-form' => $question->getUuid(),
                            'class' => 'space-y-3',
                        ],
                    ],
                )->createView();

                foreach ($question->getAnswers() as $answer) {
                    $answerForms[$answer->getUuid()] = $this->createForm(
                        AnswerFormType::class,
                        AnswerData::fromEntity($answer),
                        [
                            'include_question' => false,
                            'survey' => $activeSurvey,
                            'action' => $this->generateUrl('app_apk_editor_answer_save', ['uuid' => $answer->getUuid()]),
                            'attr' => [
                                'data-ajax-save' => '1',
                                'data-answer-form' => $answer->getUuid(),
                                'class' => 'space-y-3',
                            ],
                        ],
                    )->createView();
                }

                $newAnswerData = new AnswerData();
                $newAnswerData->position = $question->getAnswers()->count();
                $answerAddForms[$question->getUuid()] = $this->createForm(
                    AnswerFormType::class,
                    $newAnswerData,
                    [
                        'include_question' => false,
                        'survey' => $activeSurvey,
                        'action' => $this->generateUrl('app_apk_editor_answer_add', ['uuid' => $question->getUuid()]),
                        'attr' => [
                            'class' => 'space-y-3',
                        ],
                    ],
                )->createView();
            }

            $newQuestionData = new QuestionData();
            $newQuestionData->position = $activeSurvey->getQuestions()->count();
            $questionAddForm = $this->createForm(QuestionFormType::class, $newQuestionData, [
                'include_survey' => false,
                'action' => $this->generateUrl('app_apk_editor_question_add', ['uuid' => $activeSurvey->getUuid()]),
                'attr' => [
                    'class' => 'space-y-3',
                ],
            ])->createView();

            foreach ($activeSurvey->getAnswerSequenceFunctions() as $fn) {
                $sequenceFunctionForms[$fn->getUuid()] = $this->createForm(
                    AnswerSequenceFunctionFormType::class,
                    AnswerSequenceFunctionData::fromEntity($fn),
                    [
                        'include_survey' => false,
                        'action' => $this->generateUrl('app_apk_editor_sequence_function_save', ['uuid' => $fn->getUuid()]),
                        'attr' => [
                            'data-ajax-save' => '1',
                            'class' => 'space-y-3',
                        ],
                    ],
                )->createView();

                if ([] !== $surveyAnswers) {
                    $sequenceAddForms[$fn->getUuid()] = $this->createForm(
                        AnswerSequenceFormType::class,
                        new AnswerSequenceData(),
                        [
                            'include_function' => false,
                            'answers' => $surveyAnswers,
                            'action' => $this->generateUrl('app_apk_editor_sequence_add', ['uuid' => $fn->getUuid()]),
                            'attr' => [
                                'class' => 'flex gap-2',
                            ],
                        ],
                    )->createView();
                }
            }

            $sequenceFunctionAddForm = $this->createForm(
                AnswerSequenceFunctionFormType::class,
                new AnswerSequenceFunctionData(),
                [
                    'include_survey' => false,
                    'action' => $this->generateUrl('app_apk_editor_sequence_function_add', ['uuid' => $activeSurvey->getUuid()]),
                    'attr' => [
                        'class' => 'space-y-3',
                    ],
                ],
            )->createView();

            $migrationForm = $this->createForm(
                MigrationRequestFormType::class,
                MigrationRequestData::createDefault($activeSurvey),
                [
                    'action' => $this->generateUrl('app_apk_editor_survey_migration', ['uuid' => $activeSurvey->getUuid()]),
                    'attr' => [
                        'id' => 'migration-form',
                        'class' => 'flex flex-col min-h-0 flex-1',
                    ],
                ],
            )->createView();
        }

        return $this->render('apk_editor/edit.html.twig', [
            'tariff_id' => $tariffId,
            'tariff' => $this->tariffProvider->find($tariffId),
            'source_type' => $resolvedSourceType,
            'surveys' => $surveys,
            'survey' => $activeSurvey,
            'survey_answers' => $surveyAnswers,
            'survey_create_form' => $surveyCreateForm,
            'survey_form' => $surveyForm,
            'question_forms' => $questionForms,
            'answer_forms' => $answerForms,
            'answer_add_forms' => $answerAddForms,
            'question_add_form' => $questionAddForm,
            'sequence_function_forms' => $sequenceFunctionForms,
            'sequence_add_forms' => $sequenceAddForms,
            'sequence_function_add_form' => $sequenceFunctionAddForm,
            'migration_form' => $migrationForm,
            'preview_embed_url' => $this->generateUrl('app_widget_preview_apk', [
                'tariffId' => $tariffId,
                'sourceType' => $resolvedSourceType->name,
                'embed' => 1,
            ]),
            'preview_fullscreen_url' => $this->generateUrl('app_widget_preview_apk', [
                'tariffId' => $tariffId,
                'sourceType' => $resolvedSourceType->name,
            ]),
            'survey_validation' => null !== $activeSurvey ? $this->surveyPathValidator->validate($activeSurvey) : null,
        ]);
    }

    #[Route(
        '/apk/{tariffId}/{sourceType}/survey/create',
        name: 'app_apk_editor_survey_create',
        requirements: [
            'tariffId' => '\d+',
            'sourceType' => SourceType::ROUTE_PATTERN,
        ],
        methods: ['POST'],
    )]
    public function createSurvey(int $tariffId, string $sourceType, Request $request): Response
    {
        $resolvedSourceType = SourceType::fromName($sourceType) ?? throw $this->createNotFoundException();
        $dto = SurveyData::createDefault();
        $form = $this->createForm(SurveyFormType::class, $dto, ['include_identity' => false]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            foreach ($this->collectFormErrors($form) as $error) {
                $this->addFlash('error', $error);
            }

            return $this->redirectToRoute('app_apk_editor', [
                'tariffId' => $tariffId,
                'sourceType' => $resolvedSourceType->name,
            ]);
        }

        $survey = (new Survey())
            ->setTariffId($tariffId)
            ->setSourceType($resolvedSourceType)
            ->setStatus($dto->status)
            ->setStartedAt($dto->startedAt)
            ->setExpiredAt($dto->expiredAt)
            ->setPersonalDataProcessingUrl($dto->personalDataProcessingUrl);

        $violations = $this->validator->validate($survey);
        if (\count($violations) > 0) {
            foreach ($violations as $violation) {
                $this->addFlash('error', (string) $violation->getMessage());
            }

            return $this->redirectToRoute('app_apk_editor', [
                'tariffId' => $tariffId,
                'sourceType' => $resolvedSourceType->name,
            ]);
        }

        $this->entityManager->persist($survey);
        $this->entityManager->flush();
        $this->addFlash('success', 'Utworzono nową ankietę.');

        return $this->redirectToEditor($survey);
    }

    #[Route(
        '/apk/survey/{uuid}/save',
        name: 'app_apk_editor_survey_save',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function saveSurvey(#[MapEntity(id: 'uuid')] Survey $survey, Request $request): Response
    {
        $dto = SurveyData::fromEntity($survey);
        $form = $this->createForm(SurveyFormType::class, $dto, ['include_identity' => false]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->saveErrorsResponse($request, $survey, $this->collectFormErrors($form), 'survey-settings');
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $cloned->survey
            ->setStatus($dto->status)
            ->setStartedAt($dto->startedAt)
            ->setExpiredAt($dto->expiredAt)
            ->setPersonalDataProcessingUrl($dto->personalDataProcessingUrl);

        $errors = $this->validateAndCommitVersion($survey, $cloned);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'survey-settings');
        }

        if ($request->isXmlHttpRequest()) {
            return $this->buildAjaxVersionResponse($survey, $cloned, 'Zapisano nową wersję ankiety.');
        }

        $this->addFlash('success', 'Zapisano nową wersję ankiety (poprzednia wersja została dezaktywowana).');

        return $this->redirectToEditor($cloned->survey, 'survey-settings');
    }

    #[Route(
        '/apk/survey/{uuid}/question/add',
        name: 'app_apk_editor_question_add',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function addQuestion(#[MapEntity(id: 'uuid')] Survey $survey, Request $request): Response
    {
        $dto = new QuestionData();
        $dto->position = $survey->getQuestions()->count();
        $form = $this->createForm(QuestionFormType::class, $dto, ['include_survey' => false]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->saveErrorsResponse($request, $survey, $this->collectFormErrors($form), 'add-question');
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $question = (new Question())
            ->setQuestionName(trim((string) $dto->questionName))
            ->setQuestionType($dto->questionType)
            ->setPosition((int) $dto->position);
        $cloned->survey->addQuestion($question);

        if ($survey->getQuestions()->isEmpty()) {
            $errors = $this->validateEntityErrors($question);
            if ([] !== $errors) {
                return $this->saveErrorsResponse($request, $survey, $errors, 'add-question');
            }
            $this->surveyVersionCloner->deactivateOriginal($survey, $cloned->survey->getCreatedAt());
            $this->entityManager->persist($cloned->survey);
            $this->entityManager->flush();
            $this->addFlash('info', 'Dodano pierwsze pytanie. Dodaj teraz odpowiedzi, aby ankieta miała ścieżkę odblokowującą przycisk kończący.');

            return $this->redirectToEditor($cloned->survey, 'question-'.$question->getUuid());
        }

        $errors = $this->validateAndCommitVersion($survey, $cloned, [$question]);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'add-question');
        }

        $this->addFlash('success', 'Dodano pytanie w nowej wersji ankiety.');

        return $this->redirectToEditor($cloned->survey, 'question-'.$question->getUuid());
    }

    #[Route(
        '/apk/question/{uuid}/save',
        name: 'app_apk_editor_question_save',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function saveQuestion(#[MapEntity(id: 'uuid')] Question $question, Request $request): Response
    {
        $survey = $question->getSurvey();
        $dto = QuestionData::fromEntity($question);
        $form = $this->createForm(QuestionFormType::class, $dto, ['include_survey' => false]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->saveErrorsResponse($request, $survey, $this->collectFormErrors($form), 'question-'.$question->getUuid());
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $clonedQuestion = $cloned->questionMap[$question->getUuid()];
        $clonedQuestion
            ->setQuestionName(trim((string) $dto->questionName))
            ->setQuestionType($dto->questionType)
            ->setPosition((int) $dto->position);

        $errors = $this->validateAndCommitVersion($survey, $cloned, [$clonedQuestion]);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'question-'.$question->getUuid());
        }

        if ($request->isXmlHttpRequest()) {
            return $this->buildAjaxVersionResponse($survey, $cloned, 'Zapisano pytanie (nowa wersja ankiety).');
        }

        $this->addFlash('success', 'Zapisano pytanie w nowej wersji ankiety.');

        return $this->redirectToEditor($cloned->survey, 'question-'.$clonedQuestion->getUuid());
    }

    #[Route(
        '/apk/question/{uuid}/delete',
        name: 'app_apk_editor_question_delete',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function deleteQuestion(#[MapEntity(id: 'uuid')] Question $question, Request $request): Response
    {
        $survey = $question->getSurvey();
        if (!$this->isCsrfTokenValid('delete_question', $request->request->getString('_token'))) {
            return $this->saveErrorsResponse($request, $survey, ['Nieprawidłowy token CSRF. Odśwież stronę i spróbuj ponownie.'], 'question-'.$question->getUuid());
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $clonedQuestion = $cloned->questionMap[$question->getUuid()];
        $removedAnswers = $clonedQuestion->getAnswers()->toArray();

        foreach ($cloned->survey->getQuestions() as $otherQuestion) {
            if ($otherQuestion === $clonedQuestion) {
                continue;
            }
            foreach ($otherQuestion->getAnswers() as $otherAnswer) {
                if ($otherAnswer->getNextQuestion() === $clonedQuestion) {
                    $otherAnswer->setNextQuestion(null);
                }
            }
        }

        foreach ($cloned->survey->getAnswerSequenceFunctions() as $fn) {
            foreach ($fn->getAnswerSequences()->toArray() as $seq) {
                if (\in_array($seq->getAnswer(), $removedAnswers, true)) {
                    $fn->removeAnswerSequence($seq);
                }
            }
        }

        $cloned->survey->removeQuestion($clonedQuestion);

        $errors = $this->validateAndCommitVersion($survey, $cloned);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'question-'.$question->getUuid());
        }

        $this->addFlash('success', 'Usunięto pytanie w nowej wersji ankiety (historia poprzedniej wersji została zachowana).');

        return $this->redirectToEditor($cloned->survey, 'questions');
    }

    #[Route(
        '/apk/question/{uuid}/answer/add',
        name: 'app_apk_editor_answer_add',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function addAnswer(#[MapEntity(id: 'uuid')] Question $question, Request $request): Response
    {
        $survey = $question->getSurvey();
        $dto = new AnswerData();
        $dto->position = $question->getAnswers()->count();
        $form = $this->createForm(AnswerFormType::class, $dto, [
            'include_question' => false,
            'survey' => $survey,
        ]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->saveErrorsResponse($request, $survey, $this->collectFormErrors($form), 'question-'.$question->getUuid());
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $clonedQuestion = $cloned->questionMap[$question->getUuid()];
        $nextQuestion = null !== $dto->nextQuestion
            ? ($cloned->questionMap[$dto->nextQuestion->getUuid()] ?? $dto->nextQuestion)
            : null;

        $answer = (new Answer())
            ->setAnswerName(trim((string) $dto->answerName))
            ->setPosition((int) $dto->position)
            ->setAnswerActionType($dto->answerActionType)
            ->setNextQuestion($nextQuestion)
            ->setMessage(null !== $dto->message && '' !== trim($dto->message) ? trim($dto->message) : null);
        $clonedQuestion->addAnswer($answer);

        $errors = $this->validateAndCommitVersion($survey, $cloned, [$answer]);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'question-'.$question->getUuid());
        }

        $this->addFlash('success', 'Dodano odpowiedź w nowej wersji ankiety.');

        return $this->redirectToEditor($cloned->survey, 'question-'.$clonedQuestion->getUuid());
    }

    #[Route(
        '/apk/answer/{uuid}/save',
        name: 'app_apk_editor_answer_save',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function saveAnswer(#[MapEntity(id: 'uuid')] Answer $answer, Request $request): Response
    {
        $question = $answer->getQuestion();
        $survey = $question->getSurvey();
        $dto = AnswerData::fromEntity($answer);
        $form = $this->createForm(AnswerFormType::class, $dto, [
            'include_question' => false,
            'survey' => $survey,
        ]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->saveErrorsResponse($request, $survey, $this->collectFormErrors($form), 'question-'.$question->getUuid());
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $clonedAnswer = $cloned->answerMap[$answer->getUuid()];
        $clonedQuestion = $cloned->questionMap[$question->getUuid()];
        $nextQuestion = null !== $dto->nextQuestion
            ? ($cloned->questionMap[$dto->nextQuestion->getUuid()] ?? $dto->nextQuestion)
            : null;

        $clonedAnswer
            ->setAnswerName(trim((string) $dto->answerName))
            ->setPosition((int) $dto->position)
            ->setAnswerActionType($dto->answerActionType)
            ->setNextQuestion($nextQuestion)
            ->setMessage(null !== $dto->message && '' !== trim($dto->message) ? trim($dto->message) : null);

        $errors = $this->validateAndCommitVersion($survey, $cloned, [$clonedAnswer]);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'question-'.$question->getUuid());
        }

        if ($request->isXmlHttpRequest()) {
            return $this->buildAjaxVersionResponse($survey, $cloned, 'Zapisano odpowiedź (nowa wersja ankiety).');
        }

        $this->addFlash('success', 'Zapisano odpowiedź w nowej wersji ankiety.');

        return $this->redirectToEditor($cloned->survey, 'question-'.$clonedQuestion->getUuid());
    }

    #[Route(
        '/apk/answer/{uuid}/delete',
        name: 'app_apk_editor_answer_delete',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function deleteAnswer(#[MapEntity(id: 'uuid')] Answer $answer, Request $request): Response
    {
        $question = $answer->getQuestion();
        $survey = $question->getSurvey();
        if (!$this->isCsrfTokenValid('delete_answer', $request->request->getString('_token'))) {
            return $this->saveErrorsResponse($request, $survey, ['Nieprawidłowy token CSRF. Odśwież stronę i spróbuj ponownie.'], 'question-'.$question->getUuid());
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $clonedAnswer = $cloned->answerMap[$answer->getUuid()];
        $clonedQuestion = $cloned->questionMap[$question->getUuid()];

        foreach ($cloned->survey->getAnswerSequenceFunctions() as $fn) {
            foreach ($fn->getAnswerSequences()->toArray() as $seq) {
                if ($seq->getAnswer() === $clonedAnswer) {
                    $fn->removeAnswerSequence($seq);
                }
            }
        }

        $clonedQuestion->removeAnswer($clonedAnswer);

        $errors = $this->validateAndCommitVersion($survey, $cloned);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'question-'.$question->getUuid());
        }

        $this->addFlash('success', 'Usunięto odpowiedź w nowej wersji ankiety (historia poprzedniej wersji została zachowana).');

        return $this->redirectToEditor($cloned->survey, 'question-'.$clonedQuestion->getUuid());
    }

    #[Route(
        '/apk/survey/{uuid}/sequence-function/add',
        name: 'app_apk_editor_sequence_function_add',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function addSequenceFunction(#[MapEntity(id: 'uuid')] Survey $survey, Request $request): Response
    {
        $dto = new AnswerSequenceFunctionData();
        $form = $this->createForm(AnswerSequenceFunctionFormType::class, $dto, ['include_survey' => false]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->saveErrorsResponse($request, $survey, $this->collectFormErrors($form), 'sequence-functions');
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $function = (new AnswerSequenceFunction())
            ->setAnswerActionType($dto->answerActionType)
            ->setMessage(null !== $dto->message && '' !== trim($dto->message) ? trim($dto->message) : null);
        $cloned->survey->addAnswerSequenceFunction($function);

        $errors = $this->validateAndCommitVersion($survey, $cloned, [$function]);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'sequence-functions');
        }

        $this->addFlash('success', 'Dodano funkcję sekwencji w nowej wersji ankiety.');

        return $this->redirectToEditor($cloned->survey, 'sequence-function-'.$function->getUuid());
    }

    #[Route(
        '/apk/sequence-function/{uuid}/save',
        name: 'app_apk_editor_sequence_function_save',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function saveSequenceFunction(#[MapEntity(id: 'uuid')] AnswerSequenceFunction $function, Request $request): Response
    {
        $survey = $function->getSurvey();
        $dto = AnswerSequenceFunctionData::fromEntity($function);
        $form = $this->createForm(AnswerSequenceFunctionFormType::class, $dto, ['include_survey' => false]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->saveErrorsResponse($request, $survey, $this->collectFormErrors($form), 'sequence-function-'.$function->getUuid());
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $clonedFunction = $cloned->sequenceFunctionMap[$function->getUuid()];
        $clonedFunction
            ->setAnswerActionType($dto->answerActionType)
            ->setMessage(null !== $dto->message && '' !== trim($dto->message) ? trim($dto->message) : null);

        $errors = $this->validateAndCommitVersion($survey, $cloned, [$clonedFunction]);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'sequence-function-'.$function->getUuid());
        }

        if ($request->isXmlHttpRequest()) {
            return $this->buildAjaxVersionResponse($survey, $cloned, 'Zapisano funkcję sekwencji (nowa wersja ankiety).');
        }

        $this->addFlash('success', 'Zapisano funkcję sekwencji w nowej wersji ankiety.');

        return $this->redirectToEditor($cloned->survey, 'sequence-function-'.$clonedFunction->getUuid());
    }

    #[Route(
        '/apk/sequence-function/{uuid}/delete',
        name: 'app_apk_editor_sequence_function_delete',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function deleteSequenceFunction(#[MapEntity(id: 'uuid')] AnswerSequenceFunction $function, Request $request): Response
    {
        $survey = $function->getSurvey();
        if (!$this->isCsrfTokenValid('delete_sequence_function', $request->request->getString('_token'))) {
            return $this->saveErrorsResponse($request, $survey, ['Nieprawidłowy token CSRF. Odśwież stronę i spróbuj ponownie.'], 'sequence-function-'.$function->getUuid());
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $clonedFunction = $cloned->sequenceFunctionMap[$function->getUuid()];
        $cloned->survey->removeAnswerSequenceFunction($clonedFunction);

        $errors = $this->validateAndCommitVersion($survey, $cloned);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'sequence-function-'.$function->getUuid());
        }

        $this->addFlash('success', 'Usunięto funkcję sekwencji w nowej wersji ankiety.');

        return $this->redirectToEditor($cloned->survey, 'sequence-functions');
    }

    #[Route(
        '/apk/sequence-function/{uuid}/sequence/add',
        name: 'app_apk_editor_sequence_add',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function addSequence(#[MapEntity(id: 'uuid')] AnswerSequenceFunction $function, Request $request): Response
    {
        $survey = $function->getSurvey();
        $dto = new AnswerSequenceData();
        $form = $this->createForm(AnswerSequenceFormType::class, $dto, [
            'include_function' => false,
            'answers' => $this->collectSurveyAnswers($survey),
        ]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid() || null === $dto->answer) {
            return $this->saveErrorsResponse($request, $survey, $this->collectFormErrors($form), 'sequence-function-'.$function->getUuid());
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $clonedFunction = $cloned->sequenceFunctionMap[$function->getUuid()];
        $clonedAnswer = $cloned->answerMap[$dto->answer->getUuid()] ?? $dto->answer;

        $sequence = (new AnswerSequence())->setAnswer($clonedAnswer);
        $clonedFunction->addAnswerSequence($sequence);

        $errors = $this->validateAndCommitVersion($survey, $cloned);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'sequence-function-'.$function->getUuid());
        }

        $this->addFlash('success', 'Dodano odpowiedź do sekwencji w nowej wersji ankiety.');

        return $this->redirectToEditor($cloned->survey, 'sequence-function-'.$clonedFunction->getUuid());
    }

    #[Route(
        '/apk/sequence/{uuid}/delete',
        name: 'app_apk_editor_sequence_delete',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function deleteSequence(#[MapEntity(id: 'uuid')] AnswerSequence $sequence, Request $request): Response
    {
        $function = $sequence->getAnswerSequenceFunction();
        $survey = $function->getSurvey();
        if (!$this->isCsrfTokenValid('delete_sequence', $request->request->getString('_token'))) {
            return $this->saveErrorsResponse($request, $survey, ['Nieprawidłowy token CSRF. Odśwież stronę i spróbuj ponownie.'], 'sequence-function-'.$function->getUuid());
        }

        $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
        $clonedFunction = $cloned->sequenceFunctionMap[$function->getUuid()];
        $clonedSequence = $cloned->sequenceMap[$sequence->getUuid()];
        $clonedFunction->removeAnswerSequence($clonedSequence);

        $errors = $this->validateAndCommitVersion($survey, $cloned);
        if ([] !== $errors) {
            return $this->saveErrorsResponse($request, $survey, $errors, 'sequence-function-'.$function->getUuid());
        }

        $this->addFlash('success', 'Usunięto odpowiedź z sekwencji w nowej wersji ankiety.');

        return $this->redirectToEditor($cloned->survey, 'sequence-function-'.$clonedFunction->getUuid());
    }

    #[Route(
        '/apk/survey/{uuid}/migration',
        name: 'app_apk_editor_survey_migration',
        requirements: ['uuid' => UuidGenerator::PATTERN],
        methods: ['POST'],
    )]
    public function generateMigration(#[MapEntity(id: 'uuid')] Survey $survey, Request $request): Response
    {
        $isPreview = 'preview' === $request->request->getString('mode') || $request->isXmlHttpRequest();

        $surveyErrors = $this->validateEntityErrors($survey, ['Default', 'completable_path']);
        if ([] !== $surveyErrors) {
            return $this->migrationError($isPreview, $survey, implode(' ', $surveyErrors));
        }

        $dto = MigrationRequestData::createDefault($survey);
        $form = $this->createForm(MigrationRequestFormType::class, $dto);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->migrationError($isPreview, $survey, implode(' ', $this->collectFormErrors($form)));
        }

        $description = null !== $dto->description && '' !== trim($dto->description) ? trim($dto->description) : null;
        $migration = $this->surveyMigrationGenerator->generate(
            survey: $survey,
            previousExpiredAt: $dto->previousExpiredAt,
            newStartedAt: $dto->newStartedAt,
            newExpiredAt: $dto->newExpiredAt,
            description: $description,
        );

        if ($isPreview) {
            return new JsonResponse([
                'ok' => true,
                'filename' => $migration['filename'],
                'className' => $migration['className'],
                'code' => $migration['code'],
                'sqlFilename' => $migration['sqlFilename'],
                'sqlCode' => $migration['sqlCode'],
            ]);
        }

        $format = strtolower(trim($request->request->getString('format', 'php')));
        if ('sql' === $format) {
            $response = new Response($migration['sqlCode'], Response::HTTP_OK, [
                'Content-Type' => 'application/sql; charset=utf-8',
            ]);
            $response->headers->set(
                'Content-Disposition',
                HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $migration['sqlFilename']),
            );

            return $response;
        }

        $response = new Response($migration['code'], Response::HTTP_OK, [
            'Content-Type' => 'text/x-php; charset=utf-8',
        ]);
        $response->headers->set(
            'Content-Disposition',
            HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $migration['filename']),
        );

        return $response;
    }

    /**
     * @return list<Answer>
     */
    private function collectSurveyAnswers(Survey $survey): array
    {
        $answers = [];
        foreach ($survey->getQuestions() as $question) {
            foreach ($question->getAnswers() as $answer) {
                $answers[] = $answer;
            }
        }

        return $answers;
    }

    /**
     * @param list<object> $extraEntities
     *
     * @return list<string>
     */
    private function validateAndCommitVersion(Survey $originalSurvey, SurveyCloneResult $cloned, array $extraEntities = []): array
    {
        $errors = $this->validateEntityErrors($cloned->survey, ['Default', 'completable_path']);
        foreach ($extraEntities as $entity) {
            $errors = array_merge($errors, $this->validateEntityErrors($entity));
        }

        $errors = array_values(array_unique($errors));
        if ([] !== $errors) {
            return $errors;
        }

        $this->surveyVersionCloner->deactivateOriginal($originalSurvey, $cloned->survey->getCreatedAt());
        $this->entityManager->persist($cloned->survey);
        $this->entityManager->flush();

        return [];
    }

    /**
     * @param list<string>|null $groups
     *
     * @return list<string>
     */
    private function validateEntityErrors(object $entity, ?array $groups = null): array
    {
        $errors = [];
        foreach ($this->validator->validate($entity, groups: $groups) as $violation) {
            $errors[] = (string) $violation->getMessage();
        }

        return array_values(array_unique($errors));
    }

    /**
     * @return list<string>
     */
    private function collectFormErrors(FormInterface $form): array
    {
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            $errors[] = $error->getMessage();
        }

        return [] !== $errors ? array_values(array_unique($errors)) : ['Formularz zawiera nieprawidłowe dane.'];
    }

    /**
     * @param list<string> $errors
     */
    private function saveErrorsResponse(Request $request, Survey $survey, array $errors, ?string $anchor = null): Response
    {
        $message = implode(' ', $errors);
        if ($request->isXmlHttpRequest()) {
            return new JsonResponse([
                'ok' => false,
                'message' => $message,
                'errors' => $errors,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        foreach ($errors as $error) {
            $this->addFlash('error', $error);
        }

        return $this->redirectToEditor($survey, $anchor);
    }

    private function migrationError(bool $isPreview, Survey $survey, string $message): Response
    {
        if ($isPreview) {
            return new JsonResponse(['ok' => false, 'message' => $message], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->addFlash('error', $message);

        return $this->redirectToEditor($survey);
    }

    private function buildAjaxVersionResponse(Survey $oldSurvey, SurveyCloneResult $cloned, string $message): JsonResponse
    {
        $uuidMap = [
            $oldSurvey->getUuid() => $cloned->survey->getUuid(),
        ];

        foreach ($cloned->questionMap as $oldUuid => $newQuestion) {
            $uuidMap[$oldUuid] = $newQuestion->getUuid();
        }
        foreach ($cloned->answerMap as $oldUuid => $newAnswer) {
            $uuidMap[$oldUuid] = $newAnswer->getUuid();
        }
        foreach ($cloned->sequenceFunctionMap as $oldUuid => $newFunction) {
            $uuidMap[$oldUuid] = $newFunction->getUuid();
        }
        foreach ($cloned->sequenceMap as $oldUuid => $newSequence) {
            $uuidMap[$oldUuid] = $newSequence->getUuid();
        }

        $pathValidation = $this->surveyPathValidator->validate($cloned->survey);

        return new JsonResponse([
            'ok' => true,
            'message' => $message,
            'surveyUuid' => $cloned->survey->getUuid(),
            'createdAt' => $cloned->survey->getCreatedAt()->format('Y-m-d H:i'),
            'sampleCompletingPath' => $pathValidation->formatSamplePath(),
            'editorUrl' => $this->generateUrl('app_apk_editor', [
                'tariffId' => $cloned->survey->getTariffId(),
                'sourceType' => $cloned->survey->getSourceType()->name,
                'survey' => $cloned->survey->getUuid(),
            ]),
            'crudUrl' => $this->generateUrl('app_survey_show', [
                'uuid' => $cloned->survey->getUuid(),
            ]),
            'uuidMap' => $uuidMap,
        ]);
    }

    private function redirectToEditor(Survey $survey, ?string $anchor = null): Response
    {
        $url = $this->generateUrl('app_apk_editor', [
            'tariffId' => $survey->getTariffId(),
            'sourceType' => $survey->getSourceType()->name,
            'survey' => $survey->getUuid(),
        ]);

        if (null !== $anchor) {
            $url .= '#'.$anchor;
        }

        return $this->redirect($url);
    }
}
