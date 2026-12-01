<?php

use Tag\Shared\Auth\LoginInfo;

class UserIdentity extends CUserIdentity
{
    public function isMd5($string)
    {
        $md5Pattern = '/^[a-fA-F0-9]{32}$/';
        return preg_match($md5Pattern, $string);
    }

    public function authenticate()
    {
        $record = Users::model()->findByAttributes(['username' => $this->username]);

        // Usuário que não existe: antes o `$record->password` abaixo era lido com `$record` nulo (aviso do PHP no login).
        if ($record === null) {
            $this->errorCode = self::ERROR_USERNAME_INVALID;

            return false;
        }

        if ($this->isMd5($record->password)) {
            if ($record->password === md5($this->password)) {
                $passwordHasher = new PasswordHasher();
                $record->password = $passwordHasher->bcriptHash($this->password);
                $record->save();
            } else {
                $this->errorCode = self::ERROR_PASSWORD_INVALID;
            }
        }

        if (!$record->active) {
            $this->errorCode = self::ERROR_USERNAME_INVALID;
        } elseif (!password_verify($this->password, $record->password)) {
            $this->errorCode = self::ERROR_PASSWORD_INVALID;
        } else {
            if (TagUtils::checkAccess(['admin', 'nutritionist', 'reader', 'guardian', 'superuser'], $record)) {
                $userSchools = [];
                $this->setState('hardfoot', false);
                //@done s2 - mostrar apenas escolas ativas
                $userSchools = SchoolIdentification::model()->findAllByAttributes(['situation' => '1'], ['select' => 'inep_id, name', 'order' => 'name']);
                $school = isset($userSchools[0]) ? $userSchools[0]->inep_id : '';
            } else {
                $this->setState('hardfoot', true);
                $userSchools = $record->usersSchools;
                $school = isset($record->usersSchools[0]->school_fk) ? $record->usersSchools[0]->school_fk : null;
            }
            $this->setState('version', '2.10.1');
            // Só id, username e name: o registro Users inteiro levaria o hash da senha para dentro da sessão.
            $this->setState('loginInfos', LoginInfo::fromRecord($record));
            $this->setState('usersSchools', $userSchools);
            $this->setState('school', $school);
            $this->errorCode = self::ERROR_NONE;
        }
        return !$this->errorCode;
    }
}
