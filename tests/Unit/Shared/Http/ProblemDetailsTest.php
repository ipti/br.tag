<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Http;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Http\ProblemDetails;

use function json_decode;

use const JSON_THROW_ON_ERROR;

final class ProblemDetailsTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function standardStatuses(): iterable
    {
        yield '400' => [400, 'Bad Request'];
        yield '401' => [401, 'Unauthorized'];
        yield '403' => [403, 'Forbidden'];
        yield '404' => [404, 'Not Found'];
        yield '405' => [405, 'Method Not Allowed'];
        yield '409' => [409, 'Conflict'];
        yield '422' => [422, 'Unprocessable Entity'];
        yield '429' => [429, 'Too Many Requests'];
        yield '500' => [500, 'Internal Server Error'];
        yield '503' => [503, 'Service Unavailable'];
    }

    #[DataProvider('standardStatuses')]
    public function testFromStatusUsesStandardTitle(int $status, string $expectedTitle): void
    {
        $problem = ProblemDetails::fromStatus($status);

        self::assertSame($status, $problem->status);
        self::assertSame($expectedTitle, $problem->title);
        self::assertSame([
            'type' => 'about:blank',
            'title' => $expectedTitle,
            'status' => $status,
        ], $problem->toArray());
    }

    public function testSerializesOptionalFieldsWithoutEscapingSlashesOrUnicode(): void
    {
        $problem = ProblemDetails::fromStatus(
            status: 422,
            detail: 'Corrija os campos informados.',
            instance: '/api/v1/food-requests/42/accepted-items',
            type: 'https://tag.ong.br/problems/validation',
            errors: ['amount' => ['Deve ser maior que zero.']],
        );

        $json = $problem->toJson();
        self::assertStringContainsString('/api/v1/food-requests/42/accepted-items', $json);
        self::assertStringContainsString('Corrija os campos informados.', $json);

        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([
            'type' => 'https://tag.ong.br/problems/validation',
            'title' => 'Unprocessable Entity',
            'status' => 422,
            'detail' => 'Corrija os campos informados.',
            'instance' => '/api/v1/food-requests/42/accepted-items',
            'errors' => ['amount' => ['Deve ser maior que zero.']],
        ], $decoded);
    }

    public function testOmitsEmptyOptionalFields(): void
    {
        $problem = new ProblemDetails(
            status: 404,
            title: 'Not Found',
            detail: '',
            instance: '',
            errors: [],
        );

        self::assertSame([
            'type' => 'about:blank',
            'title' => 'Not Found',
            'status' => 404,
        ], $problem->toArray());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidStatuses(): iterable
    {
        yield '200' => [200];
        yield '399' => [399];
        yield '600' => [600];
    }

    #[DataProvider('invalidStatuses')]
    public function testRejectsNonErrorHttpStatus(int $status): void
    {
        $this->expectException(InvalidArgumentException::class);

        ProblemDetails::fromStatus($status);
    }

    public function testRejectsEmptyTitleOrType(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ProblemDetails(status: 400, title: '');
    }
}
