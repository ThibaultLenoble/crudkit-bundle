<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Ui;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back-office home page (the dashboard arrives with the interface, step 4).
 */
final class HomeController extends AbstractController
{
    public function __invoke(): Response
    {
        return $this->render('@CrudKit/home.html.twig');
    }
}
