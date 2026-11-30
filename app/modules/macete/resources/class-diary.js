(function ($) {
    function container() {
        return $(".js-macete-diary");
    }

    function showError(message) {
        container().find(".js-validate").html(message).removeClass("hide");
        $("html, body").animate({ scrollTop: 0 }, 200);
    }

    function contentOf(textarea) {
        var editor = textarea.data("macete-rich-text");
        return editor ? editor.root.innerHTML : textarea.val();
    }

    function isBlank(html) {
        return $("<div>").html(html || "").text().trim() === "";
    }

    // "Nova Aula" abre/fecha o formulário, como no Diário de Classe do TAG.
    $(document).on("click", ".js-macete-diary .js-new-class-content", function () {
        var form = container().find(".js-add-new-class-content-form");
        var opening = form.hasClass("hide");
        form.toggleClass("hide", !opening);
        $(this).text(opening ? "Cancelar" : "Nova Aula");
    });

    // Ao escolher o plano, as habilidades do plano entram como sugestão.
    $(document).on("change", "select.js-macete-diary-plan", function () {
        var planId = $(this).val();
        $(".js-macete-abilities-selected").empty();
        if (!planId) {
            return;
        }

        $.ajax({
            type: "GET",
            url: "?r=macete/lessonsplan/getPlan&id=" + encodeURIComponent(planId),
        }).done(function (response) {
            var data = typeof response === "string" ? JSON.parse(response) : response;
            (data.abilityList || []).forEach(function (ability) {
                window.Macete.addAbility(ability);
            });
        });
    });

    $(document).on("click", ".js-macete-save-record", function () {
        var button = $(this);
        // "select." porque o select2 copia a classe para o container visual,
        // que vem antes do <select> e não tem valor.
        var planId = $("select.js-macete-diary-plan").val();
        var content = contentOf($("textarea.js-macete-diary-content"));
        var abilities = $(".js-macete-abilities-selected .ability-panel-option-id").map(function () {
            return $(this).val();
        }).get();

        var errors = [];
        if (!planId) {
            errors.push("O campo de plano MACETE é obrigatório");
        }
        if (isBlank(content)) {
            errors.push("O campo de anotações de aula é obrigatório");
        }
        if (errors.length) {
            showError(errors.join("<br>"));
            return;
        }

        button.addClass("disabled");
        $.ajax({
            type: "POST",
            url: container().data("save-record-url"),
            dataType: "json",
            data: {
                planId: planId,
                content: content,
                abilities: abilities,
            },
        }).done(function (response) {
            if (response.valid) {
                window.location.reload();
                return;
            }
            showError($("<div>").text(response.error).html());
        }).fail(function () {
            showError("Não foi possível salvar a aula. Tente novamente.");
        }).always(function () {
            button.removeClass("disabled");
        });
    });

    $(document).on("click", ".js-macete-diary .js-macete-delete-record", function (event) {
        event.preventDefault();
        var link = $(this);
        if (!window.confirm("Excluir este registro de aula? Essa ação não pode ser desfeita.")) {
            return;
        }

        $.post(link.data("url")).done(function () {
            window.location.href = link.data("redirect");
        }).fail(function () {
            window.alert("Não foi possível excluir o registro.");
        });
    });

    $(document).on("change", ".js-macete-frequency-checkbox", function () {
        var checkbox = $(this);
        var table = $(".js-table-frequency");
        $.ajax({
            type: "POST",
            url: container().data("save-frequency-url"),
            cache: false,
            data: {
                schedule: checkbox.data("schedule"),
                studentId: checkbox.data("student-id"),
                fault: checkbox.is(":checked") ? 1 : 0,
            },
            beforeSend: function () {
                table.css("opacity", 0.3).css("pointer-events", "none");
            },
        }).fail(function () {
            checkbox.prop("checked", !checkbox.is(":checked"));
            window.alert("Não foi possível salvar a frequência.");
        }).always(function () {
            table.css("opacity", 1).css("pointer-events", "auto");
        });
    });
})(jQuery);
