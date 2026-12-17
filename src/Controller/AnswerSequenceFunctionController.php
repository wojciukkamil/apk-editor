<?php

declare(strict_types=1);

namespace App\Controller;

use App\Apk\SurveyVersionCloner;
use App\Apk\UuidGenerator;
use App\Entity\AnswerSequenceFunction;
use App\Form\AnswerSequenceFunctionFormType;
use App\Form\Dto\AnswerSequenceFunctionData;
use App\Repository\AnswerSequenceFunctionRepository;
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

#[Route('/answer-sequence-functions', name: 'app_answer_sequence_function_')]
final class AnswerSequenceFunctionController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AnswerSequenceFunctionRepository $repository,
        private readonly SurveyRepository $surveyRepository,
        private readonly SurveyVersionCloner $surveyVersionCloner,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('answer_sequence_function/index.html.twig', [
            'functions' => $this->repository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $function = new AnswerSequenceFunction();
        $dto = new AnswerSequenceFunctionData();
        $selectedSurveyUuid = trim($request->query->getString('survey'));
        if ('' !== $selectedSurveyUuid) {
            $dto->survey = $this->surveyRepository->find($selectedSurveyUuid);
        }

        $form = $this->createForm(AnswerSequenceFunctionFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->survey) {
            $originalSurvey = $dto->survey;
            $cloned = $this->surveyVersionCloner->cloneSurvey($originalSurvey);
            $function
                ->setAnswerActionType($dto->answerActionType)
                ->setMessage(null !== $dto->message && '' !== trim($dto->message) ? trim($dto->message) : null);
            $cloned->survey->addAnswerSequenceFunction($function);

            $violations = [
                ...$this->validator->validate($cloned->survey, groups: ['Default', 'completable_path']),
                ...$this->validator->validate($function),
            ];
            if ([] !== $violations) {
                foreach ($violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            } else {
                $this->surveyVersionCloner->deactivateOriginal($originalSurvey, $cloned->survey->getCreatedAt());
                $this->entityManager->persist($cloned->survey);
                $this->entityManager->flush();
                $this->addFlash('success', 'Dodano funkcję sekwencji w nowej wersji ankiety.');

                return $this->redirectToRoute('app_answer_sequence_function_show', ['uuid' => $function->getUuid()]);
            }
        }

        return $this->render('answer_sequence_function/form.html.twig', [
            'function' => $function,
            'form' => $form,
            'is_edit' => false,
        ]);
    }

    #[Route('/{uuid}', name: 'show', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET'])]
    public function show(#[MapEntity(id: 'uuid')] AnswerSequenceFunction $function): Response
    {
        return $this->render('answer_sequence_function/show.html.twig', [
            'function' => $function,
        ]);
    }

    #[Route('/{uuid}/edit', name: 'edit', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET', 'POST'])]
    public function edit(#[MapEntity(id: 'uuid')] AnswerSequenceFunction $function, Request $request): Response
    {
        $dto = AnswerSequenceFunctionData::fromEntity($function);
        $form = $this->createForm(AnswerSequenceFunctionFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->survey) {
            $originalSurvey = $dto->survey;
            $cloned = $this->surveyVersionCloner->cloneSurvey($originalSurvey);
            $targetFunction = $cloned->sequenceFunctionMap[$function->getUuid()] ?? null;
            if (null === $targetFunction) {
                $targetFunction = new AnswerSequenceFunction();
                $cloned->survey->addAnswerSequenceFunction($targetFunction);
            }

            $targetFunction
                ->setAnswerActionType($dto->answerActionType)
                ->setMessage(null !== $dto->message && '' !== trim($dto->message) ? trim($dto->message) : null);

            $violations = [
                ...$this->validator->validate($cloned->survey, groups: ['Default', 'completable_path']),
                ...$this->validator->validate($targetFunction),
            ];
            if ([] !== $violations) {
                foreach ($violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            } else {
                $this->surveyVersionCloner->deactivateOriginal($originalSurvey, $cloned->survey->getCreatedAt());
                $this->entityManager->persist($cloned->survey);
                $this->entityManager->flush();
                $this->addFlash('success', 'Zapisano funkcję sekwencji w nowej wersji ankiety (poprzednia ankieta została dezaktywowana).');

                return $this->redirectToRoute('app_answer_sequence_function_show', ['uuid' => $targetFunction->getUuid()]);
            }
        }

        return $this->render('answer_sequence_function/form.html.twig', [
            'function' => $function,
            'form' => $form,
            'is_edit' => true,
        ]);
    }

    #[Route('/{uuid}/delete', name: 'delete', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['POST'])]
    public function delete(#[MapEntity(id: 'uuid')] AnswerSequenceFunction $function): Response
    {
        try {
            $this->entityManager->remove($function);
            $this->entityManager->flush();
            $this->addFlash('success', 'Funkcja sekwencji odpowiedzi została usunięta.');
        } catch (ForeignKeyConstraintViolationException) {
            $this->addFlash('error', 'Nie można usunąć funkcji sekwencji, ponieważ ma powiązane rekordy.');

            return $this->redirectToRoute('app_answer_sequence_function_show', ['uuid' => $function->getUuid()]);
        }

        return $this->redirectToRoute('app_answer_sequence_function_index');
    }
}
