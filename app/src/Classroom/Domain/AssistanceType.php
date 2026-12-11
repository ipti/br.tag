<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

/**
 * Tipo de atendimento que o cadastro de turma grava em `classroom.assistance_type`.
 *
 * Só os três tipos que o formulário deriva das marcações da tela existem aqui (os valores 1, 2 e 3, classe hospitalar,
 * unidade socioeducativa e prisional, não são calculados pelo cadastro).
 */
enum AssistanceType: int
{
    case Schooling = 0;
    case Complementary = 4;
    case Aee = 5;

    /**
     * Preserva a precedência do legado (`DefaultController::defineAssistanceType`): AEE, depois atividade
     * complementar, depois escolarização. Sem nenhuma marcação devolve `null` (o legado grava a coluna nula).
     */
    public static function fromFlags(bool $aee, bool $complementary, bool $schooling): ?self
    {
        if ($aee) {
            return self::Aee;
        }
        if ($complementary) {
            return self::Complementary;
        }
        if ($schooling) {
            return self::Schooling;
        }

        return null;
    }
}
