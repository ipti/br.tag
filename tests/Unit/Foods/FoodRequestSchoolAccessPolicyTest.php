<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods;

use PHPUnit\Framework\TestCase;
use Tag\Foods\Application\AuthorizeFoodRequestAccessService;
use Tag\Foods\Domain\FoodRequestSchoolAccessPolicy;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Tests\Unit\Foods\Support\FoodsStore;
use Tag\Tests\Unit\Foods\Support\InMemoryFoodRequestRepository;

final class FoodRequestSchoolAccessPolicyTest extends TestCase
{
    public function testUnrestrictedClientCanAccessAnyRequest(): void
    {
        $policy = new FoodRequestSchoolAccessPolicy();

        self::assertTrue($policy->isAllowed(null, []));
        self::assertTrue($policy->isAllowed(null, ['28000001', '28000002']));
    }

    public function testRestrictedClientRequiresAllRequestSchoolsToBeAllowedAndFailsClosedWhenEmpty(): void
    {
        $policy = new FoodRequestSchoolAccessPolicy();

        self::assertTrue($policy->isAllowed(['28000001', '28000002'], ['28000001']));
        self::assertTrue($policy->isAllowed(['28000001', '28000002'], ['28000001', '28000002']));

        // Parte fora da lista → nega
        self::assertFalse($policy->isAllowed(['28000001'], ['28000001', '28000002']));
        // Solicitação sem escola vinculada com cliente restrito → fail-closed (nega)
        self::assertFalse($policy->isAllowed(['28000001'], []));
        // Lista explícita vazia → fail-closed (nega)
        self::assertFalse($policy->isAllowed([], ['28000001']));
    }

    public function testAuthorizeServiceThrows404ForUnknownRequestAnd403ForForbiddenSchool(): void
    {
        $store = FoodsStore::withRequest();
        $store->requestSchools[FoodsStore::REQUEST_ID] = ['28000001', '28000002'];
        $service = new AuthorizeFoodRequestAccessService(
            new InMemoryFoodRequestRepository($store),
            new FoodRequestSchoolAccessPolicy(),
        );

        $allowed = $service->assertAllowed(FoodsStore::REFERENCE_ID, ['28000001', '28000002', '28000003']);
        self::assertSame(FoodsStore::REQUEST_ID, $allowed->id);

        try {
            $service->assertAllowed(FoodsStore::REFERENCE_ID, ['28000001']);
            self::fail('Cliente sem acesso à segunda escola deveria receber 403.');
        } catch (AccessDeniedException $exception) {
            self::assertSame(403, $exception->getCode());
        }

        $this->expectException(NotFoundException::class);
        $service->assertAllowed('00000000-0000-4000-8000-000000000000', null);
    }
}
