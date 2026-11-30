<?php

enum StudentEnrollmentStatusSGP: int
{
    case INFORMACAO_INCORRETA = 1;
    case TRANSFERENCIA_MESMA_REDE = 2;
    case TRANSFERENCIA_OUTRA_REDE_PUBLICA = 3;
    case TRANSFERENCIA_OUTRA_REDE_PRIVADA = 4;
    case TRANSFERENCIA_REDE_NAO_IDENTIFICADA = 5;
    case EVASAO = 6;
    case ABANDONO = 7;
    case OBITO_INFORMADO = 8;
    case RECLASSIFICACAO = 9;
    case APROVADO = 10;
    case CONCLUINTE = 11;
    case REPROVADO = 12;
    case CONCLUINTE_ENCCEJA_400H = 19;
    case TRANSFERENCIA_ENTRE_MODALIDADES = 21;
    case TRANCAMENTO_CURSO_TECNICO = 22;

    public function label(): string
    {
        return match ($this) {
            self::INFORMACAO_INCORRETA => 'Informação Incorreta',
            self::TRANSFERENCIA_MESMA_REDE => 'Transferência para outra unidade escolar dentro da mesma rede',
            self::TRANSFERENCIA_OUTRA_REDE_PUBLICA => 'Transferência para outra unidade escolar em outra rede pública',
            self::TRANSFERENCIA_OUTRA_REDE_PRIVADA => 'Transferência para outra unidade escolar em outra rede privada',
            self::TRANSFERENCIA_REDE_NAO_IDENTIFICADA => 'Transferência para outra rede não identificada',
            self::EVASAO => 'Evasão',
            self::ABANDONO => 'Abandono',
            self::OBITO_INFORMADO => 'Óbito Informado',
            self::RECLASSIFICACAO => 'Reclassificação',
            self::APROVADO => 'Aprovado',
            self::CONCLUINTE => 'Concluinte',
            self::REPROVADO => 'Reprovado',
            self::CONCLUINTE_ENCCEJA_400H => 'Concluinte Encceja + 400h',
            self::TRANSFERENCIA_ENTRE_MODALIDADES => 'Transferência entre modalidades (EM <> EJA)',
            self::TRANCAMENTO_CURSO_TECNICO => 'Trancamento de matrícula em curso técnico',
        };
    }
}
