<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Http;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Http\ApiResponse;
use Tag\Shared\Http\ProblemDetails;

final class ApiResponseTest extends TestCase
{
    public function testJsonFactorySetsJsonContentTypeAndEncodesBody(): void
    {
        $response = ApiResponse::json(['status' => 'ok', 'path' => '/api/v1/ping'], 201, ['X-Request-Id' => 'abc']);

        self::assertSame(201, $response->status);
        self::assertSame('{"status":"ok","path":"/api/v1/ping"}', $response->body);
        self::assertSame([
            'X-Request-Id' => 'abc',
            'Content-Type' => ApiResponse::JSON_CONTENT_TYPE,
        ], $response->headers);
    }

    public function testProblemFactorySerializesProblemDetails(): void
    {
        $problem = ProblemDetails::fromStatus(404, 'Não encontrado.', '/api/v1/x');
        $response = ApiResponse::problem($problem);

        self::assertSame(404, $response->status);
        self::assertSame(ProblemDetails::CONTENT_TYPE, $response->headers['Content-Type']);
        self::assertSame($problem->toJson(), $response->body);
    }

    public function testNoContentFactoryProduces204WithEmptyBody(): void
    {
        $response = ApiResponse::noContent(['X-Test' => '1']);

        self::assertSame(204, $response->status);
        self::assertSame('', $response->body);
        self::assertSame(['X-Test' => '1'], $response->headers);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidStatuses(): iterable
    {
        yield '99' => [99];
        yield '600' => [600];
    }

    #[DataProvider('invalidStatuses')]
    public function testRejectsOutOfRangeHttpStatus(int $status): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ApiResponse($status);
    }
}
