<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Tlenoble\CoreBundle\Menu\AsMenuItem;
use Tlenoble\CoreBundle\Security\Permission\AsPermission;

#[Route('/admin/reports', name: 'test_reports_')]
final class ReportController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    #[AsMenuItem(label: 'Sales reports', group: 'analytics', icon: 'list', permission: 'ROLE_SUPER_ADMIN')]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function index(): Response
    {
        return new Response('reports');
    }

    #[Route('/export', name: 'export', methods: ['GET'])]
    #[AsPermission('report.export', label: 'Export the reports', group: 'reports')]
    #[IsGranted('report.export')]
    public function export(): Response
    {
        return new Response('export');
    }
}
