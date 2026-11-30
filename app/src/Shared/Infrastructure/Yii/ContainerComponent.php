<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use CApplicationComponent;
use DI\Container;
use LogicException;
use Yii;

use function preg_replace;
use function sprintf;

/**
 * Componente `container` do Yii: expõe o container PHP-DI.
 *
 * O Yii só cria o componente na primeira vez que ele é usado, e o container só é montado na primeira chamada a
 * `getContainer()`. Com `compile` ligado (o `main.php` liga fora do modo debug, ou seja, em produção), o container
 * é compilado em `<runtime>/di/<cacheKey>`.
 *
 * Uso nos controllers: `$this->service(ClasseDoService::class)`.
 */
final class ContainerComponent extends CApplicationComponent
{
    /**
     * @var bool compila o container (mais rápido; o PHP-DI grava os arquivos com o usuário do PHP)
     */
    public bool $compile = false;

    /**
     * @var string identifica a versão do código: o container compilado fica em `<runtime>/di/<cacheKey>`, então um
     *             deploy novo (outro valor) nunca reaproveita o compilado do anterior, mesmo que o runtime persista
     */
    public string $cacheKey = 'default';

    private ?Container $container = null;

    public function getContainer(): Container
    {
        if ($this->container === null) {
            $this->container = ContainerFactory::create($this->compilationPath());
        }

        return $this->container;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    public function get(string $id): object
    {
        $service = $this->getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new LogicException(sprintf('O container devolveu um objeto que não é do tipo %s.', $id));
        }

        return $service;
    }

    private function compilationPath(): ?string
    {
        if (!$this->compile) {
            return null;
        }

        // A chave vira nome de pasta: só letras, números, ponto, hífen e sublinhado.
        $key = preg_replace('/[^A-Za-z0-9._-]/', '_', $this->cacheKey);
        if ($key === null || $key === '') {
            $key = 'default';
        }

        return Yii::app()->getRuntimePath() . '/di/' . $key;
    }
}
