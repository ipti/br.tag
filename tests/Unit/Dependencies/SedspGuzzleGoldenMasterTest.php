<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Dependencies;

use BasicDataSEDDataSource;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Promise\Utils as PromiseUtils;
use GuzzleHttp\Psr7\Response;
use OutErro;
use OutTiposEnsino;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use ReflectionClass;
use ReflectionProperty;

use function dirname;
use function json_decode;
use function json_encode;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

/**
 * Golden master (R1-BASE-09) para validar envios HTTP, tratamento de ClientException e Promises
 * do modulo sedsp antes e depois do upgrade Guzzle 6 -> 7 e psr7 1 -> 2.
 */
final class SedspGuzzleGoldenMasterTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $root = dirname(__DIR__, 3);
        require_once $root . '/app/modules/sedsp/datasources/sed/SedDataSource.php';
        require_once $root . '/app/modules/sedsp/datasources/sed/BasicData/BasicDataSEDDataSource.php';
        require_once $root . '/app/modules/sedsp/models/BasicData/OutTipoEnsino.php';
        require_once $root . '/app/modules/sedsp/models/BasicData/OutTiposEnsino.php';
        require_once $root . '/app/modules/sedsp/models/OutErro.php';
    }

    public function testBasicDataSourceSendsExpectedHeadersMethodUriAndDecodesResponse(): void
    {
        $history = [];
        $client = $this->createMockedSedClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'outTipoEnsino' => [
                    ['outCodigoTipoEnsino' => 14, 'outNomeTipoEnsino' => 'ENSINO FUNDAMENTAL'],
                ],
                'outProcessoID' => 'proc-2026-01',
            ], JSON_THROW_ON_ERROR)),
        ], $history);

        $dataSource = $this->instantiateDataSource(BasicDataSEDDataSource::class, $client);
        $result = $dataSource->getTipoEnsino();

        self::assertInstanceOf(OutTiposEnsino::class, $result);
        self::assertSame('proc-2026-01', $result->getOutProcessoId());
        self::assertCount(1, $history);

        /** @var RequestInterface $sentRequest */
        $sentRequest = $history[0]['request'];
        self::assertSame('GET', $sentRequest->getMethod());
        self::assertSame('https://sed.example.test/ncaapi/api/DadosBasicos/TipoEnsino', (string) $sentRequest->getUri());
        self::assertSame('application/json', $sentRequest->getHeaderLine('content-type'));
        self::assertSame('Bearer sed-token-test', $sentRequest->getHeaderLine('Authorization'));
        self::assertSame('null', (string) $sentRequest->getBody());
    }

    public function testBasicDataSourceMapsClientExceptionToOutErro(): void
    {
        $history = [];
        $client = $this->createMockedSedClient([
            new Response(400, ['Content-Type' => 'application/json'], json_encode([
                'outErro' => '  Dados invalidos na requisicao  ',
                'outProcessoID' => 'proc-err-400',
            ], JSON_THROW_ON_ERROR)),
        ], $history);

        $dataSource = $this->instantiateDataSource(BasicDataSEDDataSource::class, $client);
        $result = $dataSource->getTipoEnsino();

        self::assertInstanceOf(OutErro::class, $result);
        self::assertTrue($result->getHasResponse());
        self::assertSame(400, $result->getCode());
        self::assertSame('Dados invalidos na requisicao', $result->outErro);
        self::assertSame('proc-err-400', $result->getProcessoID());
    }

    public function testGuzzlePostJsonBodyWithUtf8AndPromiseAllMatchesSedspPattern(): void
    {
        $history = [];
        $client = $this->createMockedSedClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode(['ok' => 1], JSON_THROW_ON_ERROR)),
            new Response(200, ['Content-Type' => 'application/json'], json_encode(['ok' => 2], JSON_THROW_ON_ERROR)),
        ], $history);

        $payload = ['inNomeAluno' => 'JOÃO JOSÉ DA CONCEIÇÃO'];
        $promises = [
            $client->requestAsync('POST', '/ncaapi/api/Aluno/FichaAluno', [
                'body' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]),
            $client->requestAsync('GET', '/ncaapi/api/Aluno/ConsultaRA'),
        ];

        $decoded = PromiseUtils::all($promises)->then(static function (array $responses): array {
            $out = [];
            foreach ($responses as $response) {
                $out[] = json_decode($response->getBody()->getContents(), true, 512, JSON_THROW_ON_ERROR);
            }

            return $out;
        })->wait(true);

        self::assertSame([['ok' => 1], ['ok' => 2]], $decoded);
        self::assertCount(2, $history);

        /** @var RequestInterface $postRequest */
        $postRequest = $history[0]['request'];
        self::assertSame('POST', $postRequest->getMethod());
        self::assertSame('https://sed.example.test/ncaapi/api/Aluno/FichaAluno', (string) $postRequest->getUri());
        self::assertSame('{"inNomeAluno":"JOÃO JOSÉ DA CONCEIÇÃO"}', (string) $postRequest->getBody());
    }

    public function testClientExceptionExposesRequestAndResponse(): void
    {
        $history = [];
        $client = $this->createMockedSedClient([
            new Response(404, ['Content-Type' => 'application/json'], '{"outErro":"Nao encontrado"}'),
        ], $history);

        try {
            $client->request('GET', '/ncaapi/api/DadosBasicos/Escolas');
            self::fail('Esperava ClientException para HTTP 404.');
        } catch (ClientException $exception) {
            self::assertTrue($exception->hasResponse());
            self::assertSame(404, $exception->getCode());
            self::assertSame('GET', $exception->getRequest()->getMethod());
            self::assertSame('{"outErro":"Nao encontrado"}', $exception->getResponse()->getBody()->getContents());
        }
    }

    /**
     * @param list<Response> $responses
     * @param array<int, array<string, mixed>> $history
     */
    private function createMockedSedClient(array $responses, array &$history): Client
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new Client([
            'handler' => $stack,
            'base_uri' => 'https://sed.example.test',
            'headers' => [
                'content-type' => 'application/json',
                'Authorization' => 'Bearer sed-token-test',
            ],
            'timeout' => 10.0,
        ]);
    }

    /**
     * @template T of object
     * @param class-string<T> $className
     * @return T
     */
    private function instantiateDataSource(string $className, Client $client): object
    {
        $ref = new ReflectionClass($className);
        $instance = $ref->newInstanceWithoutConstructor();

        $prop = new ReflectionProperty($className, 'client');
        $prop->setValue($instance, $client);

        return $instance;
    }
}
