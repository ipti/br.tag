<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use DI\Container;
use DI\ContainerBuilder;
use Tag\Classroom\Application\ClassroomAuditLog;
use Tag\Classroom\Infrastructure\Yii\YiiClassroomAuditLog;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Http\ExceptionReporter;
use Tag\Shared\Infrastructure\Sentry\SentryExceptionReporter;

use function DI\create;
use function DI\factory;
use function md5;
use function substr;

/**
 * Monta o container PHP-DI com as definições do núcleo Shared.
 *
 * Não depende de uma aplicação Yii em execução (as classes de Infrastructure só chamam `Yii::app()` quando são
 * usadas), então os testes unitários também o constroem. Os services de `app/src` não precisam de definição:
 * o autowiring resolve as dependências pelos tipos do construtor.
 */
final class ContainerFactory
{
    /**
     * @param string|null $compilationPath pasta onde o PHP-DI grava o container compilado (produção); null desliga
     */
    public static function create(?string $compilationPath = null): Container
    {
        $builder = new ContainerBuilder();
        $builder->useAutowiring(true);
        $builder->useAttributes(false);

        if ($compilationPath !== null) {
            // O nome da classe compilada muda com a pasta: o PHP não declara duas classes com o mesmo nome, e assim
            // dois containers compilados (por exemplo, de versões diferentes) convivem no mesmo processo.
            $builder->enableCompilation($compilationPath, 'CompiledContainer' . substr(md5($compilationPath), 0, 12));
        }

        // `create()` (sem autowiring) usa os valores padrão dos construtores: as classes de Infrastructure
        // resolvem `Yii::app()` sozinhas, no momento do uso.
        $builder->addDefinitions([
            TransactionManager::class => create(YiiTransactionManager::class),
            ExceptionReporter::class => create(SentryExceptionReporter::class),
            UserContextFactory::class => create(UserContextFactory::class),
            UserContext::class => factory([UserContextFactory::class, 'create']),
            ClassroomAuditLog::class => create(YiiClassroomAuditLog::class),
        ]);

        return $builder->build();
    }
}
