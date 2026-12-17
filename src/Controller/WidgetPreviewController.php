<?php

declare(strict_types=1);

namespace App\Controller;

use App\Apk\TariffProvider;
use App\Enum\SourceType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

final class WidgetPreviewController extends AbstractController
{
    private readonly string $widgetBaseUrl;

    public function __construct(
        #[Autowire('%apk.widget_base_url%')]
        string $widgetBaseUrl,
        private readonly TariffProvider $tariffProvider,
    ) {
        $this->widgetBaseUrl = rtrim($widgetBaseUrl, '/');
    }

    #[Route('/widget-preview', name: 'app_widget_preview', methods: ['GET'])]
    public function defaultPreview(
        #[MapQueryParameter] string $type = 'travel',
    ): Response {
        $sourceType = 'resignation' === $type ? SourceType::DIRECT_RESIGNATION : SourceType::DIRECT;

        return $this->redirectToRoute('app_widget_preview_apk', [
            'tariffId' => 46,
            'sourceType' => $sourceType->name,
        ]);
    }

    #[Route(
        '/widget-preview/{tariffId}/{sourceType}',
        name: 'app_widget_preview_apk',
        requirements: [
            'tariffId' => '\d+',
            'sourceType' => SourceType::ROUTE_PATTERN,
        ],
        methods: ['GET'],
    )]
    public function preview(
        int $tariffId,
        string $sourceType,
        #[MapQueryParameter] bool $embed = false,
    ): Response {
        $resolvedSourceType = SourceType::fromName($sourceType) ?? throw $this->createNotFoundException();
        $tariff = $this->tariffProvider->find($tariffId);

        return $this->render('widget_preview/index.html.twig', [
            'tariff_id' => $tariffId,
            'tariff' => $tariff,
            'source_type' => $resolvedSourceType,
            'embed' => $embed,
            'angular_base_url' => $this->widgetBaseUrl,
            'script_url' => $this->generateUrl('app_widget_preview_local_script', [
                'tariffId' => $tariffId,
                'sourceType' => $resolvedSourceType->name,
            ]),
        ]);
    }

    #[Route(
        '/widget-preview/local-script/{tariffId}/{sourceType}.js',
        name: 'app_widget_preview_local_script',
        requirements: [
            'tariffId' => '\d+',
            'sourceType' => SourceType::ROUTE_PATTERN,
        ],
        methods: ['GET'],
    )]
    public function localScript(int $tariffId, string $sourceType): Response
    {
        $resolvedSourceType = SourceType::fromName($sourceType) ?? throw $this->createNotFoundException();

        return $this->render(
            'widget_preview/local_script.js.twig',
            [
                'angular_base_url' => $this->widgetBaseUrl,
                'tariff_id' => $tariffId,
                'source_type' => $resolvedSourceType->name,
            ],
            new Response(headers: [
                'Content-Type' => 'application/javascript; charset=utf-8',
            ]),
        );
    }

    // Angular dev server resolves lazy chunks against the current page directory because publicPath is empty.
    #[Route(
        '/widget-preview/{tariffId}/{chunk}',
        name: 'app_widget_preview_nested_chunk',
        requirements: [
            'tariffId' => '\d+',
            'chunk' => '[^/]+\.(?:js|js\.map|css|css\.map|woff2?|ttf|eot|svg|png)',
        ],
        methods: ['GET'],
        priority: -100,
        env: 'dev',
    )]
    #[Route(
        '/{chunk}',
        name: 'app_widget_preview_local_chunk',
        requirements: ['chunk' => '[^/]+\.(?:js|js\.map|css|css\.map|woff2?|ttf|eot|svg|png)'],
        methods: ['GET'],
        priority: -100,
        env: 'dev',
    )]
    public function localChunk(string $chunk, Request $request): Response
    {
        return $this->redirectToLocalAngular('/'.$chunk, $request);
    }

    #[Route(
        '/widget-preview/{tariffId}/assets/{path}',
        name: 'app_widget_preview_nested_asset',
        requirements: [
            'tariffId' => '\d+',
            'path' => '.+',
        ],
        methods: ['GET'],
        priority: -100,
        env: 'dev',
    )]
    #[Route(
        '/assets/{path}',
        name: 'app_widget_preview_local_asset',
        requirements: ['path' => '.+'],
        methods: ['GET'],
        priority: -100,
        env: 'dev',
    )]
    public function localAsset(string $path, Request $request): Response
    {
        return $this->redirectToLocalAngular('/assets/'.$path, $request);
    }

    private function redirectToLocalAngular(string $path, Request $request): Response
    {
        $query = $request->getQueryString();
        $url = $this->widgetBaseUrl.$path.(null !== $query ? '?'.$query : '');

        return $this->redirect($url, Response::HTTP_TEMPORARY_REDIRECT);
    }
}
