window.location.search.includes("update")
    ? $(".last").css("display", "flex")
    : $(".last").css("display", "none");

$(document).ready(function () {
    if ($("#others-check").is(":checked")) {
        $(".others-text-box").show();
    } else {
        $(".others-text-box").hide();
    }

    if ($("#show-student-civil-name").is(":checked")) {
        $(".student-civil-name").show();
        $("#show-student-civil-name-box").hide();
    }

    let simple = getUrlVars()["simple"];
    if (simple == "1") {
        $("#tab-student-documents").hide();
        $(".js-hide-not-required").hide();
        $("#StudentEnrollment_classroom_fk")
            .closest(".js-hide-not-required")
            .show();
    }
    $(".tab-student").show();
    $(".tab-content").show();

    $(".ui-accordion-header a").click(function (event) {
        event.preventDefault();
        let url = $(this).attr("href");
        window.location.href = url;
    });
    $(".ui-accordion-header").click(function (event) {
        if (!$(this).hasClass("ui-accordion-header-active")) {
            $(this).find($(".accordion-arrow-icon")).addClass("rotate");
        } else {
            $(this).find($(".accordion-arrow-icon")).removeClass("rotate");
        }
    });
    $(function () {
        $("#accordion").accordion({
            active: false,
            collapsible: true,
            icons: false,
            heightStyle: "content",
            animate: 600,
        });
    });
});

$(".heading-buttons").css("width", $("#content").width());

function getUrlVars() {
    let vars = {};
    return vars;
}

$(document).on("change", "#StudentEnrollment_public_transport", function () {
    if ($(this).is(":checked")) {
        $("#transport_responsable, #transport_type")
            .show()
            .find(".control-label")
            .addClass("required");
    } else {
        $("#StudentEnrollment_transport_responsable_government")
            .val("")
            .trigger("change.select2");
        $("#transport_type input[type=checkbox]:checked").prop(
            "checked",
            false
        );
        $("#transport_responsable, #transport_type").hide();
    }
});

$(document).on("change", "#others-check", function () {
    if ($(this).is(":checked")) {
        $(".others-text-box").show();
    } else {
        $(".others-text-box").hide();
    }
});

$(document).on("change", "#show-student-civil-name", function () {
    if ($(this).is(":checked")) {
        $(".student-civil-name").show();
        $("#show-student-civil-name-box").hide();
    }
});
$("#StudentEnrollment_public_transport").trigger("change");

$(document).on("change", "#StudentIdentification_color_race", function() {
    if ($(this).val() == "5") {
        $(".js-is-indigenous").show()
    } else {
        $("#StudentIdentification_id_indigenous_people").val(null).trigger("change");
        $(".js-is-indigenous").hide()
    }
});
