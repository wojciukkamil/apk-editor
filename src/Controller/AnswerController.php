<?php

declare(strict_types=1);

namespace App\Controller;

use App\Apk\SurveyVersionCloner;
use App\Apk\UuidGenerator;
use App\Entity\Answer;
use App\Form\AnswerFormType;
use App\Form\Dto\AnswerData;
use App\Repository\AnswerRepository;
use App\Repository\QuestionRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/answers', name: 'app_answer_')]
final class AnswerController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AnswerRepository $answerRepository,
        private readonly QuestionRepository $questionRepository,
        private readonly SurveyVersionCloner $surveyVersionCloner,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('answer/index.html.twig', [
            'answers' => $this->answerRepository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $answer = new Answer();
        $dto = new AnswerData();
        $selectedQuestionUuid = trim($request->query->getString('question'));
        if ('' !== $selectedQuestionUuid) {
            $dto->question = $this->questionRepository->find($selectedQuestionUuid);
        }

        $form = $this->createForm(AnswerFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->question) {
            $originalSurvey = $dto->question->getSurvey();
            $cloned = $this->surveyVersionCloner->cloneSurvey($originalSurvey);
            $clonedQuestion = $cloned->questionMap[$dto->question->getUuid()];
            $nextQuestion = null !== $dto->nextQuestion
                ? ($cloned->questionMap[$dto->nextQuestion->getUuid()] ?? $dto->nextQuestion)
                : null;

            $answer
                ->setAnswerName(trim((string) $dto->answerName))
                ->setPosition((int) $dto->position)
                ->setAnswerActionType($dto->answerActionType)
                ->setNextQuestion($nextQuestion)
                ->setMessage(null !== $dto->message && '' !== trim($dto->message) ? trim($dto->message) : null);
            $clonedQuestion->addAnswer($answer);

            $violations = [
                ...$this->validator->validate($cloned->survey, groups: ['Default', 'completable_path']),
                ...$this->validator->validate($answer),
            ];
            if ([] !== $violations) {
                foreach ($violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            } else {
                $this->surveyVersionCloner->deactivateOriginal($originalSurvey, $cloned->survey->getCreatedAt());
                $this->entityManager->persist($cloned->survey);
                $this->entityManager->flush();
                $this->addFlash('success', 'Dodano odpowiedź w nowej wersji ankiety.');

                return $this->redirectToRoute('app_answer_show', ['uuid' => $answer->getUuid()]);
            }
        }

        return $this->render('answer/form.html.twig', [
            'answer' => $answer,
            'form' => $form,
            'is_edit' => false,
        ]);
    }

    #[Route('/{uuid}', name: 'show', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET'])]
    public function show(#[MapEntity(id: 'uuid')] Answer $answer): Response
    {
        return $this->render('answer/show.html.twig', [
            'answer' => $answer,
        ]);
    }

    #[Route('/{uuid}/edit', name: 'edit', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET', 'POST'])]
    public function edit(#[MapEntity(id: 'uuid')] Answer $answer, Request $request): Response
    {
        $dto = AnswerData::fromEntity($answer);
        $form = $this->createForm(AnswerFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->question) {
            $originalSurvey = $dto->question->getSurvey();
            $cloned = $this->surveyVersionCloner->cloneSurvey($originalSurvey);
            $clonedQuestion = $cloned->questionMap[$dto->question->getUuid()];
            $targetAnswer = $cloned->answerMap[$answer->getUuid()] ?? null;
            if (null === $targetAnswer) {
                $targetAnswer = new Answer();
                $clonedQuestion->addAnswer($targetAnswer);
            } elseif ($targetAnswer->getQuestion() !== $clonedQuestion) {
                $targetAnswer->getQuestion()->removeAnswer($targetAnswer);
                $clonedQuestion->addAnswer($targetAnswer);
            }

            $nextQuestion = null !== $dto->nextQuestion
                ? ($cloned->questionMap[$dto->nextQuestion->getUuid()] ?? $dto->nextQuestion)
                : null;

            $targetAnswer
                ->setAnswerName(trim((string) $dto->answerName))
                ->setPosition((int) $dto->position)
                ->setAnswerActionType($dto->answerActionType)
                ->setNextQuestion($nextQuestion)
                ->setMessage(null !== $dto->message && '' !== trim($dto->message) ? trim($dto->message) : null);

            $violations = [
                ...$this->validator->validate($cloned->survey, groups: ['Default', 'completable_path']),
                ...$this->validator->validate($targetAnswer),
            ];
            if ([] !== $violations) {
                foreach ($violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            } else {
                $this->surveyVersionCloner->deactivateOriginal($originalSurvey, $cloned->survey->getCreatedAt());
                $this->entityManager->persist($cloned->survey);
                $this->entityManager->flush();
                $this->addFlash('success', 'Zapisano odpowiedź w nowej wersji ankiety (poprzednia ankieta została dezaktywowana).');

                return $this->redirectToRoute('app_answer_show', ['uuid' => $targetAnswer->getUuid()]);
            }
        }

        return $this->render('answer/form.html.twig', [
            'answer' => $answer,
            'form' => $form,
            'is_edit' => true,
        ]);
    }

    #[Route('/{uuid}/delete', name: 'delete', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['POST'])]
    public function delete(#[MapEntity(id: 'uuid')] Answer $answer): Response
    {
        try {
            $this->entityManager->remove($answer);
            $this->entityManager->flush();
            $this->addFlash('success', 'Odpowiedź została usunięta.');
        } catch (ForeignKeyConstraintViolationException) {
            $this->addFlash('error', 'Nie można usunąć odpowiedzi, ponieważ jest używana w sekwencjach lub odpowiedziach klienta.');

            return $this->redirectToRoute('app_answer_show', ['uuid' => $answer->getUuid()]);
        }

        return $this->redirectToRoute('app_answer_index');
    }
}
