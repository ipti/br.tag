<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RefreshToken;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Tag\Shared\Auth\AuthStorageException;
use Tag\Shared\Auth\Jwt\KeyRing;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\AccessDeniedException;

use function bin2hex;
use function hash;
use function random_bytes;
use function strlen;
use function trim;

/**
 * Serviço de aplicação para emissão, rotação, detecção de reuso e revogação de refresh tokens (B4).
 *
 * Regras:
 * - token opaco de 256 bits, persistido apenas como SHA-256 hex;
 * - rotaciona a cada uso dentro de transação (`TransactionManager`);
 * - reuso de token já trocado revoga toda a família (a revogação é confirmada antes de lançar 401);
 * - expira após 30 dias de ociosidade ou 90 dias absolutos;
 * - troca de senha (`credential_fingerprint = HMAC(users.password)`) ou usuário inativo revogam a família.
 */
final class RefreshTokenService
{
    public const int DEFAULT_IDLE_TTL_DAYS = 30;

    public const int DEFAULT_ABSOLUTE_TTL_DAYS = 90;

    public function __construct(
        private readonly RefreshTokenRepository $repository,
        private readonly TransactionManager $transactions,
        private readonly KeyRing $keyRing,
        private readonly ClockInterface $clock,
        private readonly int $idleTtlDays = self::DEFAULT_IDLE_TTL_DAYS,
        private readonly int $absoluteTtlDays = self::DEFAULT_ABSOLUTE_TTL_DAYS,
    ) {
        if ($idleTtlDays <= 0 || $absoluteTtlDays <= 0 || $idleTtlDays > $absoluteTtlDays) {
            throw new InvalidArgumentException('Os prazos de expiração do refresh token são inválidos.');
        }
    }

    public function issue(
        int $userId,
        string $passwordHash,
        string $tenant,
        ?string $school = null,
        ?int $year = null,
        ?string $sessionId = null,
    ): IssuedRefreshToken {
        $cleanSchool = $this->validateOptionalSchool($school);
        $cleanYear = $this->validateOptionalYear($year);
        $sid = $this->resolveSessionId($sessionId);

        $now = $this->nowUtc();
        $rawToken = bin2hex(random_bytes(32));
        $newToken = new NewRefreshToken(
            tokenHash: hash('sha256', $rawToken),
            familyId: Uuid::uuid4()->toString(),
            userId: $userId,
            sessionId: $sid,
            school: $cleanSchool,
            year: $cleanYear,
            createdAt: $now,
            idleExpiresAt: $now->modify('+' . $this->idleTtlDays . ' days'),
            absoluteExpiresAt: $now->modify('+' . $this->absoluteTtlDays . ' days'),
            credentialFingerprint: $this->keyRing->credentialFingerprint($passwordHash, $tenant),
        );

        $record = $this->transactions->transactional(
            fn (): RefreshTokenRecord => $this->repository->insert($newToken),
        );

        return new IssuedRefreshToken($rawToken, $record);
    }

    /**
     * Valida e rotaciona um refresh token opaco.
     *
     * Revogações de segurança (reuso, expiração, troca de senha ou desativação) são gravadas e
     * confirmadas dentro da transação antes de lançar `AccessDeniedException(401)`, evitando rollback.
     *
     * @throws AccessDeniedException com código 401 quando o token for inválido, reutilizado, expirado ou revogado
     */
    public function rotate(
        string $rawToken,
        string $tenant,
        ?string $overrideSchool = null,
        ?int $overrideYear = null,
    ): IssuedRefreshToken {
        $trimmed = trim($rawToken);
        if ($trimmed === '') {
            throw new AccessDeniedException('Refresh token ausente ou inválido.', 401);
        }

        $cleanOverrideSchool = $this->validateOptionalSchool($overrideSchool);
        $cleanOverrideYear = $this->validateOptionalYear($overrideYear);

        if ($this->repository->hasActiveTransaction()) {
            throw new AuthStorageException(
                'RefreshTokenService::rotate() não pode ser executado dentro de uma transação externa ativa, pois um rollback do chamador desfaria a revogação de segurança da família.',
            );
        }

        $tokenHash = hash('sha256', $trimmed);
        $now = $this->nowUtc();

        $outcome = $this->transactions->transactional(
            fn (): array => $this->rotateInsideTransaction($tokenHash, $tenant, $now, $cleanOverrideSchool, $cleanOverrideYear),
        );

        if ($outcome['issued'] === null) {
            throw new AccessDeniedException($outcome['error'], 401);
        }

        return $outcome['issued'];
    }

    public function revokeFamily(string $familyId): void
    {
        $trimmed = trim($familyId);
        if ($trimmed === '') {
            return;
        }

        $now = $this->nowUtc();
        $this->transactions->transactional(function () use ($trimmed, $now): void {
            $this->repository->revokeFamily($trimmed, $now);
        });
    }

    public function revokeSession(int $userId, string $sessionId): void
    {
        $trimmed = trim($sessionId);
        if ($userId <= 0 || $trimmed === '') {
            return;
        }

        $now = $this->nowUtc();
        $this->transactions->transactional(function () use ($userId, $trimmed, $now): void {
            $this->repository->revokeBySessionId($userId, $trimmed, $now);
        });
    }

    public function updateSessionContext(int $userId, string $sessionId, ?string $school, int $year): void
    {
        $trimmed = trim($sessionId);
        if ($userId <= 0 || $trimmed === '') {
            return;
        }

        $cleanSchool = $this->validateOptionalSchool($school);
        $cleanYear = $this->validateOptionalYear($year);
        if ($cleanYear === null) {
            return;
        }

        $this->transactions->transactional(function () use ($userId, $trimmed, $cleanSchool, $cleanYear): void {
            $this->repository->updateActiveSessionContext($userId, $trimmed, $cleanSchool, $cleanYear);
        });
    }

    /**
     * @return array{issued: IssuedRefreshToken, error: null}|array{issued: null, error: string}
     */
    private function rotateInsideTransaction(
        string $tokenHash,
        string $tenant,
        DateTimeImmutable $now,
        ?string $overrideSchool,
        ?int $overrideYear,
    ): array {
        $record = $this->repository->findByTokenHashForUpdate($tokenHash);
        if ($record === null) {
            return ['issued' => null, 'error' => 'Refresh token inválido.'];
        }

        $rejection = $this->checkRecordEligibility($record, $now);
        $userState = $rejection === null ? $this->repository->findUserCredentialState($record->userId) : null;
        if ($rejection === null && !$this->isUserCredentialValid($userState, $record->credentialFingerprint, $tenant)) {
            $this->repository->revokeFamily($record->familyId, $now);
            $rejection = 'Credenciais revogadas ou usuário inativo.';
        }

        if ($rejection !== null) {
            return ['issued' => null, 'error' => $rejection];
        }

        return [
            'issued' => $this->issueReplacement($record, $userState->passwordHash, $tenant, $now, $overrideSchool, $overrideYear),
            'error' => null,
        ];
    }

    private function checkRecordEligibility(RefreshTokenRecord $record, DateTimeImmutable $now): ?string
    {
        $error = null;
        if ($record->usedAt !== null || $record->replacedById !== null) {
            $this->repository->revokeFamily($record->familyId, $now);
            $error = 'Refresh token reutilizado; família revogada.';
        } elseif ($record->revokedAt !== null) {
            $error = 'Refresh token revogado.';
        } elseif ($now >= $record->idleExpiresAt || $now >= $record->absoluteExpiresAt) {
            $this->repository->revokeFamily($record->familyId, $now);
            $error = 'Refresh token expirado.';
        }

        return $error;
    }

    /**
     * @phpstan-assert-if-true UserCredentialState $userState
     */
    private function isUserCredentialValid(?UserCredentialState $userState, string $fingerprint, string $tenant): bool
    {
        return $userState !== null
            && $userState->active
            && $this->keyRing->verifyCredentialFingerprint($fingerprint, $userState->passwordHash, $tenant);
    }

    private function issueReplacement(
        RefreshTokenRecord $record,
        string $passwordHash,
        string $tenant,
        DateTimeImmutable $now,
        ?string $overrideSchool,
        ?int $overrideYear,
    ): IssuedRefreshToken {
        $nextRawToken = bin2hex(random_bytes(32));
        $candidateIdle = $now->modify('+' . $this->idleTtlDays . ' days');
        $nextIdleExpiresAt = $candidateIdle < $record->absoluteExpiresAt ? $candidateIdle : $record->absoluteExpiresAt;

        $nextRecord = $this->repository->insert(new NewRefreshToken(
            tokenHash: hash('sha256', $nextRawToken),
            familyId: $record->familyId,
            userId: $record->userId,
            sessionId: $record->sessionId,
            school: $overrideSchool ?? $record->school,
            year: $overrideYear ?? $record->year,
            createdAt: $now,
            idleExpiresAt: $nextIdleExpiresAt,
            absoluteExpiresAt: $record->absoluteExpiresAt,
            credentialFingerprint: $this->keyRing->credentialFingerprint($passwordHash, $tenant),
        ));

        $this->repository->markUsedAndReplaced($record->id, $now, $nextRecord->id);

        return new IssuedRefreshToken($nextRawToken, $nextRecord);
    }

    private function nowUtc(): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
    }

    private function validateOptionalSchool(?string $school): ?string
    {
        if ($school === null) {
            return null;
        }

        $trimmed = trim($school);
        if ($trimmed === '' || strlen($trimmed) > 8) {
            throw new InvalidArgumentException('Código de escola inválido para refresh token (esperado entre 1 e 8 caracteres).');
        }

        return $trimmed;
    }

    private function validateOptionalYear(?int $year): ?int
    {
        if ($year !== null && $year <= 0) {
            throw new InvalidArgumentException('Ano letivo inválido para refresh token.');
        }

        return $year;
    }

    private function resolveSessionId(?string $sessionId): string
    {
        if ($sessionId === null) {
            return Uuid::uuid4()->toString();
        }

        $trimmed = trim($sessionId);
        if ($trimmed === '' || strlen($trimmed) > 36) {
            throw new InvalidArgumentException('Identificador de sessão (sid) inválido (esperado entre 1 e 36 caracteres).');
        }

        return $trimmed;
    }
}
