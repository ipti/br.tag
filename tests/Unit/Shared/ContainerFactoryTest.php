<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Http\ExceptionMapper;
use Tag\Shared\Http\ExceptionReporter;
use Tag\Shared\Infrastructure\Sentry\SentryExceptionReporter;
use Tag\Shared\Infrastructure\Yii\ContainerFactory;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;

use function is_dir;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class ContainerFactoryTest extends TestCase
{
    private ?string $compilationPath = null;

    protected function tearDown(): void
    {
        if ($this->compilationPath !== null && is_dir($this->compilationPath)) {
            $items = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->compilationPath, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($this->compilationPath);
        }

        $this->compilationPath = null;
        parent::tearDown();
    }

    public function testBindsTheSharedInterfacesToTheirImplementations(): void
    {
        $container = ContainerFactory::create();

        self::assertInstanceOf(YiiTransactionManager::class, $container->get(TransactionManager::class));
        self::assertInstanceOf(SentryExceptionReporter::class, $container->get(ExceptionReporter::class));
        self::assertInstanceOf(UserContextFactory::class, $container->get(UserContextFactory::class));
    }

    public function testAutowiresClassesThatDependOnTheBoundInterfaces(): void
    {
        $container = ContainerFactory::create();

        // ExceptionMapper não tem definição: o autowiring resolve o ExceptionReporter pelo tipo do construtor.
        self::assertInstanceOf(ExceptionMapper::class, $container->get(ExceptionMapper::class));
    }

    public function testReturnsTheSameInstanceWithinTheSameContainer(): void
    {
        $container = ContainerFactory::create();

        self::assertSame($container->get(ExceptionMapper::class), $container->get(ExceptionMapper::class));
    }

    public function testCompiledContainerResolvesTheSameDefinitions(): void
    {
        // Em produção o container é compilado; a pasta não existe e o PHP-DI precisa criá-la.
        $this->compilationPath = sys_get_temp_dir() . '/tag-di-test-' . uniqid('', true);

        $container = ContainerFactory::create($this->compilationPath);

        self::assertInstanceOf(YiiTransactionManager::class, $container->get(TransactionManager::class));
        self::assertInstanceOf(ExceptionMapper::class, $container->get(ExceptionMapper::class));
        self::assertInstanceOf(UserContextFactory::class, $container->get(UserContextFactory::class));
        self::assertDirectoryExists($this->compilationPath);
    }
}
