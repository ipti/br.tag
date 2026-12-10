<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

use DateTimeImmutable;

use function is_int;
use function is_string;
use function trim;

/**
 * Janela de elegibilidade de uma matricula para lancamento de frequencia.
 *
 * Objeto de valor puro (sem ActiveRecord nem Yii::app()).
 */
final readonly class EnrollmentWindow
{
    public function __construct(
        public ?string $status,
        public ?DateTimeImmutable $enrollmentDate = null,
        public ?DateTimeImmutable $transferDate = null,
        public ?DateTimeImmutable $schoolReadmissionDate = null,
        public ?DateTimeImmutable $classTransferDate = null,
    ) {
    }

    /**
     * Converte atributos crus (strings do banco ou null) nos formatos historicos do TAG:
     * - `enrollment_date` e `transfer_date`: `Y-m-d`
     * - `school_readmission_date` e `class_transfer_date`: `d/m/Y`
     */
    public static function fromRaw(
        mixed $status,
        mixed $enrollmentDate,
        mixed $transferDate,
        mixed $schoolReadmissionDate,
        mixed $classTransferDate,
    ): self {
        $normalizedStatus = null;
        if (is_int($status)) {
            $normalizedStatus = (string) $status;
        } elseif (is_string($status) && trim($status) !== '') {
            $normalizedStatus = trim($status);
        }

        return new self(
            status: $normalizedStatus,
            enrollmentDate: self::parseDate($enrollmentDate, 'Y-m-d'),
            transferDate: self::parseDate($transferDate, 'Y-m-d'),
            schoolReadmissionDate: self::parseDate($schoolReadmissionDate, 'd/m/Y'),
            classTransferDate: self::parseDate($classTransferDate, 'd/m/Y'),
        );
    }

    public static function parseDate(mixed $raw, string $format): ?DateTimeImmutable
    {
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        $trimmed = trim($raw);
        $parsed = DateTimeImmutable::createFromFormat('!' . $format, $trimmed);
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $parsed === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
        ) {
            return null;
        }

        return $parsed;
    }
}
