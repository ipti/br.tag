<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Dependencies;

use FoodNoticeController;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use stdClass;
use Tag\Tests\Support\IntegrationTestCase;

use function count;
use function dirname;
use function file_exists;
use function file_put_contents;
use function getenv;
use function putenv;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * Golden master (R1-BASE-09) para FoodNoticeController (Guzzle Client, RequestException e Psr7\Utils::streamFor)
 * antes e depois do upgrade Guzzle 6 -> 7 e psr7 1 -> 2.
 */
final class FoodsGuzzleGoldenMasterTest extends IntegrationTestCase
{
    private ?string $previousToken = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $root = dirname(__DIR__, 3);
        require_once $root . '/app/modules/foods/controllers/FoodnoticeController.php';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $current = getenv('FOODS_API_TOKEN_OUT');
        $this->previousToken = $current === false ? null : $current;
        putenv('FOODS_API_TOKEN_OUT=nham-golden-token');
    }

    protected function tearDown(): void
    {
        if ($this->previousToken === null) {
            putenv('FOODS_API_TOKEN_OUT');
        } else {
            putenv('FOODS_API_TOKEN_OUT=' . $this->previousToken);
        }

        parent::tearDown();
    }

    public function testFetchPdfUrlReturnsUrlOnSuccessAndEmptyStringOnRequestException(): void
    {
        $history = [];
        $controller = $this->createControllerWithResponses([
            new Response(200, ['Content-Type' => 'application/json'], '{"url":"https://storage.test/edital-1.pdf"}'),
            new Response(500, ['Content-Type' => 'application/json'], '{"error":"upstream failure"}'),
        ], $history);

        $method = new ReflectionMethod(FoodNoticeController::class, 'fetchPdfUrl');

        self::assertSame('https://storage.test/edital-1.pdf', $method->invoke($controller, 'ref-uuid-123'));
        self::assertSame('', $method->invoke($controller, 'ref-uuid-500'));
        self::assertCount(2, $history);

        /** @var RequestInterface $firstRequest */
        $firstRequest = $history[0]['request'];
        self::assertSame('GET', $firstRequest->getMethod());
        self::assertSame(
            'https://southamerica-east1-br-nham-agrigultor.cloudfunctions.net/appNhamAgricultor/url/ref-uuid-123',
            (string) $firstRequest->getUri()
        );
    }

    public function testUploadFileSendsMultipartWithAuthorizationAndPdfStream(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'tag_notice_');
        self::assertIsString($tmpFile);
        file_put_contents($tmpFile, '%PDF-1.4 golden master payload');

        try {
            $history = [];
            $controller = $this->createControllerWithResponses([
                new Response(200, ['Content-Type' => 'application/json'], '{"status":"ok"}'),
            ], $history);

            $uploaded = new stdClass();
            $uploaded->tempName = $tmpFile;
            $uploaded->name = 'edital-2026.pdf';

            $method = new ReflectionMethod(FoodNoticeController::class, 'uploadFile');
            $method->invoke($controller, $uploaded, 'uuid-notice-01', ['name' => 'Edital Merenda 2026'], '2026-02-01');

            self::assertCount(1, $history);

            /** @var RequestInterface $request */
            $request = $history[0]['request'];
            self::assertSame('POST', $request->getMethod());
            self::assertSame(
                'https://southamerica-east1-br-nham-agrigultor.cloudfunctions.net/appNhamAgricultor/upload',
                (string) $request->getUri()
            );
            self::assertSame('Bearer nham-golden-token', $request->getHeaderLine('Authorization'));
            self::assertStringStartsWith('multipart/form-data; boundary=', $request->getHeaderLine('Content-Type'));

            $body = $history[0]['body_snapshot'];
            self::assertIsString($body);
            self::assertStringContainsString('name="notice_pdf"; filename="edital-2026.pdf"', $body);
            self::assertStringContainsString('%PDF-1.4 golden master payload', $body);
            self::assertStringContainsString('name="id"', $body);
            self::assertStringContainsString('uuid-notice-01', $body);
            self::assertStringContainsString('name="name"', $body);
            self::assertStringContainsString('Edital Merenda 2026', $body);
            self::assertStringContainsString('name="date"', $body);
            self::assertStringContainsString('2026-02-01', $body);
        } finally {
            if (file_exists($tmpFile)) {
                unlink($tmpFile);
            }
        }
    }

    public function testUploadFileHandlesRequestExceptionWithoutThrowing(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'tag_notice_err_');
        self::assertIsString($tmpFile);
        file_put_contents($tmpFile, '%PDF-1.4 error case');

        try {
            $history = [];
            $controller = $this->createControllerWithResponses([
                new Response(502, ['Content-Type' => 'text/plain'], 'Bad Gateway'),
            ], $history);

            $uploaded = new stdClass();
            $uploaded->tempName = $tmpFile;
            $uploaded->name = 'edital-erro.pdf';

            $method = new ReflectionMethod(FoodNoticeController::class, 'uploadFile');
            $method->invoke($controller, $uploaded, 'uuid-notice-err', ['name' => 'Edital Erro'], '2026-02-01');

            self::assertCount(1, $history);
        } finally {
            if (file_exists($tmpFile)) {
                unlink($tmpFile);
            }
        }
    }

    /**
     * @param list<Response> $responses
     * @param array<int, array<string, mixed>> $history
     */
    private function createControllerWithResponses(array $responses, array &$history): FoodNoticeController
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(static function (callable $handler) use (&$history): callable {
            return static function (RequestInterface $request, array $options) use ($handler, &$history) {
                $bodySnapshot = (string) $request->getBody();
                $entryIndex = count($history);
                $history[$entryIndex] = [
                    'request' => $request,
                    'body_snapshot' => $bodySnapshot,
                ];

                return $handler($request, $options);
            };
        });

        $client = new Client([
            'handler' => $stack,
            'base_uri' => 'https://southamerica-east1-br-nham-agrigultor.cloudfunctions.net',
            'timeout' => 30.0,
        ]);

        $ref = new ReflectionClass(FoodNoticeController::class);
        /** @var FoodNoticeController $controller */
        $controller = $ref->newInstanceWithoutConstructor();

        $prop = new ReflectionProperty(FoodNoticeController::class, 'client');
        $prop->setValue($controller, $client);

        return $controller;
    }
}
