<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Dependencies;

use ReflectionClass;
use SagresEdu\DiretorTType;
use SagresEdu\SagresConsultModel;
use Symfony\Component\Validator\Exception\MappingException;
use Tag\Tests\Support\IntegrationTestCase;

/**
 * Golden master (R1-BASE-09) para SagresConsultModel (JMS Serializer + Goetas handlers + symfony/validator).
 */
final class SagresConsultModelGoldenMasterTest extends IntegrationTestCase
{
    public function testGeneratesSagresEduXmlWithJmsSerializer(): void
    {
        $ref = new ReflectionClass(SagresConsultModel::class);
        /** @var SagresConsultModel $model */
        $model = $ref->newInstanceWithoutConstructor();

        $diretor = (new DiretorTType())
            ->setCpfDiretor('12345678901')
            ->setNrAto('ATO-001');

        $xml = $model->generatesSagresEduXML($diretor);

        self::assertStringContainsString('<edu:cpfDiretor>12345678901</edu:cpfDiretor>', $xml);
        self::assertStringContainsString('<edu:nrAto>ATO-001</edu:nrAto>', $xml);
    }

    public function testValidatorSagresEduExportXmlPreservesMappingExceptionOnDirectoryPath(): void
    {
        $ref = new ReflectionClass(SagresConsultModel::class);
        /** @var SagresConsultModel $model */
        $model = $ref->newInstanceWithoutConstructor();

        $diretor = (new DiretorTType())
            ->setCpfDiretor('12345678901')
            ->setNrAto('ATO-001');

        // Comportamento pre-existente em symfony/validator 4.4: glob() retorna o diretorio
        // sagresEduMetadata (nao arquivos), disparando MappingException em FileLoader.
        $this->expectException(MappingException::class);
        $model->validatorSagresEduExportXML($diretor);
    }
}
