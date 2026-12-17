<?php

declare(strict_types=1);

namespace App\Controller;

use App\Apk\SurveyVersionCloner;
use App\Apk\UuidGenerator;
use App\Entity\Question;
use App\Form\Dto\QuestionData;
use App\Form\QuestionFormType;
use App\Repository\QuestionRepository;
use App\Repository\SurveyRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/questions', name: 'app_question_')]
final class QuestionController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly QuestionRepository $questionRepository,
        private readonly SurveyRepository $surveyRepository,
        private readonly SurveyVersionCloner $surveyVersionCloner,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('question/index.html.twig', [
            'questions' => $this->questionRepository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $question = new Question();
        $dto = new QuestionData();
        $selectedSurveyUuid = trim($request->query->getString('survey'));
        if ('' !== $selectedSurveyUuid) {
            $dto->survey = $this->surveyRepository->find($selectedSurveyUuid);
        }

        $form = $this->createForm(QuestionFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->survey) {
            $originalSurvey = $dto->survey;
            $cloned = $this->surveyVersionCloner->cloneSurvey($originalSurvey);
            $question
                ->setQuestionName(trim((string) $dto->questionName))
                ->setQuestionType($dto->questionType)
                ->setPosition((int) $dto->position);
            $cloned->survey->addQuestion($question);

            $groups = $originalSurvey->getQuestions()->isEmpty() ? ['Default'] : ['Default', 'completable_path'];
            $violations = [
                ...$this->validator->validate($cloned->survey, groups: $groups),
                ...$this->validator->validate($question),
            ];
            if ([] !== $violations) {
                foreach ($violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            } else {
                $this->surveyVersionCloner->deactivateOriginal($originalSurvey, $cloned->survey->getCreatedAt());
                $this->entityManager->persist($cloned->survey);
                $this->entityManager->flush();
                $this->addFlash('success', 'Dodano pytanie w nowej wersji ankiety.');

                return $this->redirectToRoute('app_question_show', ['uuid' => $question->getUuid()]);
            }
        }

        return $this->render('question/form.html.twig', [
            'question' => $question,
            'form' => $form,
            'is_edit' => false,
        ]);
    }

    #[Route('/{uuid}', name: 'show', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET'])]
    public function show(#[MapEntity(id: 'uuid')] Question $question): Response
    {
        return $this->render('question/show.html.twig', [
            'question' => $question,
        ]);
    }

    #[Route('/{uuid}/edit', name: 'edit', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET', 'POST'])]
    public function edit(#[MapEntity(id: 'uuid')] Question $question, Request $request): Response
    {
        $dto = QuestionData::fromEntity($question);
        $form = $this->createForm(QuestionFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->survey) {
            $originalSurvey = $dto->survey;
            $cloned = $this->surveyVersionCloner->cloneSurvey($originalSurvey);
            $targetQuestion = $cloned->questionMap[$question->getUuid()] ?? null;
            if (null === $targetQuestion) {
                $targetQuestion = new Question();
                $cloned->survey->addQuestion($targetQuestion);
            }

            $targetQuestion
                ->setQuestionName(trim((string) $dto->questionName))
                ->setQuestionType($dto->questionType)
                ->setPosition((int) $dto->position);

            $violations = [
                ...$this->validator->validate($cloned->survey, groups: ['Default', 'completable_path']),
                ...$this->validator->validate($targetQuestion),
            ];
            if ([] !== $violations) {
                foreach ($violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            } else {
                $this->surveyVersionCloner->deactivateOriginal($originalSurvey, $cloned->survey->getCreatedAt());
                $this->entityManager->persist($cloned->survey);
                $this->entityManager->flush();
                $this->addFlash('success', 'Zapisano pytanie w nowej wersji ankiety (poprzednia ankieta została dezaktywowana).');

                return $this->redirectToRoute('app_question_show', ['uuid' => $targetQuestion->getUuid()]);
            }
        }

        return $this->render('question/form.html.twig', [
            'question' => $question,
            'form' => $form,
            'is_edit' => true,
        ]);
    }

    #[Route('/{uuid}/delete', name: 'delete', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['POST'])]
    public function delete(#[MapEntity(id: 'uuid')] Question $question): Response
    {
        try {
            $this->entityManager->remove($question);
            $this->entityManager->flush();
            $this->addFlash('success', 'Pytanie zostało usunięte.');
        } catch (ForeignKeyConstraintViolationException) {
            $this->addFlash('error', 'Nie można usunąć pytania, ponieważ odwołują się do niego odpowiedzi lub inne rekordy.');

            return $this->redirectToRoute('app_question_show', ['uuid' => $question->getUuid()]);
        }

        return $this->redirectToRoute('app_question_index');
    }
}
