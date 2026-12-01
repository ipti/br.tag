<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Infrastructure\Yii\PublicRoutes;

use function file_put_contents;
use function glob;
use function is_dir;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class PublicRoutesTest extends TestCase
{
    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/tag-public-routes-' . uniqid('', true);
        mkdir($this->directory, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testMatchesAnExactRouteIgnoringCaseAndSlashes(): void
    {
        $routes = new PublicRoutes(['Site/Login', 'enrollmentonline/enrollmentonlinestudentidentification/getCities']);

        self::assertTrue($routes->matches('site/login'));
        self::assertTrue($routes->matches('SITE/LOGIN'));
        self::assertTrue($routes->matches('/site/login/'));
        self::assertTrue($routes->matches('enrollmentonline/enrollmentonlinestudentidentification/getcities'));
    }

    public function testDoesNotMatchAnotherRoute(): void
    {
        $routes = new PublicRoutes(['site/login']);

        self::assertFalse($routes->matches('site/logout'));
        self::assertFalse($routes->matches('site'));
        self::assertFalse($routes->matches('site/login/extra'));
        self::assertFalse($routes->matches('admin/site/login'));
        self::assertFalse($routes->matches(''));
    }

    public function testAWildcardCoversExactlyOneSegment(): void
    {
        $routes = new PublicRoutes(['farmer/default/*']);

        self::assertTrue($routes->matches('farmer/default/index'));
        self::assertTrue($routes->matches('Farmer/Default/ActivateFarmers'));
        self::assertFalse($routes->matches('farmer/default'));
        self::assertFalse($routes->matches('farmer/default/index/extra'));
        self::assertFalse($routes->matches('farmer/other/index'));
    }

    public function testAWildcardOnARootControllerCoversItsActionsOnly(): void
    {
        $routes = new PublicRoutes(['site/*']);

        self::assertTrue($routes->matches('site/login'));
        self::assertFalse($routes->matches('administrator/index'));
        self::assertFalse($routes->matches('site/login/extra'));
    }

    public function testRemovesDuplicatesAndSortsTheRoutes(): void
    {
        $routes = new PublicRoutes(['site/login', 'Site/Error', 'site/login/', 'a/b/c']);

        self::assertSame(['a/b/c', 'site/error', 'site/login'], $routes->all());
    }

    public function testAnEmptyListMatchesNothing(): void
    {
        self::assertFalse((new PublicRoutes([]))->matches('site/login'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidRoutes(): array
    {
        return [
            'curinga sozinho' => ['*'],
            'um segmento só' => ['site'],
            'vazia' => [''],
            'só barras' => ['//'],
            'curinga no meio' => ['farmer/*/index'],
            'curinga no começo' => ['*/default/index'],
            'curinga junto de letras' => ['farmer/default/ind*'],
            'dois curingas' => ['farmer/*/*'],
            'espaço' => ['site/log in'],
            'ponto' => ['site/login.php'],
            'query' => ['site/login?x=1'],
            'caminho acima' => ['../site/login'],
            'quebra de linha no fim' => ["site/login
"],
        ];
    }

    #[DataProvider('invalidRoutes')]
    public function testRejectsAMalformedRoute(string $route): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PublicRoutes([$route]);
    }

    public function testLoadsEveryPhpFileOfADirectory(): void
    {
        file_put_contents($this->directory . '/site.php', "<?php return ['site/login', 'site/error'];");
        file_put_contents($this->directory . '/foods.php', "<?php return ['foods/foodrequest/updateAcceptedFoods'];");
        file_put_contents($this->directory . '/README.md', 'não é PHP e deve ser ignorado');

        $routes = PublicRoutes::fromDirectory($this->directory);

        self::assertSame(
            ['foods/foodrequest/updateacceptedfoods', 'site/error', 'site/login'],
            $routes->all(),
        );
        self::assertTrue($routes->matches('foods/foodrequest/updateAcceptedFoods'));
    }

    public function testLoadingTheSameDirectoryTwiceGivesTheSameRoutes(): void
    {
        file_put_contents($this->directory . '/site.php', "<?php return ['site/login'];");

        self::assertSame(
            PublicRoutes::fromDirectory($this->directory)->all(),
            PublicRoutes::fromDirectory($this->directory)->all(),
        );
    }

    public function testAnEmptyDirectoryFailsInsteadOfBecomingAnEmptyList(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Nenhum arquivo de rotas públicas');

        PublicRoutes::fromDirectory($this->directory);
    }

    public function testAMissingDirectoryFails(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PublicRoutes::fromDirectory($this->directory . '/nao-existe');
    }

    public function testAFileThatDoesNotReturnAListFails(): void
    {
        file_put_contents($this->directory . '/broken.php', "<?php return 'site/login';");

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('deve devolver uma lista');

        PublicRoutes::fromDirectory($this->directory);
    }

    public function testAFileWithANonTextRouteFails(): void
    {
        file_put_contents($this->directory . '/broken.php', '<?php return [123];');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('não é texto');

        PublicRoutes::fromDirectory($this->directory);
    }

    public function testAFileWithAMalformedRouteFailsInsteadOfBeingSkipped(): void
    {
        file_put_contents($this->directory . '/broken.php', "<?php return ['site/login', '*'];");

        $this->expectException(InvalidArgumentException::class);

        PublicRoutes::fromDirectory($this->directory);
    }
}
