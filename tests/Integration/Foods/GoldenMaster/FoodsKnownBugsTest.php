<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Foods\GoldenMaster;

use PHPUnit\Framework\TestCase;

/**
 * Testes de comportamento esperado para os defeitos conhecidos de `FoodrequestController` (pedidos de alimentos).
 *
 * O golden master (`FoodsGoldenMasterTest`) grava o comportamento ATUAL, com os defeitos. Cada teste abaixo descreve o
 * comportamento esperado depois de uma decisao de produto e fica incompleto ate a issue ser resolvida. Nao corrigir
 * no card R3-FOODS-01: cada defeito vira issue (titulos sugeridos no Handoff do card).
 */
final class FoodsKnownBugsTest extends TestCase
{
    public function testUnknownFarmerCpfShouldBeRejectedInsteadOfReadingNull(): void
    {
        // saveItemAccepted (FoodrequestController L300-314) e saveItemReceived (L283-298) leem `$farmer->id` de
        // FarmerRegister::findByAttributes(['cpf' => ...]) sem checar null. Com CPF inexistente o codigo grava o item
        // com farmer_fk NULL e responde sucesso (ver accepted_06 e received_04). Esperado: erro explicito (4xx) e
        // nenhum item gravado.
        $this->markTestIncomplete('Bug: FoodrequestController le $farmer->id de null quando o CPF do agricultor nao existe (grava farmer_fk NULL e responde sucesso). Issue sugerida: "Foods: rejeitar CPF de agricultor inexistente em updateAcceptedFoods/updateReceivedFoods".');
    }

    public function testReceivedAmountComparisonShouldRequireBothAmountAndUnitToMatch(): void
    {
        // checkItemsReceived (L316-356, condicao na L349) usa `amount != total && unit != unit`: so reprova quando
        // quantidade E unidade diferem. Quantidade menor com a mesma unidade conta como completa e finaliza
        // (ver received_03). Esperado: `||` (qualquer diferenca de quantidade ou unidade mantem a solicitacao aberta).
        $this->markTestIncomplete('Bug: checkItemsReceived usa && entre quantidade e unidade, entao recebimento parcial com a mesma unidade finaliza a solicitacao. Issue sugerida: "Foods: checkItemsReceived deve usar || ao comparar quantidade e unidade".');
    }

    public function testBusinessErrorsShouldNotRespondHttp200(): void
    {
        // Toda resposta das duas actions e `echo json_encode(...)` + Yii::app()->end() com HTTP 200, inclusive
        // `token nao informado`, `token nao autorizado` e `Nao foi possivel encontrar uma solicitacao com esse id`
        // (ver accepted_02..05 e received_05..07). Esperado: 401 sem header/token invalido, 404 para solicitacao
        // inexistente, 422 para dados invalidos. A mudanca quebra o cliente br-nham: exige decisao de produto.
        $this->markTestIncomplete('Bug: as actions de pedidos de alimentos respondem HTTP 200 mesmo em erro de autenticacao e de negocio. Issue sugerida: "Foods: usar status HTTP 401/404/422 nas actions do br-nham (alinhar com o cliente)".');
    }

    public function testAcceptedItemAndRequestStatusShouldBeSavedInOneTransaction(): void
    {
        // actionUpdateAcceptedFoods (L197-235) grava FoodRequestItemAccepted e depois muda o status da solicitacao em
        // dois save() sem transacao: se o segundo falhar, o item aceito fica gravado e a resposta e de erro.
        // Esperado: as duas escritas na mesma transacao (tudo ou nada).
        $this->markTestIncomplete('Bug: actionUpdateAcceptedFoods grava o item aceito e o status da solicitacao sem transacao. Issue sugerida: "Foods: envolver o aceite do item e a mudanca de status em uma transacao".');
    }

    public function testReceivedShouldReportFailureWhenItemSaveFailsEvenIfRequestFinishes(): void
    {
        // actionUpdateReceivedFoods (L237-281) ignora o resultado de saveItemReceived quando checkItemsReceived fecha a
        // conta: responde sucesso de status mesmo que o item atual nao tenha sido gravado. Alem disso, anula
        // `loginInfos` da sessao (L260) num endpoint sem usuario. Esperado: falha no save do item aborta a finalizacao.
        $this->markTestIncomplete('Bug: actionUpdateReceivedFoods ignora a falha de saveItemReceived ao finalizar a solicitacao. Issue sugerida: "Foods: nao finalizar a solicitacao quando o registro do item recebido falha".');
    }
}
