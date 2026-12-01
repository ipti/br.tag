<?php

declare(strict_types=1);

namespace Tag\Foods\Application;

use Tag\Foods\Domain\MeasurementUnit;
use Tag\Shared\Exception\ValidationFailedException;

use function implode;
use function is_finite;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function preg_match;
use function trim;

/**
 * Valida e converte o corpo do POST que o br-nham manda nas duas operações (aceite e recebimento): os mesmos cinco
 * campos, com as mesmas regras. Os dois `…Input` delegam para cá.
 *
 * O legado não validava nada (lia `getPost` e gravava). Agora um campo ausente ou malformado vira 422 com o campo
 * na resposta, em vez de gravar lixo (ou de o banco lançar uma exceção, que virava 500). O `requestId` e o CPF são
 * comparados como vierem (sem normalizar), e o CPF e o alimento não são conferidos aqui (CPF e alimento
 * desconhecidos são regra do service). A quantidade precisa ser maior que zero e a unidade, uma das do ENUM do
 * banco (em qualquer caixa; o valor devolvido é a grafia do banco).
 *
 * @phpstan-type Payload array{requestReferenceId: string, foodId: int, farmerCpf: string, amount: float, measurementUnit: string}
 */
final class ItemPayloadParser
{
    /**
     * @param array<array-key, mixed> $data
     *
     * @return Payload
     *
     * @throws ValidationFailedException
     */
    public static function parse(array $data): array
    {
        $errors = [];

        $requestReferenceId = self::text($data['requestId'] ?? null);
        if ($requestReferenceId === null) {
            $errors['requestId'] = ['O identificador da solicitação é obrigatório.'];
        }

        $foodId = self::positiveInt($data['foodId'] ?? null);
        if ($foodId === null) {
            $errors['foodId'] = ['O identificador do alimento é inválido.'];
        }

        $farmerCpf = self::text($data['farmerCpf'] ?? null);
        if ($farmerCpf === null) {
            $errors['farmerCpf'] = ['O CPF do agricultor é obrigatório.'];
        }

        $amount = self::amount($data['amount'] ?? null);
        if ($amount === null) {
            $errors['amount'] = ['A quantidade deve ser um número maior que zero.'];
        }

        $unitText = self::text($data['measurementUnit'] ?? null);
        $unit = $unitText === null ? null : MeasurementUnit::fromInput($unitText);
        if ($unit === null) {
            $errors['measurementUnit'] = ['A unidade de medida deve ser uma de: ' . implode(', ', MeasurementUnit::values()) . '.'];
        }

        if ($errors !== []) {
            throw new ValidationFailedException($errors);
        }

        // Sem erro, nenhum dos cinco é nulo: o `?? padrão` só existe para o tipo do retorno (o PHPStan prova isso só para o primeiro).
        return [
            'requestReferenceId' => $requestReferenceId,
            'foodId' => $foodId ?? 0,
            'farmerCpf' => $farmerCpf ?? '',
            'amount' => $amount ?? 0.0,
            'measurementUnit' => $unit->value ?? '',
        ];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private static function positiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        return is_string($value) && preg_match('/^[1-9]\d*$/D', $value) === 1 ? (int) $value : null;
    }

    private static function amount(mixed $value): ?float
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }

        $amount = (float) $value;

        return is_finite($amount) && $amount > 0.0 ? $amount : null;
    }
}
