<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use Tag\Shared\Infrastructure\Yii\TagHttpRequest;

/**
 * TagHttpRequest com a rota e o arquivo de rotas isentas injetados: a rota de verdade vem do `urlManager`, que num app
 * de console de teste não tem uma requisição web para resolver.
 */
final class FakeCsrfRequest extends TagHttpRequest
{
    public string $route = 'site/login';

    public ?string $exemptFile = null;

    protected function currentRoute(): string
    {
        return $this->route;
    }

    protected function exemptRoutesFile(): string
    {
        return $this->exemptFile ?? parent::exemptRoutesFile();
    }
}
