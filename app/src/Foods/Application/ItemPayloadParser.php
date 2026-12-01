<?php

declare(strict_types=1);

namespace Tag\Foods\Application;

use Tag\Shared\Exception\ValidationFailedException;

use function is_finite;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function mb_strlen;
use function preg_match;
use function trim;

/**
 * Valida e converte o corpo do POST que o br-nham manda nas duas operações (aceite e recebimento): os mesmos cinco
 * campos, com as mesmas regras. Os dois `…Input` delegam para cá.
 *
 * O legado não validava nada (lia `getPost` e gravava). Agora um campo ausente ou malformado vira 422 com o campo
 * na resposta, em vez de gravar lixo. O que o legado aceitava continua aceito: o `requestId` e o CPF são comparados
 * como vierem (sem normalizar), e o CPF não é conferido aqui (CPF desconhecido é regra do service).
 *
 * @phpstan-type Payload array{requestReferenceId: string, foodId: int, farmerCpf: string, amount: float, measurementUnit: string}
 */
final class ItemPayloadParser
{
    /** Tamanho máximo da unidade (regra `length max 7` dos models `FoodRequestItem*`). */
    private const int UNIT_MAX_LENGTH = 7;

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
            $errors['amount'] = ['A quantidade deve ser um número maior ou igual a zero.'];
        }

        $unit = self::text($data['measurementUnit'] ?? null);
        if ($unit === null || mb_strlen($unit) > self::UNIT_MAX_LENGTH) {
            $errors['measurementUnit'] = ['A unidade de medida é obrigatória e tem no máximo 7 caracteres.'];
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
            'measurementUnit' => $unit ?? '',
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

        return is_finite($amount) && $amount >= 0.0 ? $amount : null;
    }
}
