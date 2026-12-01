<?php

use SagresEdu\SagresConsultModel;

class DefaultController extends Controller
{
    public function actionIndex()
    {
        $sagresConsultModel = new SagresConsultModel();

        $numInconsistencys = $sagresConsultModel->getInconsistenciesCount();
        $this->render('index', ['numInconsistencys' => $numInconsistencys]);
    }

    public function actionCreateOrUpdate()
    {
        $sagresConsultModel = new SagresConsultModel();
        $managementUnitCode = $sagresConsultModel->getManagementId();

        if (isset($managementUnitCode)) {
            $model = ProvisionAccounts::model()->findByPk($managementUnitCode);
            if (!$model) {
                Yii::app()->user->setFlash('error', Yii::t('default', 'Unidade gestora solicitada não existe!'));
                $this->redirect(['index', 'cod_unidade_gestora' => $model->cod_unidade_gestora]);
            }
        } else {
            $model = new ProvisionAccounts();
        }

        if (isset($_POST['ProvisionAccounts'])) {
            $model->attributes = $_POST['ProvisionAccounts'];

            $model->cpf_responsavel = str_replace(['.', '-'], '', $model->cpf_responsavel);
            $model->cpf_gestor = str_replace(['.', '-'], '', $model->cpf_gestor);

            if ($model->validate() && $model->save()) {
                $msg = $managementUnitCode ? 'atualizada' : 'criada';
                Yii::app()->user->setFlash('success', Yii::t('default', 'Unidade ' . $msg . ' com sucesso!'));
                $this->redirect(['index', 'cod_unidade_gestora' => $model->cod_unidade_gestora]);
            }
        }

        $this->render(
            'update',
            [
                'model' => $model,
            ]
        );
    }

    public function actionInconsistencySagres()
    {
        $this->render('inconsistencys');
    }

    /**
     * Gera o ZIP e o envia na própria resposta (R0-INFRA-05): o arquivo temporário só existe durante esta requisição e
     * é apagado no fim, sem esperar um segundo passo de download. A tela (views/default/index.php) lê a resposta e
     * oferece o arquivo; em erro, responde 500 com a mensagem.
     */
    public function actionExport($month, $finalClass, $noMovement, $withoutCpf)
    {
        $zipPath = null;
        try {
            $year = Yii::app()->user->year;
            // A geração é demorada. O PHP segura o arquivo da sessão até o fim da requisição e, por isso, o mesmo usuário
            // não navegaria em outra aba enquanto o Sagres exporta. Aqui a sessão só é lida (ano e escola), então a
            // liberamos antes do trabalho pesado.
            Yii::app()->session->close();
            $memoryLimit = ini_get('memory_limit');
            set_time_limit(0);

            ini_set('memory_limit', '2048M');

            $noMovement = ($noMovement === 'true') ? true : false;
            $withoutCpf = ($withoutCpf === 'true') ? true : false;

            $sagres = new SagresConsultModel();
            $sagres->cleanInconsistences();
            $sagresEduData = $sagres->getSagresEdu($year, $month, $finalClass, $noMovement, $withoutCpf);
            $sagresEduXML = $sagres->generatesSagresEduXML($sagresEduData);
            $zipPath = $sagres->actionExportSagresXML($sagresEduXML);

            // Limpa todos os buffers de saída para evitar corrupção do arquivo
            while (ob_get_level()) {
                ob_end_clean();
            }

            header('Content-Description: File Transfer');
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="Educacao.zip"');
            header('Expires: 0');
            header('Cache-Control: must-revalidate');
            header('Pragma: public');
            header('Content-Length: ' . filesize($zipPath));

            readfile($zipPath);
        } catch (Throwable $e) {
            Yii::log('Falha na exportação do Sagres: ' . $e->getMessage(), CLogger::LEVEL_ERROR, 'application.sagres');
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo $e instanceof Exception ? $e->getMessage() : 'Erro ao gerar o arquivo de exportação.';
        } finally {
            if ($zipPath !== null && is_file($zipPath)) {
                unlink($zipPath);
            }
            ini_set('memory_limit', $memoryLimit);
            Yii::app()->end();
        }
    }

    /**
     * O ZIP não fica mais guardado no servidor (R0-INFRA-05): actionExport já o envia na resposta. A action continua
     * existindo só para não mudar a lista de rotas (baseline de acesso) e responde 410.
     */
    public function actionDownload()
    {
        throw new CHttpException(410, 'O arquivo de exportação agora é baixado direto ao exportar. Exporte novamente.');
    }
}
