<?php

declare(strict_types=1);

namespace App\Controller;

use App\Apk\UuidGenerator;
use App\Entity\Apk;
use App\Form\ApkFormType;
use App\Form\Dto\ApkData;
use App\Repository\ApkRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/apks', name: 'app_apk_')]
final class ApkController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ApkRepository $apkRepository,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('apk/index.html.twig', [
            'apks' => $this->apkRepository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $apk = new Apk();
        $dto = ApkData::fromEntity($apk);
        $form = $this->createForm(ApkFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->createdAt) {
            $apk->setCreatedAt($dto->createdAt);
            $this->entityManager->persist($apk);
            $this->entityManager->flush();
            $this->addFlash('success', 'Rekord APK został utworzony.');

            return $this->redirectToRoute('app_apk_show', ['uuid' => $apk->getUuid()]);
        }

        return $this->render('apk/form.html.twig', [
            'apk' => $apk,
            'form' => $form,
            'is_edit' => false,
        ]);
    }

    #[Route('/{uuid}', name: 'show', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET'])]
    public function show(#[MapEntity(id: 'uuid')] Apk $apk): Response
    {
        return $this->render('apk/show.html.twig', [
            'apk' => $apk,
        ]);
    }

    #[Route('/{uuid}/edit', name: 'edit', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['GET', 'POST'])]
    public function edit(#[MapEntity(id: 'uuid')] Apk $apk, Request $request): Response
    {
        $dto = ApkData::fromEntity($apk);
        $form = $this->createForm(ApkFormType::class, $dto);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $dto->createdAt) {
            $apk->setCreatedAt($dto->createdAt);
            $this->entityManager->flush();
            $this->addFlash('success', 'Rekord APK został zaktualizowany.');

            return $this->redirectToRoute('app_apk_show', ['uuid' => $apk->getUuid()]);
        }

        return $this->render('apk/form.html.twig', [
            'apk' => $apk,
            'form' => $form,
            'is_edit' => true,
        ]);
    }

    #[Route('/{uuid}/delete', name: 'delete', requirements: ['uuid' => UuidGenerator::PATTERN], methods: ['POST'])]
    public function delete(#[MapEntity(id: 'uuid')] Apk $apk): Response
    {
        try {
            $this->entityManager->remove($apk);
            $this->entityManager->flush();
            $this->addFlash('success', 'Rekord APK został usunięty.');
        } catch (ForeignKeyConstraintViolationException) {
            $this->addFlash('error', 'Nie można usunąć rekordu APK, ponieważ ma powiązane odpowiedzi.');

            return $this->redirectToRoute('app_apk_show', ['uuid' => $apk->getUuid()]);
        }

        return $this->redirectToRoute('app_apk_index');
    }
}
