<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Ui;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back-office home page: the dashboard widgets, then one tile per menu entry unless
 * `crud_kit.dashboard.menu_tiles` is false.
 */
final class HomeController extends AbstractController
{
    public function __construct(
        #[Autowire(param: 'crud_kit.dashboard.menu_tiles')]
        private readonly bool $menuTiles,
    ) {
    }

    public function __invoke(): Response
    {
        return $this->render('@CrudKit/home.html.twig', ['menu_tiles' => $this->menuTiles]);
    }
}
