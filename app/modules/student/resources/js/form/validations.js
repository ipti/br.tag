function checkCivilRegisterEnrollmentNumberValidity(element) {
    $(element).val($(element).val().toUpperCase());
    let id = "#" + $(element).attr("id");
    let id_caixa = $("#registerMessage");
    let id_icon = $("#registerIcon");
    let value = $(element).val().replace(/\D/g, '');
    let valid = true;
    if (value !== "") {
        if (value.length < 32) {
            let msg = "O campo, quando preenchido, deve ter 32 caracteres.";
            addError(id);
            $(id_icon).css("display", "inline-block");
            $(id_caixa).attr("data-original-title", msg);
            valid = false;
        }
        if (valid) {
            let year = value.substring(10, 14);
            if (year > new Date().getFullYear()) {
                let msg =
                    "O ano de registro da certidão nova (dígitos de 11 a 14) não pode ser posterior ao ano corrente.";
                addError(id);
                $(id_icon).css("display", "inline-block");
                $(id_caixa).attr("data-original-title", msg);
                valid = false;
            }
        }
        if (valid) {
            let year = value.substring(10, 14);
            let selectedDate = $("#initial_date_picker").val();
            let birthday = selectedDate.replace(/\//g, '');
            if (birthday !== "" && birthday.length === 8) {
                let birthdayYear = birthday.substring(4, 8);
                if (year < birthdayYear) {
                    let msg =
                        "O ano de registro da certidão nova (dígitos de 11 a 14) não pode ser anterior ao ano de nascimento.";
                    addError(id);
                    $(id_icon).css("display", "inline-block");
                    $(id_caixa).attr("data-original-title", msg);
                    valid = false;
                }
            }
        }
    }
    if (valid) {
        removeError(id);
        $(id_icon).css("display", "none");
        $(id_caixa).attr("data-original-title", "");
    }
    return valid;
}

$(".save-student").click(function () {
    let error = false;
    let message = "";

    if (
        $("#StudentIdentification_bf_participator").is(":checked") &&
        $("#StudentDocumentsAndAddress_nis").val() == ""
    ) {
        error = true;
        message +=
            "O campo <b>NIS</b> é obrigatório para alunos participantes do Bolsa Família.<br>";
    }
    if (
        $("#StudentEnrollment_classroom_fk").find(":selected").data("ismulti") == 1 &&
        $("#StudentEnrollment_edcenso_stage_vs_modality_fk").val() == ""
    ) {
        error = true;
        message +=
            "Quando a turma é multiseriada o campo <b>Etapa de Ensino</b> é obrigatório.<br>";
    }

    if (typeof isIntegratedCourseHoursRequired === "function" && isIntegratedCourseHoursRequired()) {
        const integratedCourseHours = Number($("#StudentEnrollment_integrated_course_hours").val());
        if (!Number.isInteger(integratedCourseHours) || integratedCourseHours < 1 || integratedCourseHours > 9999) {
            error = true;
            message +=
                "Campo <b>Carga horária integralizada pelo aluno</b> é obrigatório, com limite de 4 dígitos.<br>";
        }
    }

    if ($("#errorNameIcon").css("display") == "inline-block") {
        error = true;
        message += "Corrija o campo <b>Nome</b>.<br>";
    }

    if ($("#StudentIdentification_responsable_cpf_error").length) {
        error = true;
        message += "Corrija o campo <b>CPF do Responsável</b>.<br>";
    }

    if ($("#errorCPFIcon").css("display") == "inline-block") {
        error = true;
        message += "Corrija o campo <b>Nº do CPF</b>.<br>";
    }

    if ($("#errorTermIcon").css("display") == "inline-block") {
        error = true;
        message += "Corrija o campo <b>Nº do Termo</b>.<br>";
    }

    if ($("#registerIcon").css("display") == "inline-block") {
        error = true;
        message +=
            "Corrija o campo <b>Nº da matrícula (Registro Civil - Certidão Nova)</b>.<br>";
    }

    /**
     * DADOS DO ALUNO
     **/
    if ($("#StudentIdentification_name").val() === "") {
        error = true;
        message += "Campo <b>Nome</b> é obrigatório.<br>";
    }
    if ($("#StudentIdentification_birthday").val() === "") {
        error = true;
        message += "Campo <b>Data de Nascimento</b> é obrigatório.<br>";
    }
    if ($("#StudentIdentification_sex").val() === "") {
        error = true;
        message += "Campo <b>Sexo</b> é obrigatório.<br>";
    }
    if ($("#StudentIdentification_color_race").val() === "") {
        error = true;
        message += "Campo <b>Cor / Raça</b> é obrigatório.<br>";
    }
    if ($("#StudentIdentification_filiation").val() === "") {
        error = true;
        message += "Campo <b>Filiação</b> é obrigatório.<br>";
    }
    if ($("#StudentIdentification_nationality").val() === "") {
        error = true;
        message += "Campo <b>Nacionalidade</b> é obrigatório.<br>";
    }
    if ($("#StudentIdentification_edcenso_nation_fk").val() === "") {
        error = true;
        message += "Campo <b>País de origem</b> é obrigatório.<br>";
    }

    /**
     * ENDEREÇO
     **/
    if (
        $("#StudentIdentification_nationality").val() === "1" &&
        $("#StudentIdentification_edcenso_uf_fk").val() === ""
    ) {
        error = true;
        message += "Campo <b>Estado</b> é obrigatório.<br>";
    }
    if (
        $("#StudentIdentification_nationality").val() === "1" &&
        $("#StudentIdentification_edcenso_city_fk").val() === ""
    ) {
        error = true;
        message += "Campo <b>Cidade</b> é obrigatório.<br>";
    }
    if ($("#StudentDocumentsAndAddress_residence_zone").val() === "") {
        error = true;
        message +=
            "Campo <b>Localização / Zona de residência</b> é obrigatório.<br>";
    }

    /**
     * SAÚDE
     **/
    if (
        $("#StudentIdentification_deficiency").is(":checked") &&
        !$(".deficiencies-container input[type=checkbox]:checked").length
    ) {
        error = true;
        message +=
            "Como o campo <b>Deficiência</b> foi preenchido, deve-se preencher pelo menos um <b>Tipo de deficiência</b>.<br>";
    }
    if (
        $(".deficiencies-container input[type=checkbox]")
            .not("#StudentIdentification_deficiency_type_gifted")
            .is(":checked") &&
        !$(".resources-container input[type=checkbox]:checked").length
    ) {
        error = true;
        message +=
            "Quando o campo <b>Tipos de Deficiência</b> (exceto Altas Habilidades / Super Dotação) for preenchido, o campo <b>Recursos requeridos em avaliações do INEP (Prova Brasil, SAEB, outros)</b> se torna obrigatório. Selecione ao menos uma opção.<br>";
    }
    if (
        $("#StudentDocumentsAndAddress_residence_zone").val() === "1" &&
        $("#StudentDocumentsAndAddress_diff_location").val() === "1"
    ) {
        error = true;
        message +=
            "Quando o campo <b>Localização / Zona de residência</b> é selecionado 'Urbano', o campo <b>Localização Diferenciada</b> não pode ser uma área de assentamento.<br>";
    }
    if (
        $("#StudentIdentification_filiation").val() === "1" &&
        $("#StudentIdentification_filiation_1").val() === "" &&
        $("#StudentIdentification_filiation_2").val() === ""
    ) {
        error = true;
        message +=
            "Quando o campo <b>Filiação</b> é selecionado como 'Pai e/ou Mãe', pelo menos um dos campos <b>Nome Completo da Filiação</b> ou <b>Nome Completo do Pai</b> devem ser preenchidos.<br>";
    }
    if (
        $("#StudentEnrollment_public_transport").is(":checked") &&
        $("#StudentEnrollment_transport_responsable_government").val() === ""
    ) {
        error = true;
        message +=
            "Quando o campo <b>Transporte escolar público</b> é marcado, o campo <b>Poder público responsável pelo transporte escolar</b> é obrigatório.<br>";
    }
    if (
        $("#StudentEnrollment_public_transport").is(":checked") &&
        !$("#transport_type input[type=checkbox]:checked").length
    ) {
        error = true;
        message +=
            "Quando o campo <b>Transporte escolar público</b> é marcado, o campo <b>Tipo de Transporte</b> é obrigatório. Selecione ao menos uma opção<br>";
    }
    if (
        $("#StudentEnrollment_public_transport").is(":checked") &&
        $("#StudentEnrollment_vehicle_type_van").is(":checked") &&
        $("#StudentEnrollment_vehicle_type_microbus").is(":checked") &&
        $("#StudentEnrollment_vehicle_type_bus").is(":checked") &&
        $("#StudentEnrollment_vehicle_type_bike").is(":checked") &&
        $("#StudentEnrollment_vehicle_type_animal_vehicle").is(":checked") &&
        $("#StudentEnrollment_vehicle_type_other_vehicle").is(":checked")
    ) {
        error = true;
        message +=
            "Não pode marcar todos os seguintes campos: <b>Van / Kombis</b>, <b>Microônibus</b>, <b>Ônibus</b>, <b>Bicicleta</b>, <b>Tração animal</b> e <b>Rodoviário - Outro</b>. Desmarque algumas dessas opções.<br>";
    }
    if (
        $("#StudentEnrollment_public_transport").is(":checked") &&
        $("#StudentEnrollment_vehicle_type_waterway_boat_5").is(":checked") &&
        $("#StudentEnrollment_vehicle_type_waterway_boat_5_15").is(
            ":checked"
        ) &&
        $("#StudentEnrollment_vehicle_type_waterway_boat_15_35").is(
            ":checked"
        ) &&
        $("#StudentEnrollment_vehicle_type_waterway_boat_35").is(":checked")
    ) {
        error = true;
        message +=
            "Não pode marcar todos os seguintes campos: <b>Embarcação - Capacidade de até 5 alunos</b>, <b>Embarcação - Entre 5 a 15 alunos</b>, <b>Embarcação - Entre 15 a 35 alunos</b> e <b>Embarcação - Acima de 35 alunos</b>. Desmarque algumas dessas opções.<br>";
    }
    if (
        !checkCivilRegisterEnrollmentNumberValidity(
            $(formDocumentsAndAddress + "civil_register_enrollment_number")
        )
    ) {
        error = true;
        message +=
            "Informe um <b>Nº de matrícula (Registro Civil - Certidão nova)</b> válido.";
    }
    if (error) {
        $("html, body").animate({ scrollTop: 0 }, "fast");
        $(this)
            .closest("form")
            .find(".student-alert")
            .addClass("alert-error")
            .removeClass("alert-warning")
            .removeClass("alert-success")
            .html(message)
            .show();
    } else {
        $(this).closest("form").find(".student-alert").hide();
        $(formIdentification + "responsable_telephone").unmask();
        $(formIdentification + "responsable_cpf").unmask();
        $(formIdentification + "filiation_1_cpf").unmask();
        $(formIdentification + "filiation_2_cpf").unmask();
        $(
            formDocumentsAndAddress + "civil_register_enrollment_number"
        ).unmask();
        $(formDocumentsAndAddress + "cpf").unmask();
        $(formDocumentsAndAddress + "cep").unmask();
        $("#student input").removeAttr("disabled");
        $("#student select").removeAttr("disabled").trigger("change.select2");
        $(this).closest("form").submit();
    }
});
