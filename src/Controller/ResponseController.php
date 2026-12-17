<?php

declare(strict_types=1);

namespace App\Controller;

use App\Apk\UuidGenerator;
use App\Entity\Response as ApkResponse;
use App\Form\Dto\ResponseData;
use App\Form\ResponseFormType;
use App\Repository\AnswerRepository;
use App\Repository\ApkRepository;
use App\Repository\ResponseRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/responses', name: 'app_response_')]
final class ResponseController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ResponseRepository $responseRepository,
        private readonly ApkRepository $apkRepository,
        private readonly AnswerRepository $answerRepository,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('response/index.html.twig', [
            'responses' => $this->responseRepository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $apkResponse = new ApkResponse();
        $dto = new ResponseData();
        $selectedApkUuid = trim($request->query->getString('apk'));
        if ('' !== $selectedApkUuid) {
            $dto->apk = $this->apkRepository->find($selectedApkUuid);
        }
        $selectedAnswerUuid = trim($request->query->getString('answer'));
        if ('' !== $selectedAnswerUuid) {
            $dto->answer = $this->answerRepository->find($selectedAnswerUuid);
        }

        $form = $this->createForm(ResponseFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->apk && null !== $dto->answer) {
            $apkResponse
                ->setApk($dto->apk)
                ->setAnswer($dto->answer);
            $this->entityManager->persist($apkResponse);
            $this->entityManager->flush();
            $this->addFlash('success', 'Odpowiedź klienta została utworzona.');

            return $this->redirectToRoute('app_response_show', ['uuid' => $apkResponse->getUuid()]);
        }

        return $this->render('response/form.html.twig', [
            'response_entity' => $apkResponse,
            'form' => $form,
            'is_edit' => false,
        ]);
    }

    #[Route('/{uuid}', name: 'show', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET'])]
    public function show(#[MapEntity(id: 'uuid')] ApkResponse $apkResponse): Response
    {
        return $this->render('response/show.html.twig', [
            'response_entity' => $apkResponse,
        ]);
    }

    #[Route('/{uuid}/edit', name: 'edit', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET', 'POST'])]
    public function edit(#[MapEntity(id: 'uuid')] ApkResponse $apkResponse, Request $request): Response
    {
        $dto = ResponseData::fromEntity($apkResponse);
        $form = $this->createForm(ResponseFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->apk && null !== $dto->answer) {
            $apkResponse
                ->setApk($dto->apk)
                ->setAnswer($dto->answer);
            $this->entityManager->flush();
            $this->addFlash('success', 'Odpowiedź klienta została zaktualizowana.');

            return $this->redirectToRoute('app_response_show', ['uuid' => $apkResponse->getUuid()]);
        }

        return $this->render('response/form.html.twig', [
            'response_entity' => $apkResponse,
            'form' => $form,
            'is_edit' => true,
        ]);
    }

    #[Route('/{uuid}/delete', name: 'delete', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['POST'])]
    public function delete(#[MapEntity(id: 'uuid')] ApkResponse $apkResponse): Response
    {
        try {
            $this->entityManager->remove($apkResponse);
            $this->entityManager->flush();
            $this->addFlash('success', 'Odpowiedź klienta została usunięta.');
        } catch (ForeignKeyConstraintViolationException) {
            $this->addFlash('error', 'Nie można usunąć odpowiedzi klienta z powodu powiązań w bazie.');

            return $this->redirectToRoute('app_response_show', ['uuid' => $apkResponse->getUuid()]);
        }

        return $this->redirectToRoute('app_response_index');
    }
}
