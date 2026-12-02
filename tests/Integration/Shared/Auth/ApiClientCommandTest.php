<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared\Auth;

use ApiClientCommand;
use CConsoleCommandRunner;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Tag\Tests\Support\YiiTestBootstrapper;

use function dirname;
use function ob_get_clean;
use function ob_start;

final class ApiClientCommandTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        YiiTestBootstrapper::boot();
        require_once dirname(__DIR__, 4) . '/app/commands/ApiClientCommand.php';
    }

    public function testResolveRequestNormalizesKebabCaseFlagsForNativeDispatcher(): void
    {
        $command = $this->makeCommand();
        $method = new ReflectionMethod($command, 'resolveRequest');

        /** @var array{0: string, 1: array<string, mixed>, 2: array<int, mixed>} $createResult */
        $createResult = $method->invoke($command, [
            'create',
            '--name=br-nham',
            '--scopes=foods.requests:write',
            '--allowed-schools=28000001,28000002',
            '--tenant=test',
        ]);

        self::assertSame('create', $createResult[0]);
        self::assertSame('br-nham', $createResult[1]['name']);
        self::assertSame('foods.requests:write', $createResult[1]['scopes']);
        self::assertSame('28000001,28000002', $createResult[1]['allowedSchools']);
        self::assertSame('test', $createResult[1]['tenant']);

        /** @var array{0: string, 1: array<string, mixed>, 2: array<int, mixed>} $revokeResult */
        $revokeResult = $method->invoke($command, [
            'revoke',
            '--client-id=11111111-2222-4333-8444-555555555555',
            '--tenant=test',
        ]);

        self::assertSame('revoke', $revokeResult[0]);
        self::assertSame('11111111-2222-4333-8444-555555555555', $revokeResult[1]['clientId']);
        self::assertSame('test', $revokeResult[1]['tenant']);
    }

    public function testFailsClosedWhenAllowedSchoolsIsFlaggedWithoutValueOrEmpty(): void
    {
        $command = $this->makeCommand();

        foreach ([true, '', '   '] as $badAllowedSchools) {
            ob_start();
            $exitCode = $command->actionCreate('cliente-teste', 'foods.requests:write', 'test', $badAllowedSchools);
            $output = (string) ob_get_clean();

            self::assertSame(1, $exitCode, 'Opção --allowed-schools vazia ou booleana deve falhar fechada.');
            self::assertStringContainsString('--allowed-schools', $output);
        }
    }

    public function testFailsClosedWhenTenantIsBooleanOrInvalid(): void
    {
        $command = $this->makeCommand();

        foreach ([true, '', '   ', 'demo.tag.ong.br', '../etc', 'a;drop'] as $badTenant) {
            ob_start();
            $exitCode = $command->actionList($badTenant);
            $output = (string) ob_get_clean();

            self::assertSame(1, $exitCode, 'Tenant malformado ou booleano deve falhar fechado.');
            self::assertStringContainsString('Erro:', $output);
        }
    }

    private function makeCommand(): ApiClientCommand
    {
        $command = new ApiClientCommand('apiclient', new CConsoleCommandRunner());
        $command->init();

        return $command;
    }
}
