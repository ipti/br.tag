<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Foods\Application\RegisterAcceptedItemInput;
use Tag\Foods\Application\RegisterReceivedItemInput;
use Tag\Shared\Exception\ValidationFailedException;

use function array_keys;
use function str_repeat;

/**
 * Os dois Inputs têm o mesmo corpo de POST e as mesmas regras (`ItemPayloadParser`).
 */
final class RegisterItemInputTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function validPost(): array
    {
        return [
            'requestId' => 'ref-0001',
            'foodId' => '101',
            'farmerCpf' => '11111111111',
            'amount' => '10',
            'measurementUnit' => 'Kg',
        ];
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function inputClasses(): array
    {
        return [
            'aceite' => [RegisterAcceptedItemInput::class],
            'recebimento' => [RegisterReceivedItemInput::class],
        ];
    }

    /**
     * @param class-string<RegisterAcceptedItemInput|RegisterReceivedItemInput> $class
     */
    #[DataProvider('inputClasses')]
    public function testBuildsTheInputFromTheBrNhamPost(string $class): void
    {
        $input = $class::fromArray(self::validPost());

        self::assertSame('ref-0001', $input->requestReferenceId);
        self::assertSame(101, $input->foodId);
        self::assertSame('11111111111', $input->farmerCpf);
        self::assertSame(10.0, $input->amount);
        self::assertSame('Kg', $input->measurementUnit);
    }

    /**
     * @param class-string<RegisterAcceptedItemInput|RegisterReceivedItemInput> $class
     */
    #[DataProvider('inputClasses')]
    public function testAcceptsNativeNumbersAndDecimalStrings(string $class): void
    {
        $input = $class::fromArray(['foodId' => 7, 'amount' => 2.5] + self::validPost());
        self::assertSame(7, $input->foodId);
        self::assertSame(2.5, $input->amount);

        self::assertSame(0.75, $class::fromArray(['amount' => '0.75'] + self::validPost())->amount);
    }

    /**
     * @param class-string<RegisterAcceptedItemInput|RegisterReceivedItemInput> $class
     */
    #[DataProvider('inputClasses')]
    public function testTheUnitIsAcceptedInAnyCaseAndNormalizedToTheDatabaseSpelling(string $class): void
    {
        foreach (['kg' => 'Kg', 'KG' => 'Kg', ' Kg ' => 'Kg', 'G' => 'g', 'L' => 'l', 'PACOTE' => 'pacote', 'Unidade' => 'unidade'] as $sent => $stored) {
            self::assertSame($stored, $class::fromArray(['measurementUnit' => $sent] + self::validPost())->measurementUnit, $sent);
        }
    }

    /**
     * @param class-string<RegisterAcceptedItemInput|RegisterReceivedItemInput> $class
     */
    #[DataProvider('inputClasses')]
    public function testEveryMissingFieldIsReportedAtOnce(string $class): void
    {
        try {
            $class::fromArray([]);
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $exception) {
            self::assertEqualsCanonicalizing(
                ['requestId', 'foodId', 'farmerCpf', 'amount', 'measurementUnit'],
                array_keys($exception->errors()),
            );
        }
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function invalidFields(): array
    {
        return [
            'requestId vazio' => ['requestId', ''],
            'requestId só espaços' => ['requestId', '   '],
            'requestId lista' => ['requestId', ['a']],
            'foodId zero' => ['foodId', '0'],
            'foodId negativo' => ['foodId', '-3'],
            'foodId decimal' => ['foodId', '1.5'],
            'foodId texto' => ['foodId', 'abc'],
            'foodId com quebra de linha' => ['foodId', "7\n"],
            'foodId lista' => ['foodId', [1]],
            'farmerCpf vazio' => ['farmerCpf', ''],
            'farmerCpf nulo' => ['farmerCpf', null],
            'amount texto' => ['amount', 'dez'],
            'amount zero' => ['amount', '0'],
            'amount zero decimal' => ['amount', '0.0'],
            'amount negativo' => ['amount', '-1'],
            'amount infinito' => ['amount', '1e999'],
            'amount lista' => ['amount', [1]],
            'amount booleano' => ['amount', true],
            'unidade vazia' => ['measurementUnit', ''],
            'unidade longa' => ['measurementUnit', str_repeat('x', 8)],
            'unidade fora do ENUM' => ['measurementUnit', 'litro'],
            'unidade com prefixo válido' => ['measurementUnit', 'Kgs'],
            'unidade lista' => ['measurementUnit', ['Kg']],
        ];
    }

    /**
     * @param class-string<RegisterAcceptedItemInput|RegisterReceivedItemInput> $class
     */
    #[DataProvider('invalidFieldsWithClass')]
    public function testAnInvalidFieldIsRejectedWithThatField(string $class, string $field, mixed $value): void
    {
        try {
            $class::fromArray([$field => $value] + self::validPost());
            self::fail('Era esperado ValidationFailedException para ' . $field . '.');
        } catch (ValidationFailedException $exception) {
            self::assertSame([$field], array_keys($exception->errors()));
        }
    }

    /**
     * @return array<string, array{class-string, string, mixed}>
     */
    public static function invalidFieldsWithClass(): array
    {
        $cases = [];
        foreach (self::invalidFields() as $name => [$field, $value]) {
            $cases['aceite: ' . $name] = [RegisterAcceptedItemInput::class, $field, $value];
            $cases['recebimento: ' . $name] = [RegisterReceivedItemInput::class, $field, $value];
        }

        return $cases;
    }

    public function testTheRequestIdAndTheCpfAreKeptExactlyAsSent(): void
    {
        // O legado comparava o texto como veio (sem trim nem normalização do CPF).
        $input = RegisterAcceptedItemInput::fromArray(['requestId' => ' ref ', 'farmerCpf' => '111.111.111-11'] + self::validPost());

        self::assertSame(' ref ', $input->requestReferenceId);
        self::assertSame('111.111.111-11', $input->farmerCpf);
    }
}
