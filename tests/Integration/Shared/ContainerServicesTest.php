<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tag\Shared\Infrastructure\Yii\ContainerFactory;

use function dirname;
use function str_contains;
use function str_ends_with;
use function str_replace;
use function substr;

/**
 * Resolve no container todas as classes `*Service` de `app/src/<Contexto>/Application/`.
 *
 * Pega dependência quebrada (parâmetro de construtor sem tipo, interface sem implementação, classe que não carrega)
 * antes de o service ir para uma action. Enquanto não houver nenhum service, o teste passa vazio e já cobre os
 * próximos, sem precisar de alteração: a descoberta é por pasta.
 */
final class ContainerServicesTest extends TestCase
{
    public function testEveryApplicationServiceIsResolvedByTheContainer(): void
    {
        $container = ContainerFactory::create();
        $resolved = [];

        foreach ($this->discoverServices() as $class) {
            self::assertTrue(class_exists($class), "A classe {$class} deveria carregar pelo autoload do Composer.");
            $resolved[] = $container->get($class)::class;
        }

        self::assertSame($this->discoverServices(), $resolved, 'Todo service descoberto foi resolvido pelo container.');
    }

    /**
     * @return list<class-string>
     */
    private function discoverServices(): array
    {
        $root = dirname(__DIR__, 3) . '/app/src';
        $services = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            if (!str_ends_with($path, 'Service.php') || !str_contains($path, '/Application/')) {
                continue;
            }

            /** @var class-string $class */
            $class = 'Tag\\' . str_replace('/', '\\', substr($path, strlen($root) + 1, -4));
            $services[] = $class;
        }

        sort($services);

        return $services;
    }
}
