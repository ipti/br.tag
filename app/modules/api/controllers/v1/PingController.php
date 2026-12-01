<?php

declare(strict_types=1);

namespace Tag\Api\Controllers\v1;

use Tag\Api\Controllers\ApiController;
use Tag\Shared\Http\ApiResponse;

/**
 * Endpoint autenticado de verificação do encadeamento da API (`GET /api/v1/ping`).
 *
 * Prova que o roteamento `api.php` -> `ApiWebApplication` -> `ApiModule` -> `ApiController`
 * funciona sem sessão, responde 401 sem token e 200 com claims válidas.
 */
final class PingController extends ApiController
{
    public function actionIndex(): ApiResponse
    {
        $user = $this->apiUser();
        $claims = $user->claims();

        return $this->renderJson([
            'status' => 'ok',
            'subject' => $claims?->subject,
            'kind' => $claims?->kind->value,
            'school' => $user->getState('school'),
            'year' => $user->getState('year'),
        ]);
    }
}
