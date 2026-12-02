<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods;

use PHPUnit\Framework\TestCase;
use Tag\Foods\Domain\FoodRequestSchoolAccessPolicy;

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
}
