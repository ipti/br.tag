<?php

class UsuarioSEDDataSource extends SedDataSource
{
    public function login($username, $password)
    {
        $response = $this->client->request('GET', '/ncaapi/api/Usuario/ValidarUsuario', [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($username . ':' . $password)
            ],
        ]);

        return $response->getBody()->getContents();
    }
}
