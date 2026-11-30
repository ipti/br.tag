<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Dependencies;

use DateTime;
use PHPUnit\Framework\TestCase;
use SagresEdu\AlunoTType;
use SagresEdu\DiretorTType;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validation;

use function count;

/**
 * Golden master (R1-BASE-09) para validar symfony/validator no modulo sagres
 * antes e depois do upgrade symfony/validator 4 -> 6.4.
 */
final class SagresValidatorGoldenMasterTest extends TestCase
{
    public function testDiretorTTypeValidatorAcceptsValidCpf(): void
    {
        $diretor = new DiretorTType();
        $violations = $diretor->validator('12345678901');

        self::assertSame(0, count($violations));
    }

    public function testDiretorTTypeValidatorRejectsShortCpf(): void
    {
        $diretor = new DiretorTType();
        $violations = $diretor->validator('12345');

        self::assertSame(1, count($violations));
        $constraint = $violations->get(0)->getConstraint();
        self::assertNotNull($constraint);
        self::assertSame(Length::class, $constraint::class);
    }

    public function testDiretorTTypeValidatorRejectsEmptyString(): void
    {
        $diretor = new DiretorTType();
        $violations = $diretor->validator('');

        self::assertSame(2, count($violations));
        $constraints = [];
        foreach ($violations as $violation) {
            $constraint = $violation->getConstraint();
            if ($constraint !== null) {
                $constraints[] = $constraint::class;
            }
        }
        self::assertContains(Length::class, $constraints);
        self::assertContains(NotBlank::class, $constraints);
    }

    public function testValidatorBuilderCanInstantiateAndValidateDto(): void
    {
        $validator = Validation::createValidatorBuilder()->getValidator();
        $aluno = (new AlunoTType())
            ->setCpfAluno('12345678901')
            ->setNome('ALUNO TESTE SAGRES')
            ->setDataNascimento(new DateTime('2015-03-10'))
            ->setPcd(false)
            ->setSexo(1)
            ->setJustSemCpf(0);

        $violations = $validator->validate($aluno, null, ['xsd_rules']);

        self::assertSame(0, count($violations));
    }
}
