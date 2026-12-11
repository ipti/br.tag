<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\GoldenMaster;

use CHttpException;
use Classroom;
use InvalidArgumentException;
use RuntimeException;
use StudentEnrollment;
use Throwable;
use Yii;

use function array_key_exists;
use function array_keys;
use function array_map;
use function array_search;
use function array_unique;
use function array_values;
use function count;
use function ctype_digit;
use function implode;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function ksort;
use function preg_match;
use function restore_error_handler;
use function set_error_handler;
use function sort;
use function sprintf;
use function usort;

use const E_DEPRECATED;
use const E_USER_DEPRECATED;
use const JSON_THROW_ON_ERROR;

/**
 * Copia literal e comentada de `actionUpdateDailyOrder` (L952-986) e `actionChangeEnrollments` (L988-1015) de
 * `app/modules/classroom/controllers/DefaultController.php` (R4-CLASSROOM-08), ja com o SEC-4, mais os auxiliares
 * `readEnrollmentIdList` (L911-926), `loadEnrollmentsOfOneClassroom` (L932-950) e `loadClassroomOfSession` (L838-850).
 *
 * Adaptacoes, as unicas diferencas em relacao ao controller:
 * 1. O `echo json_encode(...)` vira atribuicao a `$output` (a saida e capturada, nao impressa).
 * 2. O `CHttpException` nao sobe: o runner registra o `statusCode` (200 quando a action termina sem excecao).
 * 3. Cada cenario roda dentro de um SAVEPOINT desfeito no fim (o IntegrationTestCase ja mantem a transacao aberta e os
 *    cenarios nao enxergam o que o anterior gravou).
 *
 * O JSON devolvido traz o id da matricula (`id`); o runner troca por rotulo. O restante (`name`, `daily_order`) fica
 * como a action devolve. Nenhuma logica de negocio nova.
 */
final class LegacyDailyOrderRunner
{
    private const string INVALID_REQUEST = 'Requisição inválida.';

    private const string SAVEPOINT = 'gm_daily_order';

    /**
     * @param array<int, string> $enrollmentLabels id da matricula => rotulo (todas as matriculas do dataset)
     */
    public function __construct(private readonly array $enrollmentLabels)
    {
    }

    /**
     * @param list<array<string, mixed>> $scenarios cada um com `key`, `rule`, `action` (`updatedailyorder` ou
     *        `changeenrollments`) e `post`
     * @return array<string, array<string, mixed>>
     */
    public function runAll(array $scenarios): array
    {
        $output = [];
        foreach ($scenarios as $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            $output[$key] = $this->runScenario($scenario);
        }

        ksort($output);

        return $output;
    }

    /**
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runScenario(array $scenario): array
    {
        /** @var string $action */
        $action = $scenario['action'];
        /** @var array<int|string, mixed> $post */
        $post = $scenario['post'];

        Yii::app()->db->createCommand('SAVEPOINT ' . self::SAVEPOINT)->execute();

        $before = $this->enrollmentRows();
        $originalPost = $_POST;
        $_POST = $post;

        $status = 200;
        $error = null;
        $output = null;
        $warnings = [];

        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return true;
            }
            $warnings[] = $message;

            return true;
        });

        try {
            match ($action) {
                'updatedailyorder' => $this->updateDailyOrder($output),
                'changeenrollments' => $this->changeEnrollments($output),
                default => throw new InvalidArgumentException('Action desconhecida: ' . $action),
            };
        } catch (CHttpException $e) {
            $status = $e->statusCode;
            $error = $e->getMessage();
        } catch (Throwable $e) {
            // Nao esperado: deixa o teste falhar com a causa real em vez de gravar um snapshot enganoso.
            throw new RuntimeException(sprintf('Cenario %s: %s', (string) $scenario['key'], $e->getMessage()), 0, $e);
        } finally {
            restore_error_handler();
            $_POST = $originalPost;
        }

        $response = null;
        if (is_string($output)) {
            /** @var list<array<string, mixed>> $decoded */
            $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
            $response = [];
            foreach ($decoded as $item) {
                $item['id'] = $this->label((int) $item['id']);
                ksort($item);
                $response[] = $item;
            }
        }

        $after = $this->enrollmentRows();
        Yii::app()->db->createCommand('ROLLBACK TO SAVEPOINT ' . self::SAVEPOINT)->execute();
        Yii::app()->db->createCommand('RELEASE SAVEPOINT ' . self::SAVEPOINT)->execute();

        $changed = [];
        foreach ($after as $label => $row) {
            if ($row !== $before[$label]) {
                $changed[] = $label;
            }
        }

        return [
            'rule' => $scenario['rule'],
            'action' => $action,
            'result' => [
                'error' => $error,
                'response' => $response,
                'status' => $status,
                'warnings' => $warnings,
            ],
            'before' => $before,
            'after' => $after,
            'changed' => $changed,
        ];
    }

    // ------------------------------------------------------------------
    // Copia das actions (DefaultController.php)
    // ------------------------------------------------------------------

    /** Copia de DefaultController::actionUpdateDailyOrder (L952-986). */
    private function updateDailyOrder(?string &$output): void
    {
        $ids = $this->readEnrollmentIdList();
        $enrollments = $this->loadEnrollmentsOfOneClassroom($ids);
        $studentsNames = [];

        foreach ($enrollments as $enrollment) {
            $studentsNames[] = $enrollment->studentFk->name;
        }

        sort($studentsNames);

        foreach ($enrollments as $enrollment) {
            $currentName = $enrollment->studentFk->name;
            $position = array_search($currentName, $studentsNames);
            $enrollment->daily_order = $position + 1;
            $enrollment->save();
        }

        $result = array_map(function ($enrollment) {
            return [
                'id' => $enrollment->id,
                'name' => $enrollment->studentFk->name,
                'daily_order' => $enrollment->daily_order
            ];
        }, $enrollments);

        usort($result, function ($a, $b) {
            return $a['daily_order'] - $b['daily_order'];
        });

        $output = json_encode($result);
    }

    /** Copia de DefaultController::actionChangeEnrollments (L988-1015). */
    private function changeEnrollments(?string &$output): void
    {
        $ids = $this->readEnrollmentIdList();
        $enrollments = $this->loadEnrollmentsOfOneClassroom($ids);

        usort($enrollments, function ($a, $b) use ($ids) {
            $posA = array_search($a->id, $ids);
            $posB = array_search($b->id, $ids);
            return $posA - $posB;
        });

        foreach ($enrollments as $i => $enrollment) {
            $enrollment->daily_order = $i + 1;
            $enrollment->save();
        }

        $result = array_map(function ($enrollment) {
            return [
                'id' => $enrollment->id,
                'name' => $enrollment->studentFk->name,
                'daily_order' => $enrollment->daily_order
            ];
        }, $enrollments);

        $output = json_encode($result);
    }

    /** Copia de DefaultController::readEnrollmentIdList (L911-926). */
    private function readEnrollmentIdList()
    {
        $posted = Yii::app()->request->getPost('list');
        if (!is_array($posted)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }
        $ids = [];
        foreach ($posted as $item) {
            if (!is_scalar($item) || !ctype_digit((string) $item) || (int) $item < 1) {
                throw new CHttpException(400, self::INVALID_REQUEST);
            }
            $ids[] = (int) $item;
        }

        return $ids;
    }

    /** Copia de DefaultController::loadEnrollmentsOfOneClassroom (L932-950). */
    private function loadEnrollmentsOfOneClassroom(array $ids)
    {
        if ($ids === []) {
            return [];
        }

        $enrollments = StudentEnrollment::model()->findAllByPk($ids);
        if (count($enrollments) !== count(array_unique($ids))) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }

        $classrooms = array_values(array_unique(array_map(static fn ($enrollment) => (int) $enrollment->classroom_fk, $enrollments)));
        if (count($classrooms) !== 1) {
            throw new CHttpException(403, 'Acesso negado.');
        }
        $this->loadClassroomOfSession($classrooms[0]);

        return $enrollments;
    }

    /** Copia de DefaultController::loadClassroomOfSession (L838-850). */
    private function loadClassroomOfSession($id)
    {
        if (!is_scalar($id) || !ctype_digit((string) $id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $classroom = Classroom::model()->findByPk((int) $id);
        if ($classroom === null || (string) $classroom->school_inep_fk !== (string) Yii::app()->user->school) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }

        return $classroom;
    }

    // ------------------------------------------------------------------
    // Serializacao (ids trocados por rotulos, sem timestamps)
    // ------------------------------------------------------------------

    /**
     * `daily_order` de todas as matriculas do dataset, por rotulo (a unica coluna que estas actions gravam).
     *
     * @return array<string, array<string, int|null>>
     */
    private function enrollmentRows(): array
    {
        $ids = implode(',', array_map('intval', array_keys($this->enrollmentLabels)));
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand(sprintf(
            'SELECT id, daily_order FROM student_enrollment WHERE id IN (%s) ORDER BY id',
            $ids
        ))->queryAll();

        $out = [];
        foreach ($rows as $row) {
            $out[$this->label((int) $row['id'])] = [
                'daily_order' => $row['daily_order'] === null ? null : (int) $row['daily_order'],
            ];
        }
        ksort($out);

        return $out;
    }

    private function label(int $id): string
    {
        if (!array_key_exists($id, $this->enrollmentLabels)) {
            throw new RuntimeException(sprintf('Sem rotulo para a matricula %d: o dataset precisa registrar o rotulo.', $id));
        }
        if (preg_match('/^m\d+-/', $this->enrollmentLabels[$id]) !== 1) {
            throw new RuntimeException('Rotulo de matricula fora do padrao: ' . $this->enrollmentLabels[$id]);
        }

        return $this->enrollmentLabels[$id];
    }
}
