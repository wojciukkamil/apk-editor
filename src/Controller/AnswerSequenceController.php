<?php

declare(strict_types=1);

namespace App\Controller;

use App\Apk\SurveyVersionCloner;
use App\Apk\UuidGenerator;
use App\Entity\AnswerSequence;
use App\Form\AnswerSequenceFormType;
use App\Form\Dto\AnswerSequenceData;
use App\Repository\AnswerRepository;
use App\Repository\AnswerSequenceFunctionRepository;
use App\Repository\AnswerSequenceRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/answer-sequences', name: 'app_answer_sequence_')]
final class AnswerSequenceController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AnswerSequenceRepository $repository,
        private readonly AnswerRepository $answerRepository,
        private readonly AnswerSequenceFunctionRepository $functionRepository,
        private readonly SurveyVersionCloner $surveyVersionCloner,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('answer_sequence/index.html.twig', [
            'sequences' => $this->repository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $sequence = new AnswerSequence();
        $dto = new AnswerSequenceData();
        $selectedFunctionUuid = trim($request->query->getString('function'));
        if ('' !== $selectedFunctionUuid) {
            $dto->answerSequenceFunction = $this->functionRepository->find($selectedFunctionUuid);
        }
        $selectedAnswerUuid = trim($request->query->getString('answer'));
        if ('' !== $selectedAnswerUuid) {
            $dto->answer = $this->answerRepository->find($selectedAnswerUuid);
        }

        $form = $this->createForm(AnswerSequenceFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->answerSequenceFunction && null !== $dto->answer) {
            $originalSurvey = $dto->answerSequenceFunction->getSurvey();
            $cloned = $this->surveyVersionCloner->cloneSurvey($originalSurvey);
            $clonedFunction = $cloned->sequenceFunctionMap[$dto->answerSequenceFunction->getUuid()];
            $clonedAnswer = $cloned->answerMap[$dto->answer->getUuid()] ?? $dto->answer;

            $sequence->setAnswer($clonedAnswer);
            $clonedFunction->addAnswerSequence($sequence);

            $violations = $this->validator->validate($cloned->survey, groups: ['Default', 'completable_path']);
            if (\count($violations) > 0) {
                foreach ($violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            } else {
                $this->surveyVersionCloner->deactivateOriginal($originalSurvey, $cloned->survey->getCreatedAt());
                $this->entityManager->persist($cloned->survey);
                $this->entityManager->flush();
                $this->addFlash('success', 'Dodano sekwencję odpowiedzi w nowej wersji ankiety.');

                return $this->redirectToRoute('app_answer_sequence_show', ['uuid' => $sequence->getUuid()]);
            }
        }

        return $this->render('answer_sequence/form.html.twig', [
            'sequence' => $sequence,
            'form' => $form,
            'is_edit' => false,
        ]);
    }

    #[Route('/{uuid}', name: 'show', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET'])]
    public function show(#[MapEntity(id: 'uuid')] AnswerSequence $sequence): Response
    {
        return $this->render('answer_sequence/show.html.twig', [
            'sequence' => $sequence,
        ]);
    }

    #[Route('/{uuid}/edit', name: 'edit', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET', 'POST'])]
    public function edit(#[MapEntity(id: 'uuid')] AnswerSequence $sequence, Request $request): Response
    {
        $dto = AnswerSequenceData::fromEntity($sequence);
        $form = $this->createForm(AnswerSequenceFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->answerSequenceFunction && null !== $dto->answer) {
            $originalSurvey = $dto->answerSequenceFunction->getSurvey();
            $cloned = $this->surveyVersionCloner->cloneSurvey($originalSurvey);
            $clonedFunction = $cloned->sequenceFunctionMap[$dto->answerSequenceFunction->getUuid()];
            $clonedAnswer = $cloned->answerMap[$dto->answer->getUuid()] ?? $dto->answer;

            $targetSequence = $cloned->sequenceMap[$sequence->getUuid()] ?? null;
            if (null === $targetSequence) {
                $targetSequence = new AnswerSequence();
                $clonedFunction->addAnswerSequence($targetSequence);
            } elseif ($targetSequence->getAnswerSequenceFunction() !== $clonedFunction) {
                $targetSequence->getAnswerSequenceFunction()->removeAnswerSequence($targetSequence);
                $clonedFunction->addAnswerSequence($targetSequence);
            }

            $targetSequence->setAnswer($clonedAnswer);

            $violations = $this->validator->validate($cloned->survey, groups: ['Default', 'completable_path']);
            if (\count($violations) > 0) {
                foreach ($violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            } else {
                $this->surveyVersionCloner->deactivateOriginal($originalSurvey, $cloned->survey->getCreatedAt());
                $this->entityManager->persist($cloned->survey);
                $this->entityManager->flush();
                $this->addFlash('success', 'Zapisano sekwencję odpowiedzi w nowej wersji ankiety (poprzednia ankieta została dezaktywowana).');

                return $this->redirectToRoute('app_answer_sequence_show', ['uuid' => $targetSequence->getUuid()]);
            }
        }

        return $this->render('answer_sequence/form.html.twig', [
            'sequence' => $sequence,
            'form' => $form,
            'is_edit' => true,
        ]);
    }

    #[Route('/{uuid}/delete', name: 'delete', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['POST'])]
    public function delete(#[MapEntity(id: 'uuid')] AnswerSequence $sequence): Response
    {
        try {
            $this->entityManager->remove($sequence);
            $this->entityManager->flush();
            $this->addFlash('success', 'Sekwencja odpowiedzi została usunięta.');
        } catch (ForeignKeyConstraintViolationException) {
            $this->addFlash('error', 'Nie można usunąć sekwencji odpowiedzi z powodu powiązań w bazie.');

            return $this->redirectToRoute('app_answer_sequence_show', ['uuid' => $sequence->getUuid()]);
        }

        return $this->redirectToRoute('app_answer_sequence_index');
    }
}
