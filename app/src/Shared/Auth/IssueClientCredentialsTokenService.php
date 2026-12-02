<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

use Tag\Shared\Auth\ApiClient\ApiClientCredentials;
use Tag\Shared\Auth\ApiClient\ApiClientRepository;
use Tag\Shared\Auth\Jwt\JwtIssuer;
use Tag\Shared\Auth\RateLimit\AuthRateLimiter;

use function base64_decode;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function password_hash;
use function password_verify;
use function preg_split;
use function str_contains;
use function stripos;
use function substr;
use function trim;
use function urldecode;

use const PASSWORD_BCRYPT;

/**
 * Caso de uso para emissão de access token M2M (`POST /api/v1/oauth/token`, `grant_type=client_credentials`).
 *
 * Garantias de segurança:
 * - aplica limite de tentativas (`AuthRateLimiter`) antes de verificar bcrypt;
 * - cliente inexistente e segredo errado executam ambos `password_verify` (custo bcrypt 10) e devolvem
 *   exatamente a mesma resposta 401 `invalid_client` + `WWW-Authenticate: Basic`;
 * - valida `grant_type=client_credentials` e `scope` pedido ⊆ `api_client.scopes`;
 * - emite JWT HS256 de 15 minutos (`sub=client:<id>`, sem `school`/`year`, sem papéis RBAC), atualiza
 *   `last_used_at` e registra a emissão sem expor o token.
 */
final class IssueClientCredentialsTokenService
{
    /**
     * Hash bcrypt cost=10 gerado em runtime (uma única vez por worker) para equalizar o tempo de
     * `password_verify()` quando o `client_id` não existe, sem manter nenhum hash literal no código.
     */
    private static ?string $timingPadHash = null;

    public function __construct(
        private readonly ApiClientRepository $clients,
        private readonly AuthRateLimiter $rateLimiter,
        private readonly JwtIssuer $jwtIssuer,
        private readonly AuthAuditLogger $auditLogger,
    ) {
    }

    public function handle(IssueClientCredentialsTokenInput $input, UserContext $actor): IssueClientCredentialsTokenResult
    {
        if (!$actor->isMachine) {
            throw OAuthErrorException::invalidRequest('Fluxo client_credentials é exclusivo para integrações M2M.');
        }

        $basic = $this->parseBasicCredentials($input->authorizationHeader);
        $decision = $this->rateLimiter->consume($input->clientIp, $basic['clientId'] ?? null);
        if (!$decision->allowed) {
            throw OAuthErrorException::rateLimitExceeded($decision->retryAfterSeconds);
        }

        if ($basic === null) {
            throw OAuthErrorException::invalidClient();
        }

        $credentials = $this->authenticateClient($basic['clientId'], $basic['clientSecret']);
        $this->validateGrantType($input->grantType);
        $grantedScopes = $this->resolveScopes($input->scope, $credentials->scopes);

        $claims = new Claims(
            subject: 'client:' . $credentials->clientId,
            kind: SubjectKind::Client,
            scopes: $grantedScopes,
            school: null,
            year: null,
            sessionId: null,
        );

        $token = $this->jwtIssuer->issue($claims, $input->issuerHost, $input->tenant);
        $this->clients->touchLastUsedAt($credentials->id, $token->issuedAt);
        $this->auditLogger->logTokenIssued(
            clientId: $credentials->clientId,
            serviceUserId: $credentials->serviceUserId,
            scopes: $grantedScopes,
            jti: $token->jti,
            tenant: $input->tenant,
        );

        return new IssueClientCredentialsTokenResult(
            accessToken: $token->token,
            tokenType: 'Bearer',
            expiresIn: $token->expiresIn,
            scope: implode(' ', $grantedScopes),
        );
    }

    private function authenticateClient(string $clientId, string $clientSecret): ApiClientCredentials
    {
        $credentials = $this->clients->findCredentialsByClientId($clientId);
        $hashToVerify = $credentials !== null ? $credentials->secretHash : self::timingPadHash();
        $secretMatches = password_verify($clientSecret, $hashToVerify);

        if ($credentials === null || !$secretMatches || !$credentials->active || !$credentials->serviceUserActive) {
            throw OAuthErrorException::invalidClient();
        }

        return $credentials;
    }

    private static function timingPadHash(): string
    {
        self::$timingPadHash ??= password_hash('tag-oauth-timing-pad', PASSWORD_BCRYPT, ['cost' => 10]);

        return self::$timingPadHash;
    }

    private function validateGrantType(?string $grantType): void
    {
        $trimmed = $grantType !== null ? trim($grantType) : '';
        if ($trimmed === '') {
            throw OAuthErrorException::invalidRequest('O parâmetro grant_type é obrigatório.');
        }

        if ($trimmed !== 'client_credentials') {
            throw OAuthErrorException::unsupportedGrantType();
        }
    }

    /**
     * @param list<string> $allowedScopes
     *
     * @return list<string>
     */
    private function resolveScopes(?string $requestedScope, array $allowedScopes): array
    {
        if ($requestedScope === null || trim($requestedScope) === '') {
            return $allowedScopes;
        }

        $parts = preg_split('/\s+/', trim($requestedScope));
        if (!is_array($parts)) {
            throw OAuthErrorException::invalidScope();
        }

        $granted = [];
        foreach ($parts as $scope) {
            if ($scope === '' || !in_array($scope, $allowedScopes, true)) {
                throw OAuthErrorException::invalidScope();
            }
            if (!in_array($scope, $granted, true)) {
                $granted[] = $scope;
            }
        }

        return $granted;
    }

    /**
     * @return array{clientId: string, clientSecret: string}|null
     */
    private function parseBasicCredentials(?string $authorizationHeader): ?array
    {
        $decoded = $this->decodeBasicHeader($authorizationHeader);
        if ($decoded === null || !str_contains($decoded, ':')) {
            return null;
        }

        [$rawId, $rawSecret] = explode(':', $decoded, 2);
        $clientId = trim(urldecode($rawId));
        $clientSecret = urldecode($rawSecret);

        return ($clientId !== '' && $clientSecret !== '')
            ? ['clientId' => $clientId, 'clientSecret' => $clientSecret]
            : null;
    }

    private function decodeBasicHeader(?string $authorizationHeader): ?string
    {
        if ($authorizationHeader === null) {
            return null;
        }

        $trimmed = trim($authorizationHeader);
        if (stripos($trimmed, 'Basic ') !== 0) {
            return null;
        }

        $decoded = base64_decode(trim(substr($trimmed, 6)), true);

        return $decoded !== false ? $decoded : null;
    }
}
