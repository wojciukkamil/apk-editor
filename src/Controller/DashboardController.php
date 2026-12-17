<?php

declare(strict_types=1);

namespace App\Controller;

use App\Apk\TariffProvider;
use App\Repository\SurveyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    public function __construct(
        private readonly TariffProvider $tariffProvider,
        private readonly SurveyRepository $surveyRepository,
    ) {
    }

    #[Route('/', name: 'app_dashboard', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('dashboard/index.html.twig', [
            'tariffs' => $this->tariffProvider->all(),
            'surveys_by_key' => $this->surveyRepository->findPrimaryByTariffAndSourceType(),
            'php_version' => \PHP_VERSION,
            'symfony_version' => Kernel::VERSION,
        ]);
    }
}
