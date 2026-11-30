<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use CDbConnection;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Infrastructure\Yii\ContainerFactory;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;
use Tag\Tests\Support\YiiTestBootstrapper;
use Yii;

/**
 * Testa as transações de verdade (commit e rollback), por isso NÃO estende IntegrationTestCase, que envolve cada
 * teste numa transação e esconderia o que está sendo verificado. Os dados de teste são uma linha em `auth_item` com
 * nome único, removida no tearDown.
 */
final class YiiTransactionManagerTest extends TestCase
{
    private const string PROBE = '__r1_base_07_transaction_probe__';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        YiiTestBootstrapper::boot();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->db()->setActive(true);
        $this->removeProbe();
    }

    protected function tearDown(): void
    {
        // Se um teste falhou no meio com a transação ainda aberta, desfaz antes de limpar.
        $open = $this->db()->getCurrentTransaction();
        if ($open !== null) {
            $open->rollback();
        }

        $this->removeProbe();
        parent::tearDown();
    }

    public function testCommitsWhenThereIsNoActiveTransactionAndReturnsTheResult(): void
    {
        $manager = new YiiTransactionManager($this->db());

        $result = $manager->transactional(function (): string {
            self::assertNotNull($this->db()->getCurrentTransaction(), 'O trabalho roda dentro de uma transação.');
            $this->insertProbe();

            return 'ok';
        });

        self::assertSame('ok', $result);
        self::assertNull($this->db()->getCurrentTransaction(), 'A transação aberta pelo gerenciador é encerrada.');
        self::assertSame(1, $this->probeCount(), 'O commit manteve a linha.');
    }

    public function testRollsBackAndRethrowsTheSameExceptionOnFailure(): void
    {
        $manager = new YiiTransactionManager($this->db());
        $boom = new RuntimeException('falha no meio do trabalho');

        try {
            $manager->transactional(function () use ($boom): never {
                $this->insertProbe();
                self::assertSame(1, $this->probeCount(), 'Dentro da transação a linha existe.');

                throw $boom;
            });
            self::fail('A exceção deveria ter sido relançada.');
        } catch (RuntimeException $caught) {
            self::assertSame($boom, $caught);
        }

        self::assertNull($this->db()->getCurrentTransaction());
        self::assertSame(0, $this->probeCount(), 'O rollback desfez a linha.');
    }

    public function testReusesTheActiveTransactionAndLeavesCommitToItsOwner(): void
    {
        $outer = $this->db()->beginTransaction();
        $manager = new YiiTransactionManager($this->db());

        $result = $manager->transactional(function () use ($outer): int {
            self::assertSame($outer, $this->db()->getCurrentTransaction(), 'Reaproveita a transação existente.');
            $this->insertProbe();

            return 7;
        });

        self::assertSame(7, $result);
        self::assertSame($outer, $this->db()->getCurrentTransaction(), 'Não encerra a transação de quem a abriu.');
        self::assertTrue($outer->getActive());
        self::assertSame(1, $this->probeCount());

        $outer->rollback();
        self::assertSame(0, $this->probeCount(), 'Quem abriu a transação é quem desfaz.');
    }

    public function testExceptionInsideAReusedTransactionDoesNotRollBackTheOwnersWork(): void
    {
        $outer = $this->db()->beginTransaction();
        $manager = new YiiTransactionManager($this->db());

        try {
            $manager->transactional(function (): never {
                $this->insertProbe();

                throw new RuntimeException('falha interna');
            });
            self::fail('A exceção deveria ter sido relançada.');
        } catch (RuntimeException) {
            // esperado
        }

        self::assertTrue($outer->getActive(), 'A decisão de desfazer é de quem abriu a transação.');
        self::assertSame(1, $this->probeCount());

        $outer->rollback();
        self::assertSame(0, $this->probeCount());
    }

    public function testResolvedFromTheContainerUsesTheApplicationConnection(): void
    {
        $manager = ContainerFactory::create()->get(TransactionManager::class);

        $result = $manager->transactional(function (): string {
            $this->insertProbe();

            return 'via container';
        });

        self::assertSame('via container', $result);
        self::assertSame(1, $this->probeCount());
    }

    private function db(): CDbConnection
    {
        return Yii::app()->getDb();
    }

    private function insertProbe(): void
    {
        $this->db()->createCommand()->insert('auth_item', [
            'name' => self::PROBE,
            'type' => 0,
            'description' => 'Probe da suite Integration (R1-BASE-07)',
        ]);
    }

    private function probeCount(): int
    {
        return (int) $this->db()
            ->createCommand('SELECT COUNT(*) FROM auth_item WHERE name = :name')
            ->queryScalar([':name' => self::PROBE]);
    }

    private function removeProbe(): void
    {
        $this->db()->createCommand()->delete('auth_item', 'name = :name', [':name' => self::PROBE]);
    }
}
