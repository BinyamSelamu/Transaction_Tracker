/* =================================
   LEDGER — application script
   1. State & helpers
   2. Data loading
   3. Rendering
   4. Modal & form
   5. Smart entry (paste / OCR)
   6. Export, settings, toast
================================= */

(function () {
    "use strict";

    /* =================================
       1. STATE & HELPERS
    ================================= */

    var state = {
        period: "week",
        customStart: null,
        customEnd: null,
        filters: { channel: "all", direction: "all", search: "" },
        transactions: [],
        editingId: null,
        entryMode: "manual",
        ocrText: ""
    };

    var $ = function (id) { return document.getElementById(id); };

    var moneyFormat = new Intl.NumberFormat("en-US", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });

    function money(value) {
        return "ETB " + moneyFormat.format(Number(value) || 0);
    }

    function signedMoney(value) {
        var n = Number(value) || 0;
        return (n > 0 ? "+" : n < 0 ? "−" : "") + "ETB " + moneyFormat.format(Math.abs(n));
    }

    function prettyDate(iso) {
        if (!iso) return "";
        var parts = iso.split("-");
        if (parts.length !== 3) return iso;
        var months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
        var month = months[parseInt(parts[1], 10) - 1] || parts[1];
        return parseInt(parts[2], 10) + " " + month + " " + parts[0];
    }

    function escapeHtml(value) {
        return String(value === null || value === undefined ? "" : value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function api(path, options) {
        options = options || {};

        var config = {
            method: options.method || "GET",
            headers: { "Accept": "application/json" }
        };

        if (options.body !== undefined) {
            config.headers["Content-Type"] = "application/json";
            config.body = JSON.stringify(options.body);
        }

        return fetch(path, config).then(function (response) {
            return response.json().catch(function () {
                throw new Error("The server returned an unexpected response.");
            }).then(function (payload) {
                if (!response.ok || payload.ok === false) {
                    var error = new Error(payload.message || "Request failed.");
                    error.fields = payload.errors || {};
                    throw error;
                }
                return payload;
            });
        });
    }

    function debounce(fn, wait) {
        var timer;
        return function () {
            var args = arguments;
            clearTimeout(timer);
            timer = setTimeout(function () { fn.apply(null, args); }, wait);
        };
    }

    /* =================================
       2. DATA LOADING
    ================================= */

    function toIsoDate(date) {
        var month = String(date.getMonth() + 1).padStart(2, "0");
        var day = String(date.getDate()).padStart(2, "0");
        return date.getFullYear() + "-" + month + "-" + day;
    }

    /**
     * The date range for the selected period, mirroring the server rules.
     * Weeks start on Monday, matching the Ethiopian calendar week.
     */
    function periodRange() {
        var today = new Date();

        if (state.period === "day") {
            return { start: toIsoDate(today), end: toIsoDate(today) };
        }

        if (state.period === "week") {
            var offset = (today.getDay() + 6) % 7;
            var monday = new Date(today);
            monday.setDate(today.getDate() - offset);
            var sunday = new Date(monday);
            sunday.setDate(monday.getDate() + 6);
            return { start: toIsoDate(monday), end: toIsoDate(sunday) };
        }

        if (state.period === "month") {
            var first = new Date(today.getFullYear(), today.getMonth(), 1);
            var last = new Date(today.getFullYear(), today.getMonth() + 1, 0);
            return { start: toIsoDate(first), end: toIsoDate(last) };
        }

        if (state.period === "custom") {
            var start = state.customStart || toIsoDate(today);
            var end = state.customEnd || start;
            if (end < start) {
                var swap = start;
                start = end;
                end = swap;
            }
            return { start: start, end: end };
        }

        return { start: null, end: null };
    }

    function loadAll() {
        var range = periodRange();

        var summaryParams = new URLSearchParams();
        summaryParams.set("period", state.period);

        if (state.period === "custom") {
            summaryParams.set("start", range.start);
            summaryParams.set("end", range.end);
        }

        var listParams = new URLSearchParams();

        if (range.start) listParams.set("from", range.start);
        if (range.end) listParams.set("end", range.end);

        listParams.set("channel", state.filters.channel);
        listParams.set("direction", state.filters.direction);

        if (state.filters.search) {
            listParams.set("search", state.filters.search);
        }

        return Promise.all([
            api("api/summary.php?" + summaryParams.toString()),
            api("api/transactions.php?" + listParams.toString())
        ]).then(function (results) {
            state.transactions = results[1].transactions || [];
            renderSummary(results[0]);
            renderChart(results[0].daily || []);
            renderChannels(results[0].channels || {});
            renderTable();
        }).catch(function (error) {
            toast(error.message || "Could not load your ledger.", "error");
        });
    }

    /* =================================
       3. RENDERING
    ================================= */

    function renderSummary(data) {
        var totals = data.totals || { in: 0, out: 0, net: 0, count: 0 };
        var previous = data.previous || { in: 0, out: 0, net: 0, count: 0 };

        $("totalIn").textContent = money(totals.in);
        $("totalOut").textContent = money(totals.out);
        $("totalCount").textContent = totals.count;

        var netCard = $("netCard");
        netCard.classList.toggle("is-positive", totals.net > 0);
        netCard.classList.toggle("is-negative", totals.net < 0);
        $("totalNet").textContent = signedMoney(totals.net);

        var balance = (data.balance || {}).current || 0;
        var balanceEl = $("currentBalance");
        balanceEl.textContent = money(balance);
        balanceEl.classList.toggle("is-negative", balance < 0);

        renderDelta("deltaIn", totals.in, previous.in, true);
        renderDelta("deltaOut", totals.out, previous.out, false);
        renderDelta("deltaNet", totals.net, previous.net, true);
        renderDelta("deltaCount", totals.count, previous.count, true);

        var period = data.period || {};
        $("periodLabel").textContent = period.label + " · " + period.range;
        $("chartSub").textContent = period.label + " — " + period.range;
    }

    function renderDelta(elementId, current, previous, upIsGood) {
        var el = $(elementId);
        el.classList.remove("is-up", "is-down");

        if (!previous) {
            el.textContent = "no previous period to compare";
            return;
        }

        var difference = current - previous;

        if (difference === 0) {
            el.textContent = "same as the previous period";
            return;
        }

        var percent = previous === 0 ? null : Math.round((difference / previous) * 100);
        var direction = difference > 0 ? "up" : "down";
        var good = upIsGood ? difference > 0 : difference < 0;

        el.classList.add(good ? "is-up" : "is-down");

        var text = percent === null
            ? (direction === "up" ? "up" : "down") + " from ETB " + moneyFormat.format(Math.abs(previous))
            : (direction === "up" ? "+" : "−") + Math.abs(percent) + "% vs the previous period";

        el.textContent = text;
    }

    function renderChart(daily) {
        var container = $("dailyChart");
        var empty = $("chartEmpty");

        container.innerHTML = "";

        if (!daily.length) {
            empty.hidden = false;
            return;
        }

        empty.hidden = true;

        var max = 0;
        daily.forEach(function (row) {
            max = Math.max(max, row.in, row.out);
        });

        daily.forEach(function (row) {
            var element = document.createElement("div");
            element.className = "chart-row";

            var inWidth = max ? Math.round((row.in / max) * 100) : 0;
            var outWidth = max ? Math.round((row.out / max) * 100) : 0;

            element.innerHTML =
                '<span class="chart-day">' + escapeHtml(prettyDate(row.date)) + '</span>' +
                '<span class="chart-bars">' +
                '<span class="chart-bar chart-bar-in" style="width:' + inWidth + '%"></span>' +
                '<span class="chart-bar chart-bar-out" style="width:' + outWidth + '%"></span>' +
                '</span>' +
                '<span class="chart-net ' + (row.net > 0 ? "is-positive" : row.net < 0 ? "is-negative" : "is-zero") + '">' +
                escapeHtml(signedMoney(row.net)) + '</span>';

            container.appendChild(element);
        });
    }

    function renderChannels(channels) {
        var container = $("channelList");
        container.innerHTML = "";

        var order = ["cbe", "telebirr", "other"];
        var shortLabel = { cbe: "CBE", telebirr: "TB", other: "—" };

        order.forEach(function (key) {
            var channel = channels[key];

            if (!channel) return;

            var item = document.createElement("div");
            item.className = "channel-item";

            item.innerHTML =
                '<span class="channel-badge ' + key + '">' + escapeHtml(shortLabel[key]) + '</span>' +
                '<span class="channel-info">' +
                '<span class="channel-name">' + escapeHtml(channel.label) + '</span>' +
                '<span class="channel-meta">' + channel.count + ' transaction' + (channel.count === 1 ? "" : "s") +
                ' · in ' + escapeHtml(money(channel.in)) + ' · out ' + escapeHtml(money(channel.out)) + '</span>' +
                '</span>' +
                '<span class="channel-net ' + (channel.net > 0 ? "is-positive" : channel.net < 0 ? "is-negative" : "") + '">' +
                escapeHtml(signedMoney(channel.net)) + '</span>';

            container.appendChild(item);
        });
    }

    function renderTable() {
        var body = $("txnBody");
        var empty = $("tableEmpty");
        var table = body.closest(".table-scroll");

        body.innerHTML = "";

        $("tableSub").textContent = state.transactions.length +
            (state.transactions.length === 1 ? " entry" : " entries");

        if (!state.transactions.length) {
            empty.hidden = false;
            table.hidden = true;
            return;
        }

        empty.hidden = true;
        table.hidden = false;

        state.transactions.forEach(function (txn) {
            var row = document.createElement("tr");
            var directionLabel = txn.direction === "in" ? "in" : "out";

            row.innerHTML =
                '<td class="txn-date">' + escapeHtml(prettyDate(txn.txn_date)) + '</td>' +
                '<td class="txn-name">' + escapeHtml(txn.person_name) +
                (txn.source !== "manual" ? ' <span class="pill ' + escapeHtml(txn.source) + '">' + escapeHtml(txn.source.toUpperCase()) + '</span>' : '') +
                '</td>' +
                '<td><span class="pill ' + escapeHtml(txn.channel) + '">' + escapeHtml(txn.channel_label) + '</span></td>' +
                '<td class="txn-ref' + (txn.txn_id ? "" : " is-empty") + '">' +
                (txn.txn_id ? escapeHtml(txn.txn_id) : "—") + '</td>' +
                '<td>' + (txn.category ? escapeHtml(txn.category) : '<span class="txn-ref is-empty">—</span>') + '</td>' +
                '<td class="num txn-amount is-' + directionLabel + '">' +
                (txn.direction === "in" ? "+" : "−") + escapeHtml(moneyFormat.format(txn.amount)) + '</td>' +
                '<td class="num"><span class="row-actions">' +
                '<button class="row-btn" data-action="edit" data-id="' + txn.id + '" aria-label="Edit transaction">' +
                '<svg viewBox="0 0 24 24" focusable="false"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg></button>' +
                '<button class="row-btn danger" data-action="delete" data-id="' + txn.id + '" aria-label="Delete transaction">' +
                '<svg viewBox="0 0 24 24" focusable="false"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/></svg></button>' +
                '</span></td>';

            body.appendChild(row);
        });
    }

    /* =================================
       4. MODAL & FORM
    ================================= */

    function openModal() {
        $("txnModal").hidden = false;
        document.body.style.overflow = "hidden";
        setTimeout(function () { $("fName").focus(); }, 60);
    }

    function closeModal() {
        $("txnModal").hidden = true;
        document.body.style.overflow = "";
        resetForm();
    }

    function resetForm() {
        state.editingId = null;
        state.ocrText = "";

        $("txnForm").reset();
        $("fDate").value = new Date().toISOString().slice(0, 10);
        $("fChannel").value = "cbe";
        $("fDirection").value = "";
        $("confidence").hidden = true;
        $("ocrPreview").hidden = true;
        $("ocrPreview").textContent = "";
        $("parseOcrBtn").hidden = true;
        $("smsText").value = "";
        $("smsHint").textContent = "The amount, name, date and reference are filled in for you to check.";

        clearErrors();
    }

    function clearErrors() {
        ["fName", "fAmount", "fDirection", "fDate", "fTxnId"].forEach(function (id) {
            var input = $(id);
            var error = $(id + "Error");

            if (input) input.removeAttribute("aria-invalid");
            if (error) {
                error.textContent = "";
                error.hidden = true;
            }
        });
    }

    function showFieldError(id, message) {
        var input = $(id);
        var error = $(id + "Error");

        if (input) input.setAttribute("aria-invalid", "true");
        if (error) {
            error.textContent = message;
            error.hidden = false;
        }
    }

    function fillForm(fields) {
        if (fields.person_name) $("fName").value = fields.person_name;
        if (fields.amount) $("fAmount").value = fields.amount;
        if (fields.direction) $("fDirection").value = fields.direction;
        if (fields.txn_date) $("fDate").value = fields.txn_date;
        if (fields.txn_id) $("fTxnId").value = fields.txn_id;
        if (fields.channel) $("fChannel").value = fields.channel;
        if (fields.category) $("fCategory").value = fields.category;
    }

    function validateForm() {
        clearErrors();

        var valid = true;
        var firstBad = null;

        function fail(id, message) {
            showFieldError(id, message);
            valid = false;
            if (!firstBad) firstBad = $(id);
        }

        if (!$("fName").value.trim()) fail("fName", "Enter a name.");
        if (!parseFloat($("fAmount").value) || parseFloat($("fAmount").value) <= 0) fail("fAmount", "Enter an amount above zero.");
        if (!$("fDirection").value) fail("fDirection", "Choose money in or money out.");
        if (!$("fDate").value) fail("fDate", "Choose a date.");

        if (!valid && firstBad) firstBad.focus();

        return valid;
    }

    function saveTransaction(event) {
        event.preventDefault();

        if (!validateForm()) return;

        var payload = {
            person_name: $("fName").value.trim(),
            amount: parseFloat($("fAmount").value),
            direction: $("fDirection").value,
            txn_date: $("fDate").value,
            txn_id: $("fTxnId").value.trim(),
            channel: $("fChannel").value,
            category: $("fCategory").value,
            notes: $("fNotes").value.trim(),
            source: state.entryMode === "ocr" ? "ocr" : state.entryMode === "sms" ? "sms" : "manual",
            raw_text: state.ocrText || ($("smsText").value || "")
        };

        var request = state.editingId
            ? api("api/transactions.php", { method: "PUT", body: Object.assign({ id: state.editingId }, payload) })
            : api("api/transactions.php", { method: "POST", body: payload });

        $("saveBtn").disabled = true;

        request
            .then(function (result) {
                toast(result.message || "Saved.", "success");
                closeModal();
                loadAll();
            })
            .catch(function (error) {
                Object.keys(error.fields || {}).forEach(function (field) {
                    var map = {
                        person_name: "fName", amount: "fAmount", direction: "fDirection",
                        txn_date: "fDate", txn_id: "fTxnId"
                    };
                    if (map[field]) showFieldError(map[field], error.fields[field]);
                });

                toast(error.message || "Could not save that transaction.", "error");
            })
            .finally(function () {
                $("saveBtn").disabled = false;
            });
    }

    function editTransaction(id) {
        var txn = state.transactions.find(function (item) { return String(item.id) === String(id); });

        if (!txn) return;

        state.editingId = txn.id;
        state.entryMode = "manual";

        $("modalTitle").textContent = "Edit transaction";
        $("fName").value = txn.person_name;
        $("fAmount").value = txn.amount;
        $("fDirection").value = txn.direction;
        $("fDate").value = txn.txn_date;
        $("fTxnId").value = txn.txn_id;
        $("fChannel").value = txn.channel;
        $("fCategory").value = txn.category || "";
        $("fNotes").value = txn.notes || "";
        $("confidence").hidden = true;

        setEntryMode("manual");
        openModal();
    }

    function deleteTransaction(id) {
        if (!confirm("Delete this transaction? This cannot be undone.")) return;

        api("api/transactions.php?id=" + encodeURIComponent(id), { method: "DELETE" })
            .then(function (result) {
                toast(result.message || "Deleted.", "success");
                loadAll();
            })
            .catch(function (error) {
                toast(error.message || "Could not delete that transaction.", "error");
            });
    }

    function setEntryMode(mode) {
        state.entryMode = mode;

        document.querySelectorAll(".modal-tab").forEach(function (tab) {
            tab.classList.toggle("is-active", tab.dataset.entry === mode);
        });

        $("panelSms").hidden = mode !== "sms";
        $("panelOcr").hidden = mode !== "ocr";

        if (mode === "manual") {
            $("confidence").hidden = true;
        }
    }

    /* =================================
       5. SMART ENTRY
    ================================= */

    function applyParsedFields(parsed, sourceLabel) {
        fillForm({
            person_name: parsed.person_name,
            amount: parsed.amount,
            direction: parsed.direction,
            txn_date: parsed.txn_date,
            txn_id: parsed.txn_id,
            channel: parsed.channel
        });

        // Anything the reader could not make sense of needs a human.
        var unsure = [];

        if (parsed.amount === null) unsure.push("the amount");
        if (parsed.direction === null) unsure.push("whether it was in or out");
        if (parsed.date_found === false) unsure.push("the date");
        if (!parsed.person_name) unsure.push("the name");

        var confidence = $("confidence");
        confidence.hidden = false;
        confidence.classList.toggle("is-low", parsed.confidence < 70 || unsure.length > 0);

        var note = escapeHtml(sourceLabel) + " — read with " + parsed.confidence + "% confidence.";

        if (unsure.length) {
            note += " Please check " + escapeHtml(unsure.join(", ")) + ".";
        }

        confidence.innerHTML =
            '<span>' + note + '</span>' +
            '<span class="confidence-bar"><span style="width:' + parsed.confidence + '%"></span></span>';

        if (parsed.amount === null) {
            $("smsHint").textContent = "Could not find an amount — fill it in yourself.";
        } else if (parsed.direction === null) {
            $("smsHint").textContent = "Found the amount, but not whether it was in or out.";
        } else {
            $("smsHint").textContent = "Check the details below, then save.";
        }
    }

    function parseText(text, sourceLabel) {
        if (!text || !text.trim()) {
            toast("There is no text to read.", "error");
            return Promise.resolve(null);
        }

        return api("api/parse.php", { method: "POST", body: { text: text } })
            .then(function (result) {
                applyParsedFields(result.parsed, sourceLabel);
                return result.parsed;
            })
            .catch(function (error) {
                toast(error.message || "Could not read that text.", "error");
                return null;
            });
    }

    function parseSms() {
        var text = $("smsText").value;
        $("smsHint").textContent = "Reading…";
        parseText(text, "SMS");
    }

    /**
     * Prepare an image for OCR.
     *
     * Phone screenshots are usually light text on a dark background, which
     * the recogniser reads poorly. We invert those, and scale small images
     * up, so the text comes back clean.
     */
    function prepareImage(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var image = new Image();

            image.onload = function () {
                URL.revokeObjectURL(url);

                var scale = Math.min(3, Math.max(1, 1100 / image.width));
                var width = Math.round(image.width * scale);
                var height = Math.round(image.height * scale);

                var canvas = document.createElement("canvas");
                canvas.width = width;
                canvas.height = height;

                var context = canvas.getContext("2d", { willReadFrequently: true });
                context.drawImage(image, 0, 0, width, height);

                var pixels = context.getImageData(0, 0, width, height);
                var data = pixels.data;
                var total = 0;
                var samples = 0;

                for (var i = 0; i < data.length; i += 4 * 37) {
                    total += 0.2126 * data[i] + 0.7152 * data[i + 1] + 0.0722 * data[i + 2];
                    samples++;
                }

                var brightness = samples ? total / samples : 255;

                if (brightness < 120) {
                    // Dark background — invert so the text reads as dark on light.
                    for (var j = 0; j < data.length; j += 4) {
                        data[j] = 255 - data[j];
                        data[j + 1] = 255 - data[j + 1];
                        data[j + 2] = 255 - data[j + 2];
                    }
                    context.putImageData(pixels, 0, 0);
                }

                resolve({ canvas: canvas, inverted: brightness < 120 });
            };

            image.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error("That file could not be opened as an image."));
            };

            image.src = url;
        });
    }

    function runOcr(file) {
        if (!file) return;

        var hint = $("ocrHint");
        hint.textContent = "Reading the screenshot…";

        if (typeof window.Tesseract === "undefined") {
            hint.textContent = "The text reader did not load. Check that assets are served correctly.";
            return;
        }

        var worker;

        prepareImage(file)
            .then(function (prepared) {
                return window.Tesseract.createWorker("eng", 1, {
                    workerPath: "vendor/tesseract/worker.min.js",
                    corePath: "vendor/tesseract/",
                    langPath: "vendor/tessdata",
                    logger: function (message) {
                        if (message.status === "recognizing text") {
                            hint.textContent = "Reading the screenshot… " + Math.round(message.progress * 100) + "%";
                        }
                    }
                }).then(function (created) {
                    worker = created;
                    return created.recognize(prepared.canvas);
                });
            })
            .then(function (result) {
                var text = (result && result.data && result.data.text) || "";

                state.ocrText = text;

                var preview = $("ocrPreview");
                preview.hidden = false;
                preview.textContent = text.trim() || "(no text found)";

                hint.textContent = "Reading the screenshot… done.";

                return parseText(text, "Screenshot");
            })
            .catch(function (error) {
                hint.textContent = "Could not read that image: " + (error.message || "unknown error");
            })
            .finally(function () {
                if (worker) worker.terminate();
            });
    }

    /* =================================
       6. EXPORT, SETTINGS, TOAST
    ================================= */

    function exportCsv() {
        if (!state.transactions.length) {
            toast("Nothing to export in this period.", "error");
            return;
        }

        var header = ["Date", "Name", "Amount", "Direction", "Transaction ID", "Channel", "Category", "Notes"];
        var lines = [header.join(",")];

        state.transactions.forEach(function (txn) {
            lines.push([
                txn.txn_date,
                txn.person_name,
                txn.amount.toFixed(2),
                txn.direction === "in" ? "Money in" : "Money out",
                txn.txn_id,
                txn.channel_label,
                txn.category,
                txn.notes
            ].map(csvCell).join(","));
        });

        var blob = new Blob(["﻿" + lines.join("\r\n")], { type: "text/csv;charset=utf-8;" });
        var url = URL.createObjectURL(blob);
        var link = document.createElement("a");

        link.href = url;
        link.download = "ledger-" + new Date().toISOString().slice(0, 10) + ".csv";
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);

        toast("Exported " + state.transactions.length + " transactions.", "success");
    }

    function csvCell(value) {
        var text = String(value === null || value === undefined ? "" : value);
        return '"' + text.replace(/"/g, '""') + '"';
    }

    function saveOpeningBalance(event) {
        event.preventDefault();

        api("api/settings.php", {
            method: "POST",
            body: { opening_balance: parseFloat($("openingBalance").value) || 0 }
        }).then(function () {
            toast("Opening balance saved.", "success");
            $("settingsModal").hidden = true;
            document.body.style.overflow = "";
            loadAll();
        }).catch(function (error) {
            toast(error.message || "Could not save that.", "error");
        });
    }

    function toast(message, type) {
        var element = document.createElement("div");
        element.className = "toast" + (type ? " is-" + type : "");
        element.textContent = message;

        $("toastStack").appendChild(element);

        setTimeout(function () {
            element.style.opacity = "0";
            element.style.transform = "translateY(8px)";
            element.style.transition = "opacity .3s ease, transform .3s ease";
            setTimeout(function () { element.remove(); }, 320);
        }, 3600);
    }

    /* =================================
       WIRING
    ================================= */

    function init() {
        // Period tabs
        document.querySelectorAll(".period-tab").forEach(function (tab) {
            tab.addEventListener("click", function () {
                document.querySelectorAll(".period-tab").forEach(function (other) {
                    other.classList.toggle("is-active", other === tab);
                });

                state.period = tab.dataset.period;
                $("customRange").hidden = state.period !== "custom";

                if (state.period === "custom") {
                    var today = toIsoDate(new Date());

                    if (!$("customStart").value) $("customStart").value = today;
                    if (!$("customEnd").value) $("customEnd").value = today;

                    state.customStart = $("customStart").value;
                    state.customEnd = $("customEnd").value;
                }

                loadAll();
            });
        });

        $("applyCustom").addEventListener("click", function () {
            state.customStart = $("customStart").value;
            state.customEnd = $("customEnd").value;
            loadAll();
        });

        // Filters
        $("filterChannel").addEventListener("change", function () {
            state.filters.channel = this.value;
            loadAll();
        });

        $("filterDirection").addEventListener("change", function () {
            state.filters.direction = this.value;
            loadAll();
        });

        $("searchInput").addEventListener("input", debounce(function () {
            state.filters.search = $("searchInput").value.trim();
            loadAll();
        }, 260));

        // Modal
        $("openAddBtn").addEventListener("click", function () {
            resetForm();
            $("modalTitle").textContent = "Add transaction";
            setEntryMode("manual");
            openModal();
        });

        document.querySelectorAll("[data-close]").forEach(function (element) {
            element.addEventListener("click", function () {
                if (element.closest("#settingsModal")) {
                    $("settingsModal").hidden = true;
                    document.body.style.overflow = "";
                } else {
                    closeModal();
                }
            });
        });

        document.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                if (!$("txnModal").hidden) closeModal();
                if (!$("settingsModal").hidden) {
                    $("settingsModal").hidden = true;
                    document.body.style.overflow = "";
                }
            }
        });

        // Entry mode tabs
        document.querySelectorAll(".modal-tab").forEach(function (tab) {
            tab.addEventListener("click", function () {
                setEntryMode(tab.dataset.entry);
            });
        });

        $("parseSmsBtn").addEventListener("click", parseSms);
        $("parseOcrBtn").addEventListener("click", function () {
            parseText(state.ocrText, "Screenshot");
        });

        // File / drag-and-drop for screenshots
        var dropZone = $("dropZone");
        var fileInput = $("ocrFile");

        dropZone.addEventListener("click", function () { fileInput.click(); });

        dropZone.addEventListener("keydown", function (event) {
            if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                fileInput.click();
            }
        });

        fileInput.addEventListener("change", function () {
            if (fileInput.files && fileInput.files[0]) runOcr(fileInput.files[0]);
        });

        ["dragenter", "dragover"].forEach(function (name) {
            dropZone.addEventListener(name, function (event) {
                event.preventDefault();
                dropZone.classList.add("is-over");
            });
        });

        ["dragleave", "drop"].forEach(function (name) {
            dropZone.addEventListener(name, function (event) {
                event.preventDefault();
                dropZone.classList.remove("is-over");
            });
        });

        dropZone.addEventListener("drop", function (event) {
            var file = event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files[0];
            if (file) runOcr(file);
        });

        // Save
        $("txnForm").addEventListener("submit", saveTransaction);

        // Table row actions
        $("txnBody").addEventListener("click", function (event) {
            var button = event.target.closest("[data-action]");

            if (!button) return;

            if (button.dataset.action === "edit") editTransaction(button.dataset.id);
            if (button.dataset.action === "delete") deleteTransaction(button.dataset.id);
        });

        // Export
        $("exportBtn").addEventListener("click", exportCsv);

        // Settings
        $("settingsBtn").addEventListener("click", function () {
            api("api/settings.php")
                .then(function (result) {
                    $("openingBalance").value = result.opening_balance || 0;
                    $("settingsModal").hidden = false;
                    document.body.style.overflow = "hidden";
                })
                .catch(function (error) {
                    toast(error.message || "Could not load settings.", "error");
                });
        });

        $("settingsForm").addEventListener("submit", saveOpeningBalance);

        // Categories
        var categories = ["Transfer", "Salary", "Food & Drink", "Transport", "Airtime & Data",
            "Shopping", "Bills & Utilities", "Family", "Health", "Education", "Business", "Other"];

        var select = $("fCategory");
        categories.forEach(function (category) {
            var option = document.createElement("option");
            option.value = category;
            option.textContent = category;
            select.appendChild(option);
        });

        // Initial load
        $("fDate").value = new Date().toISOString().slice(0, 10);
        loadAll();
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }

})();
