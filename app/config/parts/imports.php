<?php

/**
 * Lista única de imports do Yii (aliases de autoload), compartilhada por main.php e console.php.
 *
 * A ORDEM importa: há nomes de classe repetidos entre app/models e os models dos módulos
 * (por exemplo FoodMenu), e o primeiro import que resolve a classe vence. Não reordene.
 */
return [
    'application.models.*',
    'application.controllers.*',
    'application.components.*',
    'application.components.widgets.*',
    'application.modules.wizard.models.*',
    'application.modules.tag.models.*',
    'application.modules.tag.components.interfaces.*',
    'application.modules.tag.components.adapter.*',
    'application.modules.calendar.models.*',
    'application.modules.curricularmatrix.models.*',
    'application.modules.quiz.models.*',
    'application.modules.sedsp.datasources.sed.*',
    'application.modules.sagres.soap.src.sagresEdu.*',
    'application.components.utils.TagUtils',
    'application.components.utils.TMenu',
    'application.components.utils.TUrlBridge',
    'application.components.utils.TFrontend',
    'application.components.utils.AppRoutes',
    'application.components.auth.TFeature',
    'application.components.auth.TTask',
    'application.components.auth.TRole',
    'application.components.utils.TLog',
    'application.components.auth.TNotificationEvent',
    'ext.bncc-import.BNCCImport',
    'ext.imc.IMC',
];
