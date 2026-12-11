<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use Classroom;
use Yii;

use function is_array;
use function is_int;
use function is_string;

/**
 * Valida e grava a turma (`Classroom`, ActiveRecord legado). Nenhum ActiveRecord sai desta classe.
 *
 * Não é `final` para o teste unitário do service poder substituí-la por um dublê.
 */
class ClassroomWriteRepository
{
    /**
     * Valida a turma sem gravar.
     *
     * @param array<string, mixed> $formAttributes     o que veio do formulário (atribuição em massa: só atributos seguros)
     * @param array<string, mixed> $computedAttributes colunas definidas pelo cadastro (atribuídas uma a uma)
     *
     * @return array<string, list<string>> erros por campo (vazio se válida)
     */
    public function validate(array $formAttributes, array $computedAttributes): array
    {
        $classroom = $this->build($formAttributes, $computedAttributes);
        $classroom->validate();

        return self::errorsOf($classroom);
    }

    /**
     * Valida e grava a turma. Devolve o id, ou `null` se a validação ou a gravação falhar.
     *
     * @param array<string, mixed> $formAttributes
     * @param array<string, mixed> $computedAttributes
     */
    public function create(array $formAttributes, array $computedAttributes): ?int
    {
        $classroom = $this->build($formAttributes, $computedAttributes);

        if (!$classroom->validate() || !$classroom->save()) {
            return null;
        }

        $id = $classroom->getPrimaryKey();

        return is_int($id) ? $id : (is_string($id) ? (int) $id : null);
    }

    /**
     * Erro de "dia da semana obrigatório" (`week_days_sunday`), com o texto traduzido como o legado.
     *
     * @return array<string, list<string>>
     */
    public function weekDaysRequiredErrors(): array
    {
        return [
            'week_days_sunday' => [Yii::t('default', 'Week Days') . ' ' . Yii::t('default', 'cannot be blank')],
        ];
    }

    /**
     * @param array<string, mixed> $formAttributes
     * @param array<string, mixed> $computedAttributes
     */
    private function build(array $formAttributes, array $computedAttributes): Classroom
    {
        $classroom = new Classroom();
        $classroom->setAttributes($formAttributes);
        foreach ($computedAttributes as $name => $value) {
            $classroom->setAttribute($name, $value);
        }

        return $classroom;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function errorsOf(Classroom $classroom): array
    {
        $errors = [];
        foreach ($classroom->getErrors() as $attribute => $messages) {
            $list = [];
            if (is_array($messages)) {
                foreach ($messages as $message) {
                    if (is_string($message)) {
                        $list[] = $message;
                    }
                }
            }
            $errors[(string) $attribute] = $list;
        }

        return $errors;
    }
}
