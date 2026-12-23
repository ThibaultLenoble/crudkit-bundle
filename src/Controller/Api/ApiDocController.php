<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Controller\Api;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Tlenoble\CoreBundle\Api\ApiReference;
use Tlenoble\CoreBundle\Api\OpenApiFactory;
use Tlenoble\CoreBundle\Security\Api\ApiDocsVoter;
use Tlenoble\CoreBundle\Ui\Menu\AsMenuItem;

/**
 * Documentation of the API in the back-office, rendered on the server (Swagger UI needs inline
 * styles, refused by the CSP). Built from the OpenAPI document of the user: they see only the
 * resources and operations they may use.
 */
#[Route('/api-docs', name: 'core_api_docs')]
#[IsGranted(ApiDocsVoter::ATTRIBUTE)]
final class ApiDocController extends AbstractController
{
    #[Route('', name: '', methods: ['GET'])]
    #[AsMenuItem(
        label: 'core.api.title',
        group: 'administration',
        order: 50,
        icon: 'code',
        permission: ApiDocsVoter::ATTRIBUTE,
        translationDomain: 'TlenobleCore',
        activeRoutePrefix: 'core_api_docs',
    )]
    public function index(ApiReference $reference): Response
    {
        $response = $this->render('@TlenobleCore/api/docs.html.twig', ['resources' => $reference->resources()]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    /**
     * The same OpenAPI document, for the session of the back-office (the API itself takes tokens).
     */
    #[Route('/openapi.json', name: '_json', methods: ['GET'])]
    public function document(OpenApiFactory $openApi): JsonResponse
    {
        $response = $this->json($openApi->create());
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('Content-Disposition', 'attachment; filename="openapi.json"');

        return $response;
    }
}
