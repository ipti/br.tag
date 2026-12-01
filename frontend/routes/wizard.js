/*
 * ARQUIVO GERADO AUTOMATICAMENTE
 * ================================
 * Gerado por: scripts/generate-routes.php
 * Comando:    composer run routes:generate
 *
 * NÃO EDITE ESTE ARQUIVO MANUALMENTE.
 * Qualquer alteração será sobrescrita na próxima geração.
 *
 * Para adicionar ou renomear rotas, altere os controllers correspondentes
 * e re-execute: composer run routes:generate -- wizard
 */

import { url as buildUrl } from '../core/url.js';

// ConfigurationController
export const CONFIGURATION_CLASSROOM = 'wizard/configuration/classroom';
export const CONFIGURATION_GETSTUDENTS = 'wizard/configuration/getStudents';
export const CONFIGURATION_INDEX = 'wizard/configuration/index';
export const CONFIGURATION_SCHOOL = 'wizard/configuration/school';
export const CONFIGURATION_STUDENT = 'wizard/configuration/student';

// DefaultController
export const DEFAULT_INDEX = 'wizard/default/index';

export const url = buildUrl;
