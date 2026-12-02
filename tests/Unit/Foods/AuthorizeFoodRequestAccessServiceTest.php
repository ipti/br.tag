<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tag\Foods\Application\AuthorizeFoodRequestAccessInput;
use Tag\Foods\Application\AuthorizeFoodRequestAccessService;
use Tag\Foods\Domain\FoodRequestData;
use Tag\Foods\Domain\FoodRequestSchoolAccessPolicy;
use Tag\Foods\Domain\FoodRequestStatus;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Tests\Unit\Foods\Support\FoodsStore;
use Tag\Tests\Unit\Foods\Support\InMemoryFoodRequestRepository;

final class AuthorizeFoodRequestAccessServiceTest extends TestCase
{
    private const string REF = '11111111-1111-4111-8111-111111111111';

    #[Test]
    public function deniesNonMachineActors(): void
    {
        $store = new FoodsStore();
        $store->requests[self::REF] = new FoodRequestData(10, self::REF, FoodRequestStatus::Sent->value);
        $human = new UserContext(42, false, null, null, ['admin'], ['foods.requests:write']);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(403);
        $this->makeService($store)->handle(new AuthorizeFoodRequestAccessInput(self::REF, null), $human);
    }

    #[Test]
    public function throwsNotFoundWhenReferenceDoesNotExist(): void
    {
        $service = $this->makeService(new FoodsStore());

        $this->expectException(NotFoundException::class);
        $service->handle(new AuthorizeFoodRequestAccessInput(self::REF, null), $this->machine());
    }

    #[Test]
    public function allowsUnrestrictedClientEvenWithoutLinkedSchools(): void
    {
        $store = new FoodsStore();
        $store->requests[self::REF] = new FoodRequestData(10, self::REF, FoodRequestStatus::Sent->value);

        $result = $this->makeService($store)->handle(new AuthorizeFoodRequestAccessInput(self::REF, null), $this->machine());

        self::assertSame(10, $result->request->id);
        self::assertSame(self::REF, $result->request->referenceId);
    }

    #[Test]
    public function allowsRestrictedClientWhenAllRequestSchoolsAreAllowed(): void
    {
        $store = new FoodsStore();
        $store->requests[self::REF] = new FoodRequestData(10, self::REF, FoodRequestStatus::Sent->value);
        $store->requestSchools[10] = ['28000001', '28000002'];

        $result = $this->makeService($store)->handle(
            new AuthorizeFoodRequestAccessInput(self::REF, ['28000002', '28000001', '28000003']),
            $this->machine(),
        );

        self::assertSame(10, $result->request->id);
    }

    #[Test]
    public function deniesRestrictedClientWhenAnyRequestSchoolIsNotAllowed(): void
    {
        $store = new FoodsStore();
        $store->requests[self::REF] = new FoodRequestData(10, self::REF, FoodRequestStatus::Sent->value);
        $store->requestSchools[10] = ['28000001', '28000002'];

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(403);
        $this->makeService($store)->handle(new AuthorizeFoodRequestAccessInput(self::REF, ['28000001']), $this->machine());
    }

    #[Test]
    public function deniesRestrictedClientWhenRequestHasNoSchools(): void
    {
        $store = new FoodsStore();
        $store->requests[self::REF] = new FoodRequestData(10, self::REF, FoodRequestStatus::Sent->value);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(403);
        $this->makeService($store)->handle(new AuthorizeFoodRequestAccessInput(self::REF, ['28000001']), $this->machine());
    }

    private function makeService(FoodsStore $store): AuthorizeFoodRequestAccessService
    {
        return new AuthorizeFoodRequestAccessService(
            new InMemoryFoodRequestRepository($store),
            new FoodRequestSchoolAccessPolicy(),
        );
    }

    private function machine(): UserContext
    {
        return new UserContext(0, true, null, null, [], ['foods.requests:write']);
    }
}
