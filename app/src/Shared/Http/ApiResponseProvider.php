<?php

declare(strict_types=1);

namespace Tag\Shared\Http;

/**
 * Contrato opcional para controllers da API (ex.: `ApiController` no R3-API-02) exporem a resposta
 * preparada durante a action para que a `ApiWebApplication` a emita após `$controller->run()`.
 */
interface ApiResponseProvider
{
    public function pendingApiResponse(): ?ApiResponse;
}
