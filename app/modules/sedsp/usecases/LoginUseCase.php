<?php

Yii::import('application.modules.sedsp.models.*');
Yii::import('application.modules.sedsp.datasources.sed.*');
Yii::import('application.modules.sedsp.datasources.tag.*');

/**
 * @property StudentTAGDataSource $studentTAGDataSource
 * @property UsuarioSEDDataSource $UsuarioSEDDataSource
 */
class LoginUseCase
{
    public const MISSING_CREDENTIALS_MESSAGE = 'Credenciais da SED não configuradas (SEDSP_USER e SEDSP_PASSWORD).';

    private $UsuarioSEDDataSource;

    /**
     * Usuário e senha do TAG na SEDSP, vindos do ambiente (SEDSP_USER e SEDSP_PASSWORD).
     * Sem as duas variáveis não há tentativa de login.
     *
     * @return array{user: string, password: string}|null
     */
    public static function credentialsFromEnv(): ?array
    {
        $user = (string) getenv('SEDSP_USER');
        $password = (string) getenv('SEDSP_PASSWORD');

        return $user === '' || $password === '' ? null : ['user' => $user, 'password' => $password];
    }

    public function __construct($UsuarioSEDDataSource = null)
    {
        $this->UsuarioSEDDataSource = $UsuarioSEDDataSource ?? new UsuarioSEDDataSource();
    }

    /**
     * Login into SED API and set SED_TOKEN on Yii State
     *
     * Access Token using the code below
     * <code>
     *  <?php
     *      Yii::app()->user->getState("SED_TOKEN");
     *  ?>
     * </code>
     * @param string $user
     * @param string $password
     * @return string Token
     */
    public function exec($user, $password)
    {
        $authJson = $this->UsuarioSEDDataSource->login($user, $password);
        $auth = new Autenticacao($authJson);
        $cookie = new CHttpCookie('SED_TOKEN', $auth->getAutenticacao());
        $cookie->expire = time() + 60 * 15;
        Yii::app()->request->cookies['SED_TOKEN'] = $cookie;
        //Yii::app()->user->setState("SED_TOKEN", $auth->getAutenticacao());
        return Yii::app()->request->cookies['SED_TOKEN']->value;
    }

    public function checkSEDToken()
    {
        try {
            if (!isset(Yii::app()->request->cookies['SED_TOKEN'])) {
                $credentials = self::credentialsFromEnv();
                if ($credentials === null) {
                    return self::MISSING_CREDENTIALS_MESSAGE;
                }
                $this->exec($credentials['user'], $credentials['password']);
            }
        } catch (\Throwable $th) {
            return $th->getMessage();
        }
    }
}
