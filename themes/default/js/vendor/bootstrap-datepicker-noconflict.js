// R2-FRONT-05: devolve o $.fn.datepicker do jQuery UI (que o bootstrap-datepicker sobrescreveu ao carregar) e entrega o
// bootstrap-datepicker como $.fn.bsDatepicker. Carregue logo depois de bootstrap-datepicker.min.js e do pt-BR, com o
// jQuery UI já carregado antes deles. Fica num arquivo (e não inline no layout) para não aumentar a contagem de
// inline_script do frontend-metrics.
$.fn.bsDatepicker = $.fn.datepicker.noConflict();
