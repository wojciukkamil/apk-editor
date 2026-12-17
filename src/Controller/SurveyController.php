<?php

declare(strict_types=1);

namespace App\Controller;

use App\Apk\SurveyVersionCloner;
use App\Apk\TariffProvider;
use App\Apk\UuidGenerator;
use App\Entity\Survey;
use App\Form\Dto\SurveyData;
use App\Form\SurveyFormType;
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

#[Route('/surveys', name: 'app_survey_')]
final class SurveyController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SurveyRepository $surveyRepository,
        private readonly TariffProvider $tariffProvider,
        private readonly SurveyVersionCloner $surveyVersionCloner,
        private readonly ValidatorInterface $validator,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('survey/index.html.twig', [
            'surveys' => $this->surveyRepository->findAllOrdered(),
            'tariffs' => $this->tariffMap(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $survey = new Survey();
        $dto = SurveyData::createDefault();
        $form = $this->createForm(SurveyFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->applyDto($survey, $dto);
            $violations = $this->validator->validate($survey);
            if (\count($violations) > 0) {
                foreach ($violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            } else {
                $this->entityManager->persist($survey);
                $this->entityManager->flush();
                $this->addFlash('success', 'Ankieta została utworzona.');

                return $this->redirectToRoute('app_survey_show', ['uuid' => $survey->getUuid()]);
            }
        }

        return $this->render('survey/form.html.twig', [
            'survey' => $survey,
            'form' => $form,
            'is_edit' => false,
            'tariffs' => $this->tariffProvider->all(),
        ]);
    }

    #[Route('/{uuid}', name: 'show', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET'])]
    public function show(#[MapEntity(id: 'uuid')] Survey $survey): Response
    {
        return $this->render('survey/show.html.twig', [
            'survey' => $survey,
            'tariff' => $this->tariffProvider->find($survey->getTariffId()),
        ]);
    }

    #[Route('/{uuid}/edit', name: 'edit', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET', 'POST'])]
    public function edit(#[MapEntity(id: 'uuid')] Survey $survey, Request $request): Response
    {
        $dto = SurveyData::fromEntity($survey);
        $form = $this->createForm(SurveyFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $cloned = $this->surveyVersionCloner->cloneSurvey($survey);
            $this->applyDto($cloned->survey, $dto);
            $violations = $this->validator->validate($cloned->survey, groups: ['Default', 'completable_path']);
            if (\count($violations) > 0) {
                foreach ($violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            } else {
                $this->surveyVersionCloner->deactivateOriginal($survey, $cloned->survey->getCreatedAt());
                $this->entityManager->persist($cloned->survey);
                $this->entityManager->flush();
                $this->addFlash('success', 'Utworzono nową wersję ankiety (poprzednia została dezaktywowana).');

                return $this->redirectToRoute('app_survey_show', ['uuid' => $cloned->survey->getUuid()]);
            }
        }

        return $this->render('survey/form.html.twig', [
            'survey' => $survey,
            'form' => $form,
            'is_edit' => true,
            'tariffs' => $this->tariffProvider->all(),
        ]);
    }

    #[Route('/{uuid}/delete', name: 'delete', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['POST'])]
    public function delete(#[MapEntity(id: 'uuid')] Survey $survey): Response
    {
        try {
            $this->entityManager->remove($survey);
            $this->entityManager->flush();
            $this->addFlash('success', 'Ankieta została usunięta.');
        } catch (ForeignKeyConstraintViolationException) {
            $this->addFlash('error', 'Nie można usunąć ankiety, ponieważ jest powiązana z odpowiedziami klienta lub innymi rekordami.');

            return $this->redirectToRoute('app_survey_show', ['uuid' => $survey->getUuid()]);
        }

        return $this->redirectToRoute('app_survey_index');
    }

    private function applyDto(Survey $survey, SurveyData $dto): void
    {
        $survey
            ->setTariffId((int) $dto->tariffId)
            ->setStatus($dto->status)
            ->setSourceType($dto->sourceType)
            ->setStartedAt($dto->startedAt)
            ->setExpiredAt($dto->expiredAt)
            ->setPersonalDataProcessingUrl($dto->personalDataProcessingUrl);
    }

    /**
     * @return array<int, string>
     */
    private function tariffMap(): array
    {
        $map = [];
        foreach ($this->tariffProvider->all() as $tariff) {
            $map[$tariff->id] = $tariff->name;
        }

        return $map;
    }
}
