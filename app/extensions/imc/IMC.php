<?php

use Tag\Student\Domain\Health\ImcClassifier;

/**
 * Fachada legada preservada para compatibilidade com `Yii::import('ext.imc.IMC')`.
 * A tabela e a regra de classificacao residem em `Tag\Student\Domain\Health\ImcClassifier`.
 */
class IMC
{
    public const DESNUTRICAO_GRAVE = ImcClassifier::DESNUTRICAO_GRAVE;
    public const DESNUTRICAO_MODERADA = ImcClassifier::DESNUTRICAO_MODERADA;
    public const DESNUTRICAO = ImcClassifier::DESNUTRICAO;
    public const NORMAL = ImcClassifier::NORMAL;
    public const SOBREPESO = ImcClassifier::SOBREPESO;
    public const OBESIDADE = ImcClassifier::OBESIDADE;

    public function imcSituation($imc)
    {
        return ImcClassifier::classifyAdult((float) $imc);
    }

    public function classificarIMCInfantil($imc, $idade, $genero)
    {
        return ImcClassifier::classifyChild((float) $imc, (int) $idade, (string) $genero);
    }
}
