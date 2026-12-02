<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tag\Foods\Application\AuthorizeFoodRequestAccessService;
use Tag\Foods\Domain\FoodRequestData;
use Tag\Foods\Domain\FoodRequestSchoolAccessPolicy;
use Tag\Foods\Domain\FoodRequestStatus;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Tests\Unit\Foods\Support\FoodsStore;
use Tag\Tests\Unit\Foods\Support\InMemoryFoodRequestRepository;

final class AuthorizeFoodRequestAccessServiceTest extends TestCase
{
    private const string REF = '11111111-1111-4111-8111-111111111111';

    #[Test]
    public function throwsNotFoundWhenReferenceDoesNotExist(): void
    {
        $service = $this->makeService(new FoodsStore());

        $this->expectException(NotFoundException::class);
        $service->assertAllowed(self::REF, null);
    }

    #[Test]
    public function allowsUnrestrictedClientEvenWithoutLinkedSchools(): void
    {
        $store = new FoodsStore();
        $store->requests[self::REF] = new FoodRequestData(10, self::REF, FoodRequestStatus::Sent->value);

        $data = $this->makeService($store)->assertAllowed(self::REF, null);

        self::assertSame(10, $data->id);
        self::assertSame(self::REF, $data->referenceId);
    }

    #[Test]
    public function allowsRestrictedClientWhenAllRequestSchoolsAreAllowed(): void
    {
        $store = new FoodsStore();
        $store->requests[self::REF] = new FoodRequestData(10, self::REF, FoodRequestStatus::Sent->value);
        $store->requestSchools[10] = ['28000001', '28000002'];

        $data = $this->makeService($store)->assertAllowed(self::REF, ['28000002', '28000001', '28000003']);

        self::assertSame(10, $data->id);
    }

    #[Test]
    public function deniesRestrictedClientWhenAnyRequestSchoolIsNotAllowed(): void
    {
        $store = new FoodsStore();
        $store->requests[self::REF] = new FoodRequestData(10, self::REF, FoodRequestStatus::Sent->value);
        $store->requestSchools[10] = ['28000001', '28000002'];

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(403);
        $this->makeService($store)->assertAllowed(self::REF, ['28000001']);
    }

    #[Test]
    public function deniesRestrictedClientWhenRequestHasNoSchools(): void
    {
        $store = new FoodsStore();
        $store->requests[self::REF] = new FoodRequestData(10, self::REF, FoodRequestStatus::Sent->value);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(403);
        $this->makeService($store)->assertAllowed(self::REF, ['28000001']);
    }

    private function makeService(FoodsStore $store): AuthorizeFoodRequestAccessService
    {
        return new AuthorizeFoodRequestAccessService(
            new InMemoryFoodRequestRepository($store),
            new FoodRequestSchoolAccessPolicy(),
        );
    }
}
