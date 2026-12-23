<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Controller\Ui;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back-office home page (the dashboard arrives with the interface, step 4).
 */
final class HomeController extends AbstractController
{
    public function __invoke(): Response
    {
        $response = $this->render('@TlenobleCore/home.html.twig');
        $response->setPrivate();

        return $response;
    }
}
