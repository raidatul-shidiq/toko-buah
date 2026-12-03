/* TokoBuah POS — global JS */
(function () {
    "use strict";

    var toggle = document.getElementById("sidebarToggle");
    var sidebar = document.getElementById("sidebar");
    var overlay = document.getElementById("sidebarOverlay");

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove("open");
        if (overlay) overlay.classList.remove("show");
    }

    if (toggle && sidebar) {
        toggle.addEventListener("click", function () {
            sidebar.classList.toggle("open");
            if (overlay) overlay.classList.toggle("show", sidebar.classList.contains("open"));
        });
    }
    if (overlay) overlay.addEventListener("click", closeSidebar);

    // ===== Popup notifikasi & konfirmasi =====
    var META = {
        success: { icon: "✅", title: "Berhasil" },
        error:   { icon: "⛔", title: "Gagal" },
        warning: { icon: "⚠️", title: "Perhatian" },
        info:    { icon: "ℹ️", title: "Informasi" }
    };
    var queue = [];
    var showing = false;

    function build(type, message, opts) {
        var m = META[type] || META.info;
        var back = document.createElement("div");
        back.className = "pop-backdrop";
        var box = document.createElement("div");
        box.className = "pop-box pop-" + type;
        box.setAttribute("role", opts.confirm ? "alertdialog" : "alert");
        box.setAttribute("aria-modal", "true");
        var ico = document.createElement("div");
        ico.className = "pop-ico";
        ico.textContent = opts.confirm ? "❓" : m.icon;
        var title = document.createElement("div");
        title.className = "pop-title";
        title.textContent = opts.title || (opts.confirm ? "Konfirmasi" : m.title);
        var msg = document.createElement("div");
        msg.className = "pop-msg";
        msg.textContent = message;
        var foot = document.createElement("div");
        foot.className = "pop-foot";
        box.appendChild(ico); box.appendChild(title); box.appendChild(msg); box.appendChild(foot);
        back.appendChild(box);
        return { back: back, foot: foot };
    }

    function btn(label, cls) {
        var b = document.createElement("button");
        b.type = "button";
        b.className = "btn " + cls;
        b.textContent = label;
        return b;
    }

    function present(item) {
        showing = true;
        var ui = build(item.type, item.message, item);
        var timer = null;
        function close(result) {
            if (timer) window.clearTimeout(timer);
            document.removeEventListener("keydown", onKey);
            if (ui.back.parentNode) ui.back.parentNode.removeChild(ui.back);
            showing = false;
            if (item.confirm && result && item.onOk) item.onOk();
            if (item.confirm && !result && item.onCancel) item.onCancel();
            next();
        }
        function onKey(ev) {
            if (ev.key === "Escape") close(false);
        }
        if (item.confirm) {
            var no = btn(item.cancelText || "Batal", "btn-outline");
            var yes = btn(item.okText || "Ya, lanjutkan", item.danger === false ? "btn-primary" : "btn-danger");
            no.addEventListener("click", function () { close(false); });
            yes.addEventListener("click", function () { close(true); });
            ui.foot.appendChild(no); ui.foot.appendChild(yes);
            ui.back.addEventListener("click", function (ev) { if (ev.target === ui.back) close(false); });
            document.body.appendChild(ui.back);
            yes.focus();
        } else {
            var ok = btn("OK", "btn-primary");
            ok.addEventListener("click", function () { close(true); });
            ui.foot.appendChild(ok);
            ui.back.addEventListener("click", function (ev) { if (ev.target === ui.back) close(true); });
            document.body.appendChild(ui.back);
            ok.focus();
            if (item.type === "success") timer = window.setTimeout(function () { close(true); }, 4500);
        }
        document.addEventListener("keydown", onKey);
    }

    function next() {
        if (showing || !queue.length) return;
        present(queue.shift());
    }

    function enqueue(item) {
        queue.push(item);
        next();
    }

    window.TBPopup = {
        notify: function (type, message, opts) {
            enqueue(Object.assign({ type: type, message: message, confirm: false }, opts || {}));
        },
        confirm: function (message, onOk, opts) {
            enqueue(Object.assign({ type: "warning", message: message, confirm: true, onOk: onOk }, opts || {}));
        }
    };

    function textOf(el) {
        var d = el.querySelector("div");
        var lis = el.querySelectorAll("li");
        if (lis.length) {
            var head = d && d.querySelector("b") ? d.querySelector("b").textContent.trim() : "";
            var items = [];
            lis.forEach(function (li) { items.push("• " + li.textContent.replace(/\s+/g, " ").trim()); });
            return (head ? head + "\n" : "") + items.join("\n");
        }
        return ((d || el).textContent || "").replace(/\s+/g, " ").trim();
    }
    function typeOf(el) {
        var t = "info";
        ["success", "error", "warning", "info"].forEach(function (k) {
            if (el.classList.contains("alert-" + k)) t = k;
        });
        return t;
    }

    // Semua pesan flash (setelah simpan, ubah, hapus, login, logout, dll.) dan pesan error form -> popup.
    function convertAlerts() {
        var els = [];
        document.querySelectorAll(".flash-source .alert").forEach(function (el) { els.push(el); });
        document.querySelectorAll(".alert-error:not(.hidden)").forEach(function (el) {
            if (!el.closest(".flash-source")) els.push(el);
        });
        els.forEach(function (el) {
            var msg = textOf(el);
            if (msg) window.TBPopup.notify(typeOf(el), msg);
            if (el.parentNode) el.parentNode.removeChild(el);
        });
    }

    // Konfirmasi aksi (hapus, nonaktifkan, keluar, dll.) -> popup
    document.querySelectorAll("[data-confirm]").forEach(function (el) {
        el.addEventListener("click", function (ev) {
            if (el.getAttribute("data-confirmed") === "1") return;
            ev.preventDefault();
            var msg = el.getAttribute("data-confirm") || "Yakin melanjutkan?";
            window.TBPopup.confirm(msg, function () {
                el.setAttribute("data-confirmed", "1");
                var form = el.closest("form");
                if (el.tagName === "A") {
                    window.location.href = el.href;
                } else if (form) {
                    if (form.requestSubmit) form.requestSubmit(el.type === "submit" ? el : undefined);
                    else form.submit();
                } else {
                    el.click();
                }
            }, { danger: !/keluar/i.test(msg), okText: /keluar/i.test(msg) ? "Ya, keluar" : "Ya, lanjutkan" });
        });
    });

    convertAlerts();
})();
