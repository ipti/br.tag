<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Tooling;

use PHPUnit\Framework\TestCase;
use Tag\Scripts\TaskScope\CardValidator;
use Tag\Scripts\TaskScope\GlobMatcher;
use Tag\Scripts\TaskScope\ScopeChecker;
use Tag\Scripts\TaskScope\TaskCardParser;
use Tag\Scripts\TaskScope\TaskScopeRunner;

use function dirname;
use function getenv;
use function implode;
use function putenv;

final class TaskScopeTest extends TestCase
{
    public function testGlobMatcherSupportsDoubleStarSingleStarAndExactPaths(): void
    {
        self::assertTrue(GlobMatcher::matches('composer.json', 'composer.json'));
        self::assertFalse(GlobMatcher::matches('composer.json', 'sub/composer.json'));

        // ** casa qualquer profundidade
        self::assertTrue(GlobMatcher::matches('app/modules/systemadmin/views/**', 'app/modules/systemadmin/views/index.php'));
        self::assertTrue(GlobMatcher::matches('app/modules/systemadmin/views/**', 'app/modules/systemadmin/views/sub/deep/form.php'));
        self::assertTrue(GlobMatcher::matches('app/modules/**/views/**', 'app/modules/views/a.php'));
        self::assertTrue(GlobMatcher::matches('app/modules/**/views/**', 'app/modules/foods/views/default/index.php'));
        self::assertFalse(GlobMatcher::matches('app/modules/systemadmin/views/**', 'app/modules/other/views/index.php'));

        // * casa apenas dentro de um segmento
        self::assertTrue(GlobMatcher::matches('app/modules/*/models/*.php', 'app/modules/foods/models/Food.php'));
        self::assertFalse(GlobMatcher::matches('app/modules/*/models/*.php', 'app/modules/foods/sub/models/Food.php'));
        self::assertFalse(GlobMatcher::matches('app/modules/*/models/*.php', 'app/modules/foods/models/sub/Food.php'));

        // Normalizacao de barras Windows
        self::assertTrue(GlobMatcher::matches('scripts/lib/TaskScope/**', 'scripts\\lib\\TaskScope\\GlobMatcher.php'));
    }

    public function testScopeCheckerEnforcesForbiddenPrecedenceOwnCardAndRenamePaths(): void
    {
        $repoRoot = dirname(__DIR__, 3);
        $cardFile = $repoRoot . '/tests/_data/task-scope/valid/R1-fundacao/R1-VALID-01.md';

        $parser = new TaskCardParser();
        $card = $parser->parseFile($cardFile, $repoRoot);
        self::assertNull($card->parseError);

        $checker = new ScopeChecker();

        // Arquivos dentro do write_scope + o proprio arquivo do card sao permitidos.
        $allowed = $checker->check($card, [
            'scripts/check-task-scope',
            'scripts/lib/TaskScope/GlobMatcher.php',
            'app/modules/foods/models/Food.php',
            'tests/_data/task-scope/valid/R1-fundacao/R1-VALID-01.md',
        ]);
        self::assertSame([], $allowed);

        // forbidden tem precedencia sobre write_scope (composer.json esta em ambos no fixture).
        // Rename (--no-renames) entrega origem e destino; origem fora de escopo deve falhar.
        $violations = $checker->check($card, [
            'composer.json',
            'app/modules/forbidden/Secret.php',
            'scripts/old-outside-scope.php',
            'scripts/lib/TaskScope/NewName.php',
        ]);

        self::assertCount(3, $violations);
        self::assertSame('composer.json', $violations[0]->file);
        self::assertSame('composer.json', $violations[0]->matchedForbidden);

        self::assertSame('app/modules/forbidden/Secret.php', $violations[1]->file);
        self::assertSame('app/modules/forbidden/**', $violations[1]->matchedForbidden);

        self::assertSame('scripts/old-outside-scope.php', $violations[2]->file);
        self::assertNull($violations[2]->matchedForbidden);
        self::assertSame('scripts/check-task-scope', $violations[2]->closestGlob);
    }

    public function testBranchOutsideTaskPatternReturnsNullAndExitsZero(): void
    {
        self::assertSame('R1-AGT-02', ScopeChecker::extractCardIdFromBranch('task/R1-AGT-02'));
        self::assertSame('R4-CLASSDIARY', ScopeChecker::extractCardIdFromBranch('task/R4-CLASSDIARY'));
        self::assertNull(ScopeChecker::extractCardIdFromBranch('docs/plano-modernizacao'));
        self::assertNull(ScopeChecker::extractCardIdFromBranch('feat/alguma-coisa'));
        self::assertNull(ScopeChecker::extractCardIdFromBranch('main'));

        $runner = new TaskScopeRunner();
        $result = $runner->run(['check-task-scope', '--branch=docs/plano-modernizacao'], dirname(__DIR__, 3));

        self::assertSame(0, $result['exitCode']);
        self::assertStringContainsString('sem card associado', $result['stdout']);
        self::assertSame('', $result['stderr']);
    }

    public function testCardValidatorAcceptsValidFixtures(): void
    {
        $repoRoot = dirname(__DIR__, 3);
        $validDir = $repoRoot . '/tests/_data/task-scope/valid';

        $validator = new CardValidator();
        $errors = $validator->validateDirectory($validDir, $repoRoot);

        self::assertSame([], $errors);
    }

    public function testCardValidatorRejectsInvalidFixtures(): void
    {
        $repoRoot = dirname(__DIR__, 3);
        $invalidDir = $repoRoot . '/tests/_data/task-scope/invalid';

        $validator = new CardValidator();
        $errors = $validator->validateDirectory($invalidDir, $repoRoot);
        $joined = implode("\n", $errors);

        self::assertNotEmpty($errors);
        self::assertStringContainsString('R1-MISSING-01.md: campos obrigatorios ausentes no frontmatter: acceptance', $joined);
        self::assertStringContainsString("R1-MISSING-01.md: secao obrigatoria ausente: '## Handoff'", $joined);
        self::assertStringContainsString("R1-BAD-01.md: campo 'id' ('R1-WRONG-ID-99') difere do nome do arquivo ('R1-BAD-01')", $joined);
        self::assertStringContainsString("R1-BAD-01.md: campo 'release' ('R2') difere do prefixo da pasta ('R1')", $joined);
        self::assertStringContainsString("R1-BAD-01.md: valor invalido para 'type': 'invalido'", $joined);
        self::assertStringContainsString("R1-BAD-01.md: dependencia inexistente em 'depends_on': R9-INEXISTENTE-01", $joined);
        self::assertStringContainsString("R1-BAD-01.md: campo 'write_scope' nao pode conter caminho absoluto: /etc/passwd", $joined);
    }

    public function testCardValidatorRejectsWrongFieldOrderExtraFieldAndEmptyLists(): void
    {
        $parser = new TaskCardParser();
        $card = $parser->parseContent(
            <<<'MD'
---
title: "Ordem errada (title antes de id)"
id: R1-ORDER-01
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-qa]
status: pronto
depends_on: []
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md"
write_scope: []
read_only: []
forbidden: []
acceptance: []
extra_invalido: true
---

## Contexto
x

## Objetivo
x

## Passos
x

## Fora de escopo
x

## Critérios de aceite
x

## Como verificar
x

## Handoff
x
MD,
            '/repo/.agents/tasks/R1-fundacao/R1-ORDER-01.md',
            '.agents/tasks/R1-fundacao/R1-ORDER-01.md'
        );

        $validator = new CardValidator($parser);
        $errors = $validator->validateCards([$card]);
        $joined = implode("\n", $errors);

        self::assertStringContainsString('campos desconhecidos no frontmatter: extra_invalido', $joined);
        self::assertStringContainsString("campo 'write_scope' nao pode ser vazio", $joined);
        self::assertStringContainsString("campo 'acceptance' nao pode ser vazio", $joined);

        // Tambem valida deteccao especifica de ordem incorreta quando os 18 campos estao presentes.
        $wrongOrderCard = $parser->parseContent(
            <<<'MD'
---
title: "Ordem errada"
id: R1-ORDER-02
release: R1
module: plataforma
type: fundacao
skill: tag-task-runner
agents: [tag-qa]
status: pronto
depends_on: []
size: P
risk: baixo
human_review: recomendada
jira: ""
plan_ref: "docs/arquitetura/plano-modernizacao.md"
write_scope:
  - scripts/**
read_only: []
forbidden: []
acceptance:
  - "ok"
---

## Contexto
x

## Objetivo
x

## Passos
x

## Fora de escopo
x

## Critérios de aceite
x

## Como verificar
x

## Handoff
x
MD,
            '/repo/.agents/tasks/R1-fundacao/R1-ORDER-02.md',
            '.agents/tasks/R1-fundacao/R1-ORDER-02.md'
        );

        $orderErrors = $validator->validateCards([$wrongOrderCard]);
        self::assertSame(
            ['.agents/tasks/R1-fundacao/R1-ORDER-02.md: ordem dos campos no frontmatter difere do modelo _TEMPLATE.md'],
            $orderErrors
        );
    }

    public function testRunnerFailsClosedWhenGitOrTasksDirIsMissing(): void
    {
        $runner = new TaskScopeRunner();

        $missingTasks = $runner->run(['check-task-scope', '--validate-cards', '--root=/tmp/nonexistent-tag-root'], '/tmp');
        self::assertSame(1, $missingTasks['exitCode']);
        self::assertStringContainsString('Diretorio de cards nao encontrado', $missingTasks['stderr']);

        $previousHeadRef = getenv('GITHUB_HEAD_REF');
        putenv('GITHUB_HEAD_REF');
        try {
            $missingGit = $runner->run(['check-task-scope', '--root=/tmp'], '/tmp');
            self::assertSame(1, $missingGit['exitCode']);
            self::assertStringContainsString('nao foi possivel determinar a branch atual', $missingGit['stderr']);
        } finally {
            if ($previousHeadRef !== false) {
                putenv('GITHUB_HEAD_REF=' . $previousHeadRef);
            }
        }
    }
}
