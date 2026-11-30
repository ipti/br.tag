(function ($) {
    function escapeHtml(value) {
        return $("<div>").text(value == null ? "" : String(value)).html();
    }

    function renderDays(container, days, monthLabel) {
        var diaryUrl = container.data("diary-url");
        var html = days.map(function (day) {
            var registered = day.registered
                ? '<div class="t-badge-success t-margin-none--left">Aula registrada</div>'
                : "";
            return ""
                + '<div class="column clearfix no-grow">'
                + '<a href="' + escapeHtml(diaryUrl + "&date=" + encodeURIComponent(day.date)) + '" class="t-cards">'
                + '<div class="t-cards-content">'
                + '<div class="t-tag-primary t-margin-none--left">' + escapeHtml(monthLabel) + "</div>"
                + '<div class="t-cards-title">' + escapeHtml(day.date) + "</div>"
                + '<div class="t-cards-text clear-margin--left">' + escapeHtml(day.weekDay) + "</div>"
                + registered
                + "</div></a></div>";
        }).join("");

        container.find(".js-days-cards").html(html);
        container.find(".js-subtitle").toggleClass("hide", html === "");
    }

    $(document).on("change", ".js-macete-diary-days select.js-months", function () {
        var container = $(".js-macete-diary-days");
        var value = $(this).val();
        var monthLabel = $(this).find("option:selected").text();

        container.find(".js-days-error").addClass("hide").text("");
        if (!value) {
            renderDays(container, [], "");
            return;
        }

        $.ajax({
            type: "POST",
            url: container.data("days-url"),
            dataType: "json",
            data: {
                year: value.split("-")[0],
                month: value.split("-")[1],
            },
        }).done(function (response) {
            if (!response.valid) {
                renderDays(container, [], "");
                container.find(".js-days-error").removeClass("hide").text(response.error);
                return;
            }
            renderDays(container, response.days, monthLabel);
        });
    });
})(jQuery);
