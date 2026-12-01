<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use Tag\Shared\Infrastructure\Yii\AccessDecision;
use Tag\Shared\Infrastructure\Yii\AccessPolicy;
use Tag\Shared\Infrastructure\Yii\PublicRoutes;

final class AccessPolicyTest extends TestCase
{
    private AccessPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new AccessPolicy(new PublicRoutes([
            'site/login',
            'enrollmentonline/enrollmentonlinestudentidentification/getCities',
            'lunch/default/*',
        ]));
    }

    public function testAGuestMayOpenAPublicRoute(): void
    {
        self::assertSame(AccessDecision::Allow, $this->policy->decide('site/login', true));
        self::assertSame(AccessDecision::Allow, $this->policy->decide('lunch/default/error', true));
    }

    public function testAGuestMustLogInOnARouteThatIsNotPublic(): void
    {
        self::assertSame(AccessDecision::RequireLogin, $this->policy->decide('courseplan/courseplan/save', true));
        self::assertSame(AccessDecision::RequireLogin, $this->policy->decide('administrator/createuser', true));
    }

    public function testDenyIsTheDefaultForAnythingUnknown(): void
    {
        self::assertSame(AccessDecision::RequireLogin, $this->policy->decide('', true));
        self::assertSame(AccessDecision::RequireLogin, $this->policy->decide('rota/que/nao/existe', true));
    }

    public function testALoggedInUserAlwaysPassesBecauseTheControllerFiltersDecideTheRole(): void
    {
        self::assertSame(AccessDecision::Allow, $this->policy->decide('site/login', false));
        self::assertSame(AccessDecision::Allow, $this->policy->decide('courseplan/courseplan/save', false));
        self::assertSame(AccessDecision::Allow, $this->policy->decide('administrator/createuser', false));
    }

    public function testTheRouteCaseDoesNotMatter(): void
    {
        self::assertSame(AccessDecision::Allow, $this->policy->decide('Site/Login', true));
        self::assertSame(
            AccessDecision::Allow,
            $this->policy->decide('enrollmentonline/EnrollmentonlineStudentIdentification/GETCITIES', true),
        );
        self::assertSame(AccessDecision::RequireLogin, $this->policy->decide('Site/LogOut', true));
    }

    public function testWithNoPublicRouteEveryRouteRequiresLoginForAGuest(): void
    {
        $policy = new AccessPolicy(new PublicRoutes([]));

        self::assertSame(AccessDecision::RequireLogin, $policy->decide('site/login', true));
        self::assertSame(AccessDecision::Allow, $policy->decide('site/login', false));
    }
}
