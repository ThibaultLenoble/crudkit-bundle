<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PageController extends AbstractController
{
    #[Route('/page', name: 'test_page', methods: ['GET'])]
    public function page(): Response
    {
        return $this->render('page.html.twig');
    }

    #[Route('/page/embeddable', name: 'test_page_embeddable', methods: ['GET'])]
    public function embeddable(): Response
    {
        return new Response('embeddable', headers: ['X-Frame-Options' => 'SAMEORIGIN']);
    }
}
