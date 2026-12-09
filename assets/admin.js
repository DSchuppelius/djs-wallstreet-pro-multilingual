/* DJS-Wallstreet-Pro Multilingual: Seiten im Backend (Toolbox > Uebersetzungen) */
(function () {
    "use strict";

    // Uebersicht: Tools nach Name und Zustand filtern
    var list = document.querySelector(".djs-ml-table--list");
    if (list) {
        var search = document.getElementById("djs-ml-list-search"), state = document.getElementById("djs-ml-list-state"), count = document.getElementById("djs-ml-list-count");
        var listRows = [].slice.call(list.querySelectorAll("tbody tr[data-state]"));
        var filterList = function () {
            var q = search.value.toLowerCase(), s = state.value, shown = 0;
            listRows.forEach(function (row) {
                var hide = (s !== "" && row.dataset.state !== s) || (q !== "" && row.dataset.text.indexOf(q) < 0);
                row.hidden = hide;
                shown += hide ? 0 : 1;
            });
            count.textContent = count.dataset.label.replace("%1", shown).replace("%2", listRows.length);
        };
        search.addEventListener("input", filterList);
        state.addEventListener("change", filterList);
        filterList();
    }

    // Tool: Texte filtern, offene zaehlen, alle Texte als ein Feld senden
    var form = document.getElementById("djs-ml-form");
    if (form) {
        var rows = [].slice.call(form.querySelectorAll(".djs-ml-table--strings tbody tr"));
        var only = document.getElementById("djs-ml-only-open"), filter = document.getElementById("djs-ml-filter"), stateText = document.getElementById("djs-ml-state");
        var dirty = false;
        var update = function () {
            var q = filter.value.toLowerCase(), open = 0;
            rows.forEach(function (row) {
                var area = row.querySelector("textarea"), empty = area.value === "";
                if (!row.classList.contains("is-stale")) {
                    row.classList.toggle("is-open", empty);
                    open += empty ? 1 : 0;
                }
                row.hidden = (only.checked && !empty) || (q !== "" && (row.cells[0].textContent + " " + area.value).toLowerCase().indexOf(q) < 0);
            });
            stateText.textContent = stateText.dataset.label.replace("%1", open).replace("%2", rows.filter(function (r) { return !r.classList.contains("is-stale"); }).length);
        };
        only.addEventListener("change", update);
        filter.addEventListener("input", update);
        form.addEventListener("input", function (event) {
            dirty = true;
            if (event.target.matches("textarea[data-source]")) {
                update();
            }
        });
        form.addEventListener("submit", function () {
            var out = {};
            form.querySelectorAll("textarea[data-source]").forEach(function (area) {
                if (area.value !== "") {
                    out[area.dataset.source] = area.value;
                }
            });
            document.getElementById("djs-ml-strings").value = JSON.stringify(out);
            dirty = false;
        });
        window.addEventListener("beforeunload", function (event) {
            if (dirty) {
                event.preventDefault();
            }
        });
        update();
    }
})();
