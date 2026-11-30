<?php

declare(strict_types=1);

namespace Tag\Tests\Support;

use CDbConnection;
use CDbTransaction;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Yii;

/**
 * Caso base para testes de integracao com MySQL de teste.
 * Abre uma transacao no setUp e desfaz tudo no tearDown para isolar cada teste.
 */
abstract class IntegrationTestCase extends TestCase
{
    private ?CDbTransaction $transaction = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        YiiTestBootstrapper::boot();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $db = $this->db();
        $db->setActive(true);
        $this->transaction = $db->beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->transaction instanceof CDbTransaction && $this->transaction->getActive()) {
                $this->transaction->rollback();
            }
        } finally {
            $this->transaction = null;
            parent::tearDown();
        }
    }

    protected function db(): CDbConnection
    {
        $app = Yii::app();
        if ($app === null || !isset($app->db) || !$app->db instanceof CDbConnection) {
            throw new RuntimeException('Conexao Yii::app()->db nao inicializada para testes de integracao.');
        }

        return $app->db;
    }
}
