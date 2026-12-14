<?php

// Só da configuração do legado (phpstan.legacy.neon). INSTANCE nasce em instance.php (a raiz do site, que o PHPStan não
// varre) e o legado a usa em vários arquivos (TagUtils, SiteController, SchoolreportModule, tools). Sem esta linha, o
// "Constant INSTANCE not found" aparece ou some conforme o que o PHPStan descobre primeiro: o R0-INFRA-05 trocou código
// no CensoController (nenhuma relação com a constante) e a análise passou de zero para 6 erros. O PHPStan do código novo
// (phpstan.src.neon) não usa este arquivo: lá a checagem defined('INSTANCE') de WebUser precisa continuar valendo.
defined('INSTANCE') or define('INSTANCE', 'PHPSTAN');

// Mesma razão: SESSION_MAX_LIFETIME nasce em config.php (que o PHPStan não varre) e o legado a usa em Controller, SchoolreportModule
// e nos controllers do enrollmentonline; a descoberta dela oscilava conforme os arquivos da análise (R4-CLASSROOM-16).
defined('SESSION_MAX_LIFETIME') or define('SESSION_MAX_LIFETIME', 3600);
