<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use DI\Container;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tag\Shared\Http\ExceptionMapper;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Tests\Support\YiiTestBootstrapper;
use Yii;

use function is_dir;
use function mkdir;
use function rmdir;
use function scandir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class ContainerComponentTest extends TestCase
{
    private ?string $runtimePath = null;

    private ?string $originalRuntimePath = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        YiiTestBootstrapper::boot();
    }

    protected function tearDown(): void
    {
        if ($this->originalRuntimePath !== null) {
            Yii::app()->setRuntimePath($this->originalRuntimePath);
        }

        if ($this->runtimePath !== null && is_dir($this->runtimePath)) {
            $items = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->runtimePath, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($this->runtimePath);
        }

        $this->runtimePath = null;
        $this->originalRuntimePath = null;
        parent::tearDown();
    }

    public function testBuildsTheContainerLazilyAndOnlyOnce(): void
    {
        $component = new ContainerComponent();

        self::assertInstanceOf(Container::class, $component->getContainer());
        self::assertSame($component->getContainer(), $component->getContainer());
    }

    public function testGetReturnsAnInstanceOfTheRequestedClass(): void
    {
        $component = new ContainerComponent();

        self::assertInstanceOf(ExceptionMapper::class, $component->get(ExceptionMapper::class));
    }

    public function testDoesNotCompileByDefault(): void
    {
        $this->useTemporaryRuntimePath();

        (new ContainerComponent())->get(ExceptionMapper::class);

        self::assertDirectoryDoesNotExist($this->runtimePath() . '/di');
    }

    public function testCompilesIntoAFolderPerCacheKeyUnderTheRuntimePath(): void
    {
        $this->useTemporaryRuntimePath();

        $first = new ContainerComponent();
        $first->compile = true;
        $first->cacheKey = '3.15.6-abc123';
        $second = new ContainerComponent();
        $second->compile = true;
        $second->cacheKey = '3.15.7-def456';

        self::assertInstanceOf(ExceptionMapper::class, $first->get(ExceptionMapper::class));
        self::assertInstanceOf(ExceptionMapper::class, $second->get(ExceptionMapper::class));

        $folders = scandir($this->runtimePath() . '/di');
        self::assertIsArray($folders);
        self::assertContains('3.15.6-abc123', $folders, 'Cada versão compila na própria pasta.');
        self::assertContains('3.15.7-def456', $folders);
    }

    public function testCacheKeyCannotEscapeTheCompilationFolder(): void
    {
        $this->useTemporaryRuntimePath();

        $component = new ContainerComponent();
        $component->compile = true;
        $component->cacheKey = '../../etc/evil';

        self::assertInstanceOf(ExceptionMapper::class, $component->get(ExceptionMapper::class));

        $folders = scandir($this->runtimePath() . '/di');
        self::assertIsArray($folders);
        self::assertContains('.._.._etc_evil', $folders, 'As barras da chave viram sublinhado.');
        self::assertDirectoryDoesNotExist($this->runtimePath() . '/etc');
    }

    private function useTemporaryRuntimePath(): void
    {
        $this->runtimePath = sys_get_temp_dir() . '/tag-runtime-' . uniqid('', true);
        mkdir($this->runtimePath);
        $this->originalRuntimePath = Yii::app()->getRuntimePath();
        Yii::app()->setRuntimePath($this->runtimePath);
    }

    private function runtimePath(): string
    {
        self::assertNotNull($this->runtimePath);

        return $this->runtimePath;
    }
}
