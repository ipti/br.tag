<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Infrastructure\Yii;

use CDbConnection;
use Tag\Shared\Auth\ApiClient\ApiClientRepository;
use Tag\Shared\Auth\ApiClient\Infrastructure\Yii\YiiApiClientRepository;
use Tag\Shared\Auth\AuthenticatedPrincipal;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\PrincipalResolver;
use Tag\Shared\Auth\SchoolRef;
use Tag\Shared\Auth\SqlRowMapper;
use Tag\Shared\Auth\SubjectKind;
use Yii;

use function ctype_digit;
use function is_array;
use function substr;

/**
 * Resolve `Claims` validadas de um JWT em `AuthenticatedPrincipal` consultando `api_client`/`users` no Yii.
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
            hardfoot: false,
        );
    }

    private function resolveUser(Claims $claims): ?AuthenticatedPrincipal
    {
        $rawId = substr($claims->subject, 5);
        if (!ctype_digit($rawId)) {
            return null;
        }

        $userId = (int) $rawId;
        $db = $this->db();
        $row = $db
            ->createCommand('SELECT id, username, name, active FROM users WHERE id = :id')
            ->queryRow(true, [':id' => $userId]);

        if (!is_array($row) || SqlRowMapper::asInt($row['active'] ?? 0) !== 1) {
            return null;
        }

        $schoolRows = $db
            ->createCommand(
                'SELECT s.inep_id, s.name '
                . 'FROM users_school us '
                . 'INNER JOIN school_identification s ON s.inep_id = us.school_fk '
                . 'WHERE us.user_fk = :id ORDER BY s.name ASC',
            )
            ->queryAll(true, [':id' => $userId]);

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
            hardfoot: false,
        );
    }

    private function db(): CDbConnection
    {
        return $this->connection ?? Yii::app()->getDb();
    }
}
