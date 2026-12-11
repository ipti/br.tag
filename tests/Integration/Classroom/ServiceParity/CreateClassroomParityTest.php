<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\ServiceParity;

use ReflectionMethod;
use Tag\Classroom\Application\CreateClassroomInput;
use Tag\Classroom\Application\CreateClassroomService;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Infrastructure\Yii\ContainerFactory;
use Tag\Tests\Integration\Classroom\GoldenMaster\ClassroomGoldenMasterTestCase;
use Tag\Tests\Integration\Classroom\GoldenMaster\LegacyCreateClassroomRunner;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder;
use Throwable;

use function array_fill;
use function array_keys;
use function array_replace;
use function count;
use function dirname;
use function file_get_contents;
use function is_array;
use function json_decode;
use function json_encode;
use function ksort;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;

use const E_DEPRECATED;
use const E_USER_DEPRECATED;
use const JSON_THROW_ON_ERROR;

/**
 * Paridade do `CreateClassroomService` (R4-CLASSROOM-10) com o golden master de criar turma (R4-CLASSROOM-05).
 *
 * Roda o service, pelo container, com o mesmo dataset e os mesmos POSTs do golden master, serializa o que foi gravado
 * do mesmo jeito (as funcoes de serializacao sao as do `LegacyCreateClassroomRunner`, chamadas por reflexao para nao
 * duplicar nem alterar o runner) e compara, cenario a cenario, com `create.snapshot.json` (somente leitura), exceto o
 * que estiver em `create.accepted-divergences.json` (decisao humana registrada la).
 */
final class CreateClassroomParityTest extends ClassroomGoldenMasterTestCase
{
    private const string SNAPSHOT = 'tests/_data/classroom-golden-master/create.snapshot.json';

    private const string DIVERGENCES = 'tests/_data/classroom-golden-master/create.accepted-divergences.json';

    public function testServiceMatchesTheGoldenMasterExceptAcceptedDivergences(): void
    {
        $dataset = (new ClassroomGoldenMasterDatasetBuilder($this->db()))->buildCreateDataset();
        $this->openSession($dataset['schoolInepId'], $dataset['userId'], $dataset['schoolYear']);

        $serializer = new LegacyCreateClassroomRunner($dataset['schoolInepId'], $dataset['labels']);
        $user = new UserContext($dataset['userId'], false, $dataset['schoolInepId'], $dataset['schoolYear'], ['admin'], []);
        $service = ContainerFactory::create()->get(CreateClassroomService::class);

        $actual = [];
        foreach ($dataset['scenarios'] as $index => $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            $actual[$key] = $this->runScenario($service, $user, $serializer, $scenario, sprintf('turma-%d', $index + 1));
        }
        ksort($actual);

        $expected = $this->expectedWithAcceptedDivergences();

        self::assertSame(array_keys($expected), array_keys($actual), 'Os cenarios do service precisam ser os do snapshot.');
        foreach ($expected as $key => $expectedScenario) {
            self::assertSame($expectedScenario, $this->normalize($actual[$key]), "Divergencia nao aceita no cenario {$key}.");
        }
    }

    public function testEveryAcceptedDivergenceIsDocumentedAndBelongsToASnapshotScenario(): void
    {
        $snapshot = $this->readJson(self::SNAPSHOT);
        $divergences = $this->readJson(self::DIVERGENCES);
        $accepted = $divergences['divergences'] ?? null;
        self::assertIsArray($accepted);

        foreach ($accepted as $key => $divergence) {
            self::assertArrayHasKey($key, $snapshot, "A divergencia {$key} nao existe no snapshot.");
            self::assertIsArray($divergence);
            self::assertNotEmpty($divergence['reason'] ?? null, "A divergencia {$key} precisa de motivo.");
            self::assertStringContainsString('decisão do usuário', (string) ($divergence['decision'] ?? ''), "A divergencia {$key} precisa registrar a decisao.");
            self::assertIsArray($divergence['newResult'] ?? null, "A divergencia {$key} precisa do resultado novo.");
        }
    }

    /**
     * @param array<string, mixed> $scenario
     *
     * @return array<string, mixed>
     */
    private function runScenario(
        CreateClassroomService $service,
        UserContext $user,
        LegacyCreateClassroomRunner $serializer,
        array $scenario,
        string $classroomLabel,
    ): array {
        /** @var array<string, mixed> $post */
        $post = $scenario['post'];
        /** @var string $className */
        $className = $scenario['className'];

        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return true;
            }
            $warnings[] = $message;

            return true;
        });

        $exception = null;
        $result = null;
        try {
            $result = $service->handle(CreateClassroomInput::fromArray($post), $user);
        } catch (Throwable $e) {
            $exception = ['class' => $e::class, 'message' => $e->getMessage()];
        } finally {
            restore_error_handler();
        }

        $created = $result !== null && $result->wasCreated();
        $classroomRow = $this->callSerializer($serializer, 'classroomRow', $className);

        $classroomErrors = $result === null ? [] : $result->errors;
        ksort($classroomErrors);
        $teachingDataErrors = [];
        foreach ($result === null ? [] : $result->teachingDataErrors as $errors) {
            ksort($errors);
            $teachingDataErrors[] = $errors;
        }
        if ($created) {
            // O service nao devolve erros de vinculo quando cria (todos foram validados e passaram); o legado os
            // registrava como uma lista vazia por vinculo postado.
            $postedAssignments = json_decode((string) ($post['teachingData'] ?? '[]'), true, 512, JSON_THROW_ON_ERROR);
            $teachingDataErrors = array_fill(0, is_array($postedAssignments) ? count($postedAssignments) : 0, []);
        }

        $classroomId = is_array($classroomRow) ? (int) $classroomRow['id'] : null;

        return [
            'rule' => $scenario['rule'],
            'result' => [
                'exception' => $exception,
                'flash' => $created && $result !== null ? [(string) $result->flash => (string) $result->message] : [],
                'redirect' => $created ? 'index' : null,
                'rendered_without_redirect' => !$created,
                'warnings' => $warnings,
            ],
            'classroom' => is_array($classroomRow) ? $this->callSerializer($serializer, 'maskClassroom', $classroomRow, $classroomLabel) : null,
            'classroom_errors' => $classroomErrors,
            'teaching_data_errors' => $teachingDataErrors,
            'instructor_teaching_data' => $classroomId === null ? [] : $this->callSerializer($serializer, 'teachingDataRows', $classroomId, $classroomLabel),
            'teaching_matrixes' => $classroomId === null ? [] : $this->callSerializer($serializer, 'teachingMatrixRows', $classroomId),
            'classroom_vs_grade_rules' => $classroomId === null ? [] : $this->callSerializer($serializer, 'gradeRuleRows', $classroomId, $classroomLabel),
            'log' => $this->callSerializer($serializer, 'logRows', $classroomId, $classroomLabel),
        ];
    }

    private function callSerializer(LegacyCreateClassroomRunner $serializer, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($serializer, $method))->invoke($serializer, ...$arguments);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function expectedWithAcceptedDivergences(): array
    {
        $snapshot = $this->readJson(self::SNAPSHOT);
        $divergences = $this->readJson(self::DIVERGENCES)['divergences'] ?? [];
        self::assertIsArray($divergences);

        foreach ($divergences as $key => $divergence) {
            self::assertIsArray($divergence);
            self::assertArrayHasKey($key, $snapshot);
            self::assertIsArray($snapshot[$key]);
            self::assertIsArray($divergence['newResult']);
            $snapshot[$key] = array_replace($snapshot[$key], $divergence['newResult']);
        }

        ksort($snapshot);

        /** @var array<string, array<string, mixed>> $snapshot */
        return $snapshot;
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $relativePath): array
    {
        $contents = file_get_contents(dirname(__DIR__, 4) . '/' . $relativePath);
        self::assertIsString($contents, "Arquivo ausente: {$relativePath}");
        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * Passa pelo JSON para ficar no mesmo formato do snapshot lido do arquivo.
     *
     * @param array<string, mixed> $scenario
     *
     * @return array<string, mixed>
     */
    private function normalize(array $scenario): array
    {
        /** @var array<string, mixed> $normalized */
        $normalized = json_decode(json_encode($scenario, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        return $normalized;
    }
}
