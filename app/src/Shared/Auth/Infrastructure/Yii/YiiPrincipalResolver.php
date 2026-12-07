<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Infrastructure\Yii;

use CDbConnection;
use IAuthManager;
use Tag\Shared\Auth\ApiClient\ApiClientRepository;
use Tag\Shared\Auth\ApiClient\Infrastructure\Yii\YiiApiClientRepository;
use Tag\Shared\Auth\Application\PasswordAuthenticator;
use Tag\Shared\Auth\AuthenticatedPrincipal;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\PrincipalResolver;
use Tag\Shared\Auth\SchoolRef;
use Tag\Shared\Auth\SqlRowMapper;
use Tag\Shared\Auth\SubjectKind;
use Yii;

use function ctype_digit;
use function implode;
use function is_array;
use function str_starts_with;
use function substr;

/**
 * Resolve `Claims` validadas de um JWT em `AuthenticatedPrincipal` consultando `api_client`/`users` no Yii.
 *
 * Mantém postura fail-closed para `hardfoot`: clientes M2M recebem `hardfoot: true`, e usuários só recebem
 * `hardfoot: false` quando possuem explicitamente um dos papéis irrestritos do `UserIdentity`.
 */
final class YiiPrincipalResolver implements PrincipalResolver
{
    private readonly ApiClientRepository $clients;

    public function __construct(
        private readonly ?CDbConnection $connection = null,
        ?ApiClientRepository $clients = null,
    ) {
        $this->clients = $clients ?? new YiiApiClientRepository($connection);
    }

    public function resolve(Claims $claims): ?AuthenticatedPrincipal
    {
        if ($claims->kind === SubjectKind::Client) {
            return $this->resolveClient($claims);
        }

        return $this->resolveUser($claims);
    }

    private function resolveClient(Claims $claims): ?AuthenticatedPrincipal
    {
        if (!str_starts_with($claims->subject, 'client:')) {
            return null;
        }

        $clientId = substr($claims->subject, 7);
        $credentials = $this->clients->findCredentialsByClientId($clientId);
        if ($credentials === null || !$credentials->active || !$credentials->serviceUserActive) {
            return null;
        }

        return new AuthenticatedPrincipal(
            claims: $claims,
            login: new LoginInfo(
                id: $credentials->serviceUserId,
                username: $credentials->serviceUsername,
                name: $credentials->name,
            ),
            usersSchools: [],
            hardfoot: true,
        );
    }

    private function resolveUser(Claims $claims): ?AuthenticatedPrincipal
    {
        $userId = self::parseNumericUserId($claims->subject);
        if ($userId === null) {
            return null;
        }

        $db = $this->db();
        $row = $db
            ->createCommand('SELECT id, username, name, active FROM users WHERE id = :id')
            ->queryRow(true, [':id' => $userId]);

        if (!is_array($row) || SqlRowMapper::asInt($row['active'] ?? 0) !== 1) {
            return null;
        }

        $hardfoot = !$this->hasUnrestrictedRole($db, $userId);
        $schoolRows = $hardfoot
            ? $db
                ->createCommand(
                    'SELECT s.inep_id, s.name '
                    . 'FROM users_school us '
                    . 'INNER JOIN school_identification s ON s.inep_id = us.school_fk '
                    . 'WHERE us.user_fk = :id ORDER BY us.id ASC',
                )
                ->queryAll(true, [':id' => $userId])
            : $db
                ->createCommand("SELECT inep_id, name FROM school_identification WHERE situation = '1' ORDER BY name ASC")
                ->queryAll(true);

        $schools = [];
        foreach ($schoolRows as $schoolRow) {
            if (is_array($schoolRow)) {
                $schools[] = new SchoolRef(
                    inep: SqlRowMapper::asString($schoolRow['inep_id'] ?? null),
                    name: SqlRowMapper::asString($schoolRow['name'] ?? null),
                );
            }
        }

        return new AuthenticatedPrincipal(
            claims: $claims,
            login: new LoginInfo(
                id: SqlRowMapper::asInt($row['id'] ?? null),
                username: SqlRowMapper::asString($row['username'] ?? null),
                name: SqlRowMapper::asString($row['name'] ?? null),
            ),
            usersSchools: $schools,
            hardfoot: $hardfoot,
        );
    }

    private static function parseNumericUserId(string $subject): ?int
    {
        if (!str_starts_with($subject, 'user:')) {
            return null;
        }

        $rawId = substr($subject, 5);

        return ctype_digit($rawId) ? (int) $rawId : null;
    }

    private function hasUnrestrictedRole(CDbConnection $db, int $userId): bool
    {
        $placeholders = [];
        $params = [':uid' => (string) $userId];
        foreach (PasswordAuthenticator::UNRESTRICTED_ROLES as $index => $role) {
            $key = ':r' . $index;
            $placeholders[] = $key;
            $params[$key] = $role;
        }

        $found = $db
            ->createCommand(
                'SELECT 1 FROM auth_assignment '
                . 'WHERE userid = :uid AND itemname IN (' . implode(', ', $placeholders) . ') '
                . 'LIMIT 1',
            )
            ->queryScalar($params);

        if ($found !== false) {
            return true;
        }

        $authManager = Yii::app()->getComponent('authManager');
        if ($authManager instanceof IAuthManager) {
            foreach (PasswordAuthenticator::UNRESTRICTED_ROLES as $role) {
                if ($authManager->checkAccess($role, $userId)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function db(): CDbConnection
    {
        return $this->connection ?? Yii::app()->getDb();
    }
}
