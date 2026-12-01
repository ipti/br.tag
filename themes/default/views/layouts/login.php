<!DOCTYPE html>
<!--[if lt IE 7]> <html class="ie lt-ie9 lt-ie8 lt-ie7"> <![endif]-->
<!--[if IE 7]>    <html class="ie lt-ie9 lt-ie8"> <![endif]-->
<!--[if IE 8]>    <html class="ie lt-ie9"> <![endif]-->
<!--[if gt IE 8]> <html class="ie gt-ie8"> <![endif]-->
<!--[if !IE]><!--><html  lang="pt" xml:lang="pt"><!-- <![endif]-->
    <head>
        <title><?php echo CHtml::encode($this->pageTitle); ?></title>

        <meta charset="UTF-8" />
        <meta name="csrf-token" content="<?= CHtml::encode(Yii::app()->request->csrfToken) ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0, minimum-scale=1.0, maximum-scale=1.0">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black">
        <meta http-equiv="X-UA-Compatible" content="IE=9; IE=8; IE=7; IE=EDGE" />

        <!-- Google tag (gtag.js) -->
        <script async src="https://www.googletagmanager.com/gtag/js?id=G-K8P42N6XZ5"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());

            gtag('config', 'G-K8P42N6XZ5');
        </script>

        <!-- Hotjar Tracking Code for https://demo.tag.ong.br -->
        <script>
            (function(h,o,t,j,a,r){
                h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};
                h._hjSettings={hjid:3615212,hjsv:6};
                a=o.getElementsByTagName('head')[0];
                r=o.createElement('script');r.async=1;
                r.src=t+h._hjSettings.hjid+j+h._hjSettings.hjsv;
                a.appendChild(r);
            })(window,document,'https://static.hotjar.com/c/hotjar-','.js?sv=');
        </script>
    </head>
    <?php // As views site/login e site/_maintenance_mode trazem outro <body class="login">, que o navegador mescla neste: se o
          // <body> do layout já tem class, a do view é ignorada e o body.login do template.css (estilo da tela) deixa de valer.
          // Por isso a classe "login" mora aqui, antes das classes de módulo e página (R3-CSS-01). ?>
    <body class="login <?= CHtml::encode(\Tag\Shared\Frontend\BodyClass::forRoute(Yii::app()->controller?->module?->id, (string) Yii::app()->controller?->id, Yii::app()->controller?->action?->id)) ?>">
        <?php echo $content; ?>

    </body>
</html>
