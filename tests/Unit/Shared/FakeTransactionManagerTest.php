<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Shared\Db\TransactionManager;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

final class FakeTransactionManagerTest extends TestCase
{
    public function testImplementsTheContractAndReturnsTheResultOfTheWork(): void
    {
        $manager = new FakeTransactionManager();

        $result = $manager->transactional(static fn (): string => 'feito');

        self::assertInstanceOf(TransactionManager::class, $manager);
        self::assertSame('feito', $result);
        self::assertSame(1, $manager->calls);
        self::assertSame(1, $manager->completed);
        self::assertSame(0, $manager->failed);
    }

    public function testRethrowsTheExceptionAndCountsTheFailure(): void
    {
        $manager = new FakeTransactionManager();
        $boom = new RuntimeException('falhou');

        try {
            $manager->transactional(static function () use ($boom): never {
                throw $boom;
            });
            self::fail('A exceção deveria ter sido relançada.');
        } catch (RuntimeException $caught) {
            self::assertSame($boom, $caught);
        }

        self::assertSame(1, $manager->calls);
        self::assertSame(0, $manager->completed);
        self::assertSame(1, $manager->failed);
    }

    public function testNestedCallsAreAllCounted(): void
    {
        $manager = new FakeTransactionManager();

        $result = $manager->transactional(
            static fn (): int => $manager->transactional(static fn (): int => 41) + 1,
        );

        self::assertSame(42, $result);
        self::assertSame(2, $manager->calls);
        self::assertSame(2, $manager->completed);
    }
}
