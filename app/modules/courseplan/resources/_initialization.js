var table;
let selectAbilities;
var lessonDetailCache = {};

$(document).ready(function () {
    initTable();
    if ($(".js-course-plan-id").val() !== "") {
        $("#CoursePlan_modality_fk, #CoursePlan_discipline_fk").attr("disabled", "disabled");
    }
});


function getLessonDetailCacheKey(rowData) {
    if (!rowData) {
        return "";
    }
    return rowData.courseClassId ? rowData.courseClassId : "new-" + rowData.class;
}

function extractCurrentDetailFromChild(childRow, classIndex) {
    var data = {};
    data.classIndex = classIndex;
    data.content = childRow.find('textarea[name="course-class[' + classIndex + '][content]"]').val() || "";
    data.methodology = childRow.find('textarea[name="course-class[' + classIndex + '][methodology]"]').val() || "";

    data.abilities = [];
    childRow.find("input.ability-panel-option-id").each(function () {
        var option = $(this).closest(".ability-panel-option");
        var id = $(this).val();
        var code = option.find("b").first().text().replace(/[()]/g, "").trim();
        var description = option.find(".ability-description").text().trim();
        var discipline = option.prevAll("label").first().text().trim();

        if (!description) {
            var descriptionContainer = option.find("span").last().clone();
            descriptionContainer.find("b").remove();
            description = descriptionContainer.text().replace("()", "").trim();
        }

        if (id) {
            data.abilities.push({
                id: id,
                code: code,
                description: description,
                discipline: discipline,
            });
        }
    });

    data.resources = [];
    childRow.find(".course-class-resource").each(function () {
        var resourceId = $(this).find(".resource-id").val();
        var resourceValue = $(this).find(".resource-value").val();
        var resourceAmount = $(this).find(".resource-amount").val();
        var resourceDescription = $(this)
            .find(".resource-amount-text")
            .parent()
            .text()
            .replace(resourceAmount + "x - ", "")
            .trim();

        if (resourceValue) {
            data.resources.push({
                id: resourceId || "",
                value: resourceValue,
                amount: resourceAmount,
                description: resourceDescription,
            });
        }
    });

    return data;
}

function initSelect2InChild(childRow) {
    childRow.find('select.type-select, select.resource-select').select2();
    childRow.find('input.ability-search-select').select2({
        placeholder: "Informe o código da habilidade",
        minimumInputLength: 4,
        ajax: {
            url: "?r=courseplan/courseplan/getAbilities",
            dataType: "json",
            quietMillis: 300,
            timeout: 7000,
            cache: true,
            data: function (term, page) {
                return {
                    q: term,
                };
            },
            results: function (data, page) {
                if (!Array.isArray(data)) {
                    return { results: [] };
                }
                return { results: data, text: "description" };
            },
            error: function (xhr, status, errorThrown) {
                console.error("Erro ao buscar habilidades:", status, errorThrown);
            }
        },
        formatSelection: function (state) {
            return "(" + state.code + ") " + state.description;
        },
        formatResult: function (data) {
            return "(" + data.code + ") " + data.description;
        },
        escapeMarkup: function (m) {
            return m;
        },
    });
    childRow.find('select.ability-select').select2({
        formatSelection: function (state) {
            return state.text.split("|")[0];
        },
        formatResult: function (data) {
            var parts = data.text.split("|");
            if (parts.length === 1) {
                return "<div class='ability-optgroup'><b>" + parts[0] + "</b></div>";
            }
            return "<div><b class='ability-code'>(" + parts[0] + ")</b> <span class='ability-description'>" + parts[1] + "</span></div>";
        },
        escapeMarkup: function (m) {
            return m;
        },
    });
}

function appendCachedInput(form, name, value) {
    form.append(
        $("<input>", {
            type: "hidden",
            class: "js-course-class-cache-input",
            name: name,
            value: value || "",
        })
    );
}

function appendCachedDetailsToForm() {
    var form = $("#course-plan-form");
    form.find(".js-course-class-cache-input").remove();

    Object.keys(lessonDetailCache).forEach(function (cacheKey) {
        var detail = lessonDetailCache[cacheKey];
        var classIndex = detail.classIndex;
        var rowExists = false;

        table.rows().every(function () {
            if (String(this.data().class) === String(classIndex)) {
                rowExists = true;
            }
        });

        if (!rowExists || form.find(".course-class-" + classIndex).length) {
            return;
        }

        appendCachedInput(form, "course-class[" + classIndex + "][id]", detail.courseClassId);
        appendCachedInput(form, "course-class[" + classIndex + "][content]", detail.content);
        appendCachedInput(form, "course-class[" + classIndex + "][methodology]", detail.methodology);

        $.each(detail.abilities || [], function (index, ability) {
            appendCachedInput(form, "course-class[" + classIndex + "][ability][" + index + "]", ability.id);
        });

        $.each(detail.resources || [], function (index, resource) {
            appendCachedInput(form, "course-class[" + classIndex + "][resource][" + index + "][id]", resource.id);
            appendCachedInput(form, "course-class[" + classIndex + "][resource][" + index + "][value]", resource.value);
            appendCachedInput(form, "course-class[" + classIndex + "][resource][" + index + "][amount]", resource.amount);
        });
    });
}

// Add event listener for opening and closing details
$('#course-classes tbody').on('click', 'td.details-control', function () {

    var tr = $(this).closest('tr');
    var icon = $(this).children('img').first();
    var row = table.row(tr);
    var rowData = row.data();
    var courseClassId = rowData.courseClassId;
    var cacheKey = getLessonDetailCacheKey(rowData);

    var formatFn = function (d) {
        return $('#validate-index').length > 0 ? format_validate(d) : format(d);
    };

    var childRow = row.child();
    if (childRow && childRow.length && childRow.is(":visible")) {
        if (!childRow.find(".courseplan-loading, .courseplan-detail-error").length) {
            var captured = extractCurrentDetailFromChild(childRow, rowData.class);
            captured.courseClassId = courseClassId || "";
            lessonDetailCache[cacheKey] = captured;
            rowData.content = captured.content;
            row.data(rowData);
        }

        row.child.remove();
        icon.removeClass('closed');
        return;
    }

    if (!courseClassId && !lessonDetailCache[cacheKey]) {
        rowData.methodology = "";
        rowData.abilities = null;
        rowData.resources = null;
        row.child(formatFn(rowData)).show();
        var newChild = row.child();
        newChild.addClass("detailed-row");
        initSelect2InChild(newChild);
        icon.addClass('closed');
        return;
    }

    if (lessonDetailCache[cacheKey]) {
        var cached = lessonDetailCache[cacheKey];
        rowData.content = cached.content || rowData.content;
        rowData.methodology = cached.methodology;
        rowData.abilities = cached.abilities;
        rowData.resources = cached.resources;
        row.child(formatFn(rowData)).show();
        var cachedChild = row.child();
        cachedChild.addClass("detailed-row");
        initSelect2InChild(cachedChild);
        icon.addClass('closed');
        return;
    }

    row.child('<div class="courseplan-loading" style="padding:12px;">Carregando...</div>').show();
    icon.addClass('closed');

    $.ajax({
        type: "POST",
        url: "?r=courseplan/courseplan/getCourseClassDetail",
        data: { courseClassId: courseClassId },
        dataType: "json",
        success: function (detail) {
            lessonDetailCache[cacheKey] = {
                classIndex: rowData.class,
                courseClassId: courseClassId,
                content: rowData.content || "",
                methodology: detail.methodology,
                abilities: detail.abilities,
                resources: detail.resources,
            };

            var activeChild = row.child();
            if (!activeChild || !activeChild.length || !activeChild.find(".courseplan-loading").length) {
                return;
            }

            rowData.methodology = detail.methodology;
            rowData.abilities = detail.abilities;
            rowData.resources = detail.resources;
            row.child(formatFn(rowData)).show();
            var detailChild = row.child();
            detailChild.addClass("detailed-row");
            initSelect2InChild(detailChild);
        },
        error: function () {
            row.child('<div class="courseplan-detail-error" style="padding:12px;color:red">Erro ao carregar detalhe da aula. Tente novamente.</div>').show();
            icon.removeClass('closed');
        }
    });
});

$(document).on("click", "#new-course-class", function () {
    addCoursePlanRow();
});

$(document).on("click", ".js-remove-course-class", function () {
    if (!$(this).hasClass("js-unavailable")) {
        let tr = $(this).closest("tr").prev();
        let rowData = table.row(tr).data();
        delete lessonDetailCache[getLessonDetailCacheKey(rowData)];
        removeCoursePlanRow(this);
    }
});

$(document).on("keyup", ".course-class-content", function () {
    let content = $(this).val();
    $(this).parents("tr").prev().children(".dt-justify").html(content);
});

$(document).on("change", "#CoursePlan_modality_fk", function (evt, loadingData) {
    $("#CoursePlan_discipline_fk").val("").trigger("change.select2");
    if ($(this).val() !== "") {
        $.ajax({
            type: "POST",
            url: "?r=courseplan/courseplan/getDisciplines",
            cache: false,
            data: {
                stage: $("#CoursePlan_modality_fk").val(),
            },
            beforeSend: function () {
                $(".js-course-plan-loading-disciplines").css("display", "inline-block");
                $("#CoursePlan_discipline_fk").attr("disabled", "disabled");
            },
            success: function (data) {
                data = JSON.parse(data);
                let option = "<option value=''>Selecione o componente curricular/eixo...</option>";
                let isMinorEducation = data[0].isMinorEducation;
                if (isMinorEducation == true) {
                    $.each(data, function () {
                        let minorSelectedValue = loadingData !== undefined && $("#minorEducationDisciplines").attr("initval") !== "" && $("#minorEducationDisciplines").attr("initval") == this.id ? "selected" : "";
                        option += "<option value='" + this.id + "' " + minorSelectedValue + ">" + this.name + "</option>";
                    });
                    $("#minorEducationDisciplines").html(option).trigger("change").show();
                    $("#minorEducationContainer").removeClass("hide");
                    $("#disciplinesContainer").addClass("hide");
                } else {
                    $.each(data, function () {
                        let selectedValue = loadingData !== undefined && $("#CoursePlan_discipline_fk").attr("initval") !== "" && $("#CoursePlan_discipline_fk").attr("initval") == this.id ? "selected" : "";
                        option += "<option value='" + this.id + "' " + selectedValue + ">" + this.name + "</option>";
                    });
                    $("#CoursePlan_discipline_fk").html(option).trigger("change").show();
                    $("#disciplinesContainer").removeClass("hide");
                    $("#minorEducationContainer").addClass("hide");
                }
                $(".js-course-plan-loading-disciplines").hide();
                if ($(".js-course-plan-id").val() === "") {
                    $("#CoursePlan_discipline_fk").removeAttr("disabled");
                }
            },
        });
    } else {
        $("#CoursePlan_discipline_fk").html("<option value=''>Selecione o componente curricular/eixo...</option>").trigger("change").show();
    }
});
$("#CoursePlan_modality_fk").trigger("change", [true]);

$(document).on("change", "#CoursePlan_discipline_fk, #minorEducationDisciplines", function () {
    $(".js-abilities-parents, .js-abilities-panel").html("");
    if ($(this).val() !== "") {
        $.ajax({
            type: "POST",
            url: "?r=courseplan/courseplan/getAbilitiesInitialStructure",
            cache: false,
            data: {
                discipline: $(this).val()
            },
            beforeSend: function () {
                $(".js-course-plan-loading-abilities").css("display", "inline-block");
            },
            success: function (data) {
                data = JSON.parse(data);
                if (Object.keys(data.options).length) {
                    $(".js-alert-ability-structure").hide();
                    if (data.options[0].code === null) {
                        $(".js-abilities-parents").html(DOMPurify.sanitize(buildAbilityStructureSelect(data)));
                        // $(".js-abilities-parents select").select2();
                    } else {
                        $(".js-abilities-panel").html(DOMPurify.sanitize(buildAbilityStructurePanel(data)));
                    }
                    $(".ability-structure-select").css('width', '100%');
                } else {
                    $(".js-alert-ability-structure").text("Não foram cadastradas habilidades para essa disciplina.").show();
                }
                $(".js-course-plan-loading-abilities").hide();
            },
        });
    } else {
        $(".js-alert-ability-structure").text("Para adicionar habilidades, é preciso primeiro escolher a etapa e a disciplina do plano.").show();
    }
});

$(document).on("change", ".ability-structure-select", function () {
    let container = $(this).closest(".ability-structure-container");
    container.nextAll().remove();
    $(".js-abilities-panel").children().remove();

    let selectedValue = $(this).val();
    if ($(this).val() !== "") {
        $.ajax({
            type: "POST",
            url: "?r=courseplan/courseplan/getAbilitiesNextStructure",
            cache: false,
            data: {
                id: selectedValue
            },
            beforeSend: function () {
                $(".loading-abilities-select").show();
            },
            success: function (data) {
                data = JSON.parse(data);

                let optionsWithCode = { "options": [], "selectTitle": 'HABILIDADES' };
                let optionsWithoutCode = { "options": [], "selectTitle": data.selectTitle };

                data.options.forEach(option => {
                    if (option.code !== null) {
                        optionsWithCode.options.push(option);
                    } else {
                        optionsWithoutCode.options.push(option);
                    }
                });
                if (optionsWithoutCode.options.length > 0) {
                    $(".js-abilities-parents").append(DOMPurify.sanitize(buildAbilityStructureSelect(optionsWithoutCode)));
                }
                if (optionsWithCode.options.length > 0) {
                    $(".js-abilities-panel").html(DOMPurify.sanitize(buildAbilityStructurePanel(optionsWithCode)));
                }

                $(".loading-abilities-select").hide();
                $(".ability-structure-select").css('width', '100%');
            },
        });
    }
});


$(document).on("click", ".add-resource", function (evt) {
    evt.preventDefault();
    if ($(this).parent().find("select.resource-select").val() !== "" && $(this).parent().find(".resource-amount").val() !== "" && $(this).parent().find(".resource-amount").val() > 0) {
        addResource(this);
    }
});

$(document).on("click", ".remove-resource", function () {
    removeResource(this);
});

$(document).on("click", ".add-abilities", function (e) {
    e.preventDefault();
    let tr = $(this).closest("tr").prev();
    let row = table.row(tr);
    $(".course-class-index").val(row.data().class);

    $(".js-abilities-selected").find(".ability-panel-option").remove();
    $(".js-abilities-panel").find(".ability-panel-option").removeClass("selected");
    let options = $(this).closest(".courseplan-ability-container").find(".courseplan-abilities-selected").find(".ability-panel-option");
    if (options.length) {
        let selected = options.clone().appendTo(".js-abilities-selected");
        selected.find("i").removeClass("fa-check-square").addClass("fa-minus-square");
        options.each(function () {
            let optionIdInPanel = $(".js-abilities-panel").find(".ability-panel-option-id[value=" + $(this).find(".ability-panel-option-id").val() + "]");
            if (optionIdInPanel.length) {
                optionIdInPanel.closest(".ability-panel-option").addClass("selected");
            }
        });
        $(".js-abilities-selected").show();
    } else {
        $(".js-abilities-selected").hide();
    }

    $("#js-selectAbilities").modal("show");
});

$(document).on("click", ".add-new-resource", function (e) {
    e.preventDefault();
    $('#js-createResource').modal("show");
})

$(document).on("click", ".remove-new-resource", function (e) {
    e.preventDefault();
    removeNewResource(this);
})

$(document).on('click', '.confirm-new-resource', function (e) {
    e.preventDefault();
    addNewResources();
})

$(document).on('click', '.save-new-resources', function (e) {
    e.preventDefault();
    saveNewResources();
})

$(document).on("click", ".ability-panel-option", function () {
    if ($(this).closest(".js-abilities-panel").length) {
        if (!$(this).hasClass("selected")) {
            let selected = $(this).clone().appendTo(".js-abilities-selected");
            selected.find("i").removeClass("fa-plus-square").addClass("fa-minus-square");
            $(this).addClass("selected");
            $(".js-abilities-selected").show();
        }
    } else if ($(this).closest(".js-abilities-selected").length) {
        let deletedOptionId = $(this).find(".ability-panel-option-id").val();
        $(this).remove();
        $(".js-abilities-panel").find(".ability-panel-option-id[value=" + deletedOptionId + "]").closest(".ability-panel-option").removeClass("selected");
        if (!$(".js-abilities-selected").find(".ability-panel-option").length) {
            $(".js-abilities-selected").hide();
        }
    }
});

$(document).on("change", "input.ability-search-select", function () {
    const selectedOptionData = $(this).select2("data");
    const value = $(this).val();
    const tr = $(this).closest("tr").prev();
    const row = table.row(tr);
    const index = row.data().class;

    if (!value || !selectedOptionData) return;

    let abilityPaneOption = $(`
        <div class='ability-panel-option'>
            <input type="hidden" class="ability-panel-option-id" value=${value} name="course-class[${index}][ability][${value}]">
            <i class="fa fa-check-square"></i>
            <span><b>(${selectedOptionData.code})</b> ${selectedOptionData.description}</span>
        </div>
    `);

    $(this).closest('.control-group').find('.courseplan-abilities-selected').append(abilityPaneOption);

    $(this).select2("val", "");
});

$(document).on("click", ".js-add-selected-abilities", function () {
    let div = $(".course-class-" + $(".course-class-index").val());
    div.find(".courseplan-abilities-selected").html($(".js-abilities-selected").find(".ability-panel-option").clone());
    div.find(".courseplan-abilities-selected").find(".ability-panel-option i").removeClass("fa-minus-square").addClass("fa-check-square");
    div.find(".ability-panel-option-id").each(function (index) {
        $(this).attr("name", "course-class[" + $(".course-class-index").val() + "][ability][" + index + "]");
    })
});

$("#print").on('click', function () {
    window.print();
});

$("#save").on('click', function () {
    $("#js-submit-div").addClass("hide");
    $("#js-loading-div").removeClass("hide");
    let submit = validateSave();
    if (submit) {
        try { appendCachedDetailsToForm(); } catch (e) { console.error(e); }
        var formEl = document.getElementById('course-plan-form');
        var xhr = new XMLHttpRequest();
        xhr.open('POST', window.location.href);
        // O prefilter do jQuery (common.js) não cobre o XMLHttpRequest: o token do <meta csrf-token> vai no header.
        var csrfMeta = document.querySelector('meta[name="csrf-token"]');
        if (csrfMeta) {
            xhr.setRequestHeader('X-CSRF-Token', csrfMeta.content);
        }
        xhr.withCredentials = true;
        xhr.onload = function () {
            window.location.replace(xhr.responseURL || window.location.href);
        };
        xhr.onerror = function () {
            $("#js-submit-div").removeClass("hide");
            $("#js-loading-div").addClass("hide");
        };
        xhr.send(new FormData(formEl));
    } else {
        $("#js-submit-div").removeClass("hide");
        $("#js-loading-div").addClass("hide");
    }
});

$(document).on('click', '#save-approval', function (e) {
    e.preventDefault();
    const courseplanId = $('#course-plan-form')[0][0].value;
    const observation = $('.validate-description').val();
    const approval = $('#approved_field')[0].checked;
    $.ajax({
        type: "POST",
        url: "?r=courseplan/courseplan/validatePlan&id=" + courseplanId,
        cache: false,
        data: {
            approval_field: approval,
            observation: observation
        },
        success: function () {
            window.location.href = "?r=courseplan/courseplan/pendingPlans";
        },
    });
})

// AJAX Request after change on stage select
$(document).on('change', '#stage', function () {
    if ($('.courseplan_table_div').length > 0) {
        updateCoursePlanTable();
    }
    if ($('.pending_courseplan_table_div').length > 0) {
        updatePendingPlanTable()
    }
    $.ajax({
        url: '?r=courseplan/courseplan/getDisciplines',
        type: "POST",
        data: {
            stage: $(this).val()
        }
    }).success(function (data) {
        data = JSON.parse(data);
        $('.discipline-container').removeClass('hide');
        const disciplineContainer = $('#discipline');
        const htmlElement = data.reduce(
            (acc, discipline) =>
                concatenateHtmlOptions(acc, discipline),
            '<option val="default">Selecione a disciplina</option>');
        disciplineContainer.html(htmlElement);
        disciplineContainer.select2("val", "");
    })
})

// AJAX Request after change on instructor select
$(document).on('change', '#instructor', function () {
    updatePendingPlanTable();
})

$('#discipline').on('change', function () {

    if ($('#discipline option:selected').index() != 0) {
        // Courseplan table
        if ($('.courseplan_table_div').length > 0)
            updateCoursePlanTable();

        // Pending Courseplan table
        if ($('.pending_courseplan_table_div').length > 0)
            updatePendingPlanTable();
    }
})

function concatenateHtmlOptions(htmlElement, discipline) {
    const optionElement = `<option value="${discipline['id']}">${discipline['name']}</option>`;
    htmlElement += optionElement;
    return htmlElement;
}

function updatePendingPlanTable() {
    const disciplineValidade = $('#discipline option:selected').index() == 0 || $('#discipline').hasClass('hide');
    $.ajax({
        url: '?r=courseplan/courseplan/pendingPlans',
        type: "POST",
        data: {
            instructor: $('#instructor').val(),
            stage: $('#stage').val(),
            discipline: disciplineValidade ? '' : $('#discipline').val(),
        }
    }).success(function (data) {
        $('.pending_courseplan_table_div').html(DOMPurify.sanitize(data));
        initDatatable();
    })
}

function updateCoursePlanTable() {
    const disciplineValidade = $('#discipline option:selected').index() == 0 || $('#discipline').hasClass('hide');
    $.ajax({
        url: '?r=courseplan/courseplan/index',
        type: "POST",
        data: {
            stage: $('#stage').val(),
            discipline: disciplineValidade ? '' : $('#discipline').val(),
        }
    }).success(function (data) {
        $('.courseplan_table_div').html(DOMPurify.sanitize(data));
        initDatatable();
    })
}
