<?php
    /* @var $this SiteController */
    /* @var $error array */

    $this->pageTitle = Yii::app()->name . ' - Error';

    if (Yii::app()->user->isGuest) {
        // O layout "login" (usado para visitante) não carrega CSS: quem carrega é a view, como em site/login.
        $guestTheme = Yii::app()->theme->baseUrl;
        $guestCs = Yii::app()->getClientScript();
        $guestCs->registerCssFile($guestTheme . '/css/bootstrap.min.css');
        $guestCs->registerCssFile($guestTheme . '/css/responsive.min.css');
        $guestCs->registerCssFile($guestTheme . '/css/template.css?v=1.0');
        $guestCs->registerCssFile($guestTheme . '/css/template2.css');
        // A página de erro não pode depender do build do front: sem o manifest do Vite, a ViteManifestException
        // sairia daqui e esconderia o erro real. Segue sem o CSS do design system e deixa um aviso no log.
        try {
            TFrontend::registerStyle('styles/main.scss');
        } catch (Tag\Shared\Frontend\ViteManifestException $manifestError) {
            Yii::log($manifestError->getMessage(), CLogger::LEVEL_WARNING, 'application.frontend');
        }
    }
    ?>



<?php
        /* @var $this ReportsController */
        /* @var $report mixed */
        $baseUrl = Yii::app()->baseUrl;
    $themeUrl = Yii::app()->theme->baseUrl;
    $cs = Yii::app()->getClientScript();
    $cs->registerScriptFile($baseUrl . '/js/reports/BFReport/_initialization.js?v=' . TAG_VERSION, CClientScript::POS_END);

    ?>

<div class="row-fluid hidden-print">
	<div class="span12">
		<h3 class="heading-mosaic">Oops - Algo Inesperado aconteceu</h3>

		<div class="buttons">
			<a id="print" rel="noopener" class='tag-button-light medium-button print hidden-print'>
				<img src="<?php echo Yii::app()->theme->baseUrl; ?>/img/impressora.png" />
				<?php echo Yii::t('default', 'Print') ?>
				</a>
		</div>
	</div>
</div>
<div class="innerLR">
	<div>
		<div class="alert alert-primary">
			<?php
                    $error = Yii::app()->errorHandler->getError();
    $safe = SiteController::safeErrorView($error);
    ?>
			<button type="button" class="close" data-dismiss="alert">×</button>
			<strong>Atenção!</strong> <?php echo CHtml::encode($safe['title']) ?><br>
			<?php if ($safe['detail'] !== '') { ?>
				<small><?php echo CHtml::encode($safe['detail']) ?></small><br>
			<?php } ?>
			Acesse o link para entrar em contato com nosso suporte:
			<a style="text-decoration: underline;" target="_blank" rel="noopener"
				href="https://tagbr.atlassian.net/servicedesk/customer/portal/3">
				Central de Atendimento TAG
			</a>
			 e informe o código de erro:
			<strong><?php echo (int) $safe['code'] ?></strong>
			<br/>

			<?php if ($safe['technical'] !== null) { ?>
				Informações Técnicas (somente em desenvolvimento):</br>
				<pre><?php foreach ($safe['technical'] as $key => $err) {
				    echo CHtml::encode($key) . ': ';
				    echo CHtml::encode(is_array($err) ? json_encode($err) : (string) $err);
				    echo '<br>';
				} ?></pre>
			<?php } ?>
		</div>
	</div>
</div>



