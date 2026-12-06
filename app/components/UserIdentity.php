<?php

use Tag\Shared\Auth\Application\PasswordAuthenticator;
use Tag\Shared\Auth\Infrastructure\Yii\YiiUserAccountRepository;
use Tag\Shared\Auth\LoginInfo;

class UserIdentity extends CUserIdentity
{
    public function isMd5($string)
    {
        return PasswordAuthenticator::isMd5Hash((string) $string);
    }

    /**
     * Delega a regra de senha (guarda de usuário inexistente/inativo, upgrade MD5 -> bcrypt, papéis e escolas
     * permitidas) ao `PasswordAuthenticator`, o mesmo usado pelo `auth/login` da API (R4-API-01), e só grava
     * na sessão os mesmos estados de antes.
     */
    public function authenticate()
    {
        $authenticator = new PasswordAuthenticator(new YiiUserAccountRepository());
        $user = $authenticator->authenticate((string) $this->username, (string) $this->password);

        if ($user === null) {
            $this->errorCode = self::ERROR_USERNAME_INVALID;

            return false;
        }

        $this->setState('hardfoot', $user->hardfoot);
        $this->setState('version', '2.10.1');
        // Só id, username e name: o hash da senha nunca entra na sessão.
        $this->setState('loginInfos', new LoginInfo($user->id, $user->username, $user->name));
        // Só INEP e nome de cada escola: os registros do ActiveRecord ficariam serializados na sessão.
        $this->setState('usersSchools', $user->allowedSchools);
        $this->setState('school', $user->initialSchool ?? ($user->hardfoot ? null : ''));
        $this->errorCode = self::ERROR_NONE;

        return true;
    }
}
