<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Dashboard\Services\DashboardService;

final class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $servico)
    {
    }

    /** @param array<string, string> $params */
    public function inicio(Request $request, array $params): Response
    {
        return $this->redirect('/painel');
    }

    /** @param array<string, string> $params */
    public function painel(Request $request, array $params): Response
    {
        return $this->render('dashboard::painel', ['titulo' => 'Painel', 'menu' => 'painel', 'i' => $this->servico->indicadores()]);
    }
}
