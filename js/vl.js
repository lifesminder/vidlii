/* VidLii JS Engine v1.0
 *
 *   data-vl-action="contest.vote"  click -> call a named action (see ACTIONS below; the API addresses live in this file, never in the markup); the JSON answer is {status,message}
 *   data-vl-arg-v="abc"          argument sent with the action (data-vl-arg-NAME -> ?NAME=value); the link's own href stays as the fallback without scripts
 *   data-vl-confirm="Sure?"      ask before calling
 *   data-vl-done="reload"        what to do on success: reload | remove:<selector> (closest match) | hide:<selector> | set:<key>=<value>
 *   data-vl-text="key"           element text follows the scope value
 *   data-vl-show="key"           element is visible while the scope value is truthy ("!key" negates)
 *   data-vl-class="name:key"     class "name" is present while the scope value is truthy
 *   data-vl-init='{"key":1}'     initial scope values
 *
 *
 *   <form data-vl-form="channel.comment" data-vl-into="#list, #list2" data-vl-template="#entry" data-vl-remove="#empty" data-vl-count="#total" data-vl-max="10">
 *                               submits without leaving the page (POST, the form's fields), then draws the answer's "data" from the <template> into every "into" target
 *     data-vl-position="prepend|append" (default prepend)   data-vl-after="#sel" puts the entry after that element inside the target
 *     inside the <template>:  {key} in any attribute value, data-vl-f="key" (text), data-vl-h="key" (html from the server), data-vl-if="key" (kept only while truthy);
 *                             {n} is "" for the first target, "2" for the second, ...
 *     data-vl-remove removes the matched elements (empty-state notes), data-vl-count sets their text to data.count, data-vl-max drops the oldest entries beyond that number
 *     "vl:done" is fired on the form afterwards (detail = data), the fields are reset first
 *   data-vl-template may list one template per target ("#row, #option"); data-vl-note="#sel" shows the answer's message there (green/red) instead of an alert;
 *   data-vl-delete="[data-h='x']" removes the matched elements after success; data-vl-reload reloads the page after success
 *   Any element (not only <form>) can carry data-vl-form: its inputs (and data-vl-value, sent as "value") are the fields; a [data-vl-send] button inside it, Enter in one of its
 *   text fields, or - with data-vl-auto - changing its own value submits it. (Such elements may sit inside another <form> without nesting forms.)
 *
 * vl.scope.key = value redraws every binding; vl.scan(root) wires markup added later (it also runs on its own for anything inserted into the page).
 */

(function () {
    "use strict";
    const ACTIONS = {
        "contest.vote": "/api/contest/vote",
        "playlist.remove": "/api/playlist/remove",
        "user.subscribe": "/api/user/subscribe"
    };
    const INBOX = "/api/user/inbox";
    const FORMS = {
        "channel.comment": "/api/channel/comment",
        "channel.status": "/api/channel/status",
        "channel.handle_add": "/api/channel/handle_add",
        "channel.handle_remove": "/api/channel/handle_remove",
        "channel.handle_address": "/api/channel/handle_address"
    };
    const ARG = "data-vl-arg-";
    const data = {};
    let bindings = [];

    function lookup(key) {
        const neg = key.charAt(0) === "!";
        const v = data[neg ? key.slice(1) : key];
        return neg ? !v : v;
    }

    function draw() {
        bindings.forEach(function (b) {
            const v = lookup(b.key);
            switch (b.type) {
                case "text": {
                    const t = v == null ? "" : String(v);
                    if (b.el.textContent !== t) b.el.textContent = t;
                    break;
                }
                case "show": {
                    const d = v ? "" : "none";
                    if (b.el.style.display !== d) b.el.style.display = d;
                    break;
                }
                case "class": {
                    if (b.el.classList.contains(b.name) !== !!v) b.el.classList.toggle(b.name, !!v);
                    break;
                }
            }
        });
    }

    const scope = new Proxy(data, {
        set: function (t, k, v) { t[k] = v; draw(); return true; }
    });

    function scan(root) {
        root = root || document;
        bindings = bindings.filter(function (b) { return document.contains(b.el); });
        root.querySelectorAll("[data-vl-init]").forEach(function (el) {
            try { Object.assign(data, JSON.parse(el.getAttribute("data-vl-init"))); } catch (e) {}
            el.removeAttribute("data-vl-init");
        });
        root.querySelectorAll("[data-vl-text],[data-vl-show],[data-vl-class]").forEach(function (el) {
            if (el.__vl) return;
            el.__vl = true;
            if (el.hasAttribute("data-vl-text")) bindings.push({el: el, type: "text", key: el.getAttribute("data-vl-text")});
            if (el.hasAttribute("data-vl-show")) bindings.push({el: el, type: "show", key: el.getAttribute("data-vl-show")});
            if (el.hasAttribute("data-vl-class")) {
                const p = el.getAttribute("data-vl-class").split(":");
                bindings.push({el: el, type: "class", name: p[0], key: p[1]});
            }
        });
        draw();
    }

    function done(el, how) {
        if (!how || how === "reload") { location.reload(); return; }
        const i = how.indexOf(":"), kind = how.slice(0, i), arg = how.slice(i + 1);
        if (kind === "remove") { const t = el.closest(arg); if (t) t.remove(); }
        else if (kind === "hide") { const h = el.closest(arg) || document.querySelector(arg); if (h) h.style.display = "none"; }
        else if (kind === "set") { const kv = arg.split("="); scope[kv[0]] = kv.slice(1).join("="); }
    }

    /* builds the request address from the element's action name and its data-vl-arg-* attributes */
    function address(el) {
        const base = ACTIONS[el.getAttribute("data-vl-action")];
        if (!base) return null;
        const query = new URLSearchParams();
        Array.from(el.attributes).forEach(function (a) {
            if (a.name.indexOf(ARG) === 0) query.set(a.name.slice(ARG.length), a.value);
        });
        const q = query.toString();
        return q ? base + "?" + q : base;
    }

    function post(el) {
        const url = address(el);
        if (!url) { alert("Something went wrong"); return; }
        if (el.__busy) return;
        el.__busy = true;
        el.classList.add("vl-busy");
        fetch(url, {credentials: "same-origin", headers: {"X-Requested-With": "vl"}})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d && d.status == 1) done(el, el.getAttribute("data-vl-done"));
                else alert((d && d.message) || "Something went wrong");
            })
            .catch(function () { alert("Something went wrong"); })
            .then(function () { el.__busy = false; el.classList.remove("vl-busy"); });
    }

    document.addEventListener("click", function (e) {
        const el = e.target.closest ? e.target.closest("[data-vl-action]") : null;
        if (!el) return;
        e.preventDefault();
        const q = el.getAttribute("data-vl-confirm");
        if (q && !confirm(q)) return;
        post(el);
    });

    /* header inbox counter: <a id="inbox_hd"><img id="inbox_icon"><span id="inbox_notifications"> is refreshed every 5 seconds while the answer is valid
     * (accounts that haven't confirmed their e-mail get an error answer, which leaves the counter alone and stops the polling) */
    function inbox() {
        const link = document.getElementById("inbox_hd");
        if (!link) return;
        const icon = document.getElementById("inbox_icon"), count = document.getElementById("inbox_notifications");
        function check() {
            fetch(INBOX, {credentials: "same-origin"})
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d || typeof d.notifications !== "number") { clearInterval(timer); return; }
                    const n = d.notifications;
                    if (n > 0) { link.style.setProperty("padding-left", "34px", "important"); icon.style.bottom = "2px"; }
                    icon.setAttribute("src", "/img/amsg" + (n > 0 ? 1 : 0) + ".png");
                    count.textContent = "(" + n + ")";
                })
                .catch(function () {});
        }
        const timer = setInterval(check, 5000);
        check();
    }

    /* ---- forms: post without reloading and draw the returned data ---- */
    function fill(tpl, data, n) {
        const frag = tpl.content.cloneNode(true);
        const walker = document.createTreeWalker(frag, NodeFilter.SHOW_TEXT);
        const texts = [];
        while (walker.nextNode()) texts.push(walker.currentNode);
        texts.forEach(function (t) {
            if (t.nodeValue.indexOf("{") >= 0) t.nodeValue = t.nodeValue.replace(/\{(\w+)\}/g, function (m, k) { return k === "n" ? n : (data[k] == null ? m : data[k]); });
        });
        frag.querySelectorAll("*").forEach(function (el) {
            Array.from(el.attributes).forEach(function (a) {
                if (a.value.indexOf("{") < 0) return;
                el.setAttribute(a.name, a.value.replace(/\{(\w+)\}/g, function (m, k) { return k === "n" ? n : (data[k] == null ? "" : data[k]); }));
            });
            if (el.hasAttribute("data-vl-if") && !data[el.getAttribute("data-vl-if")]) { el.remove(); return; }
            if (el.hasAttribute("data-vl-f")) el.textContent = data[el.getAttribute("data-vl-f")] == null ? "" : data[el.getAttribute("data-vl-f")];
            if (el.hasAttribute("data-vl-h")) el.innerHTML = data[el.getAttribute("data-vl-h")] == null ? "" : data[el.getAttribute("data-vl-h")];
        });
        return frag;
    }

    function draw_entry(form, data) {
        const names = (form.getAttribute("data-vl-template") || "").split(",").map(function (v) { return v.trim(); });
        if (!names[0]) return;
        const append = form.getAttribute("data-vl-position") === "append", after = form.getAttribute("data-vl-after"), max = parseInt(form.getAttribute("data-vl-max"), 10) || 0;
        let n = 0;
        const targets = [];
        (form.getAttribute("data-vl-into") || "").split(",").forEach(function (sel) { if (sel.trim()) document.querySelectorAll(sel.trim()).forEach(function (el) { targets.push(el); }); });
        targets.forEach(function (box) {
            const tpl = document.querySelector(names[n] || names[0]);
            if (!tpl) { n++; return; }
            const frag = fill(tpl, data, n === 0 ? "" : String(n + 1));
            const anchor = after ? box.querySelector(after) : null;
            if (box.style.display === "none") box.style.display = "";
            if (anchor) anchor.after(frag); else if (append) box.appendChild(frag); else box.insertBefore(frag, box.firstChild);
            if (max) while (box.children.length > max) box.removeChild(append ? box.firstElementChild : box.lastElementChild);
            n++;
        });
        (form.getAttribute("data-vl-remove") ? document.querySelectorAll(form.getAttribute("data-vl-remove")) : []).forEach(function (el) { el.remove(); });
        if (form.getAttribute("data-vl-count") && data.count != null) document.querySelectorAll(form.getAttribute("data-vl-count")).forEach(function (el) { el.textContent = Number(data.count).toLocaleString("en-US"); });
    }

    function submit(form) {
        const url = FORMS[form.getAttribute("data-vl-form")];
        if (!url) { alert("Something went wrong"); return; }
        if (form.__busy) return;
        form.__busy = true;
        const buttons = form.querySelectorAll("button, input[type=submit], input[type=button]");
        buttons.forEach(function (b) { b.disabled = true; });
        const body = new URLSearchParams(), plain = form.tagName !== "FORM";
        if (!plain) new FormData(form).forEach(function (v, k) { if (typeof v === "string" && k !== "cst") body.append(k, v); });
        else {
            if (form.name) body.append(form.name, form.value);
            if (form.hasAttribute("data-vl-value")) body.append("value", form.getAttribute("data-vl-value"));
            form.querySelectorAll("input[name], select[name], textarea[name]").forEach(function (f) {
                if (f.name !== "cst" && !((f.type === "checkbox" || f.type === "radio") && !f.checked)) body.append(f.name, f.value);
            });
        }
        const note = form.getAttribute("data-vl-note") ? document.querySelector(form.getAttribute("data-vl-note")) : null;
        function say(text, ok) {
            if (!note) { if (!ok) alert(text || "Something went wrong"); return; }
            note.textContent = text || "";
            note.className = ok ? "vl-ok" : "vl-err";
            clearTimeout(note.__t);
            if (ok) note.__t = setTimeout(function () { note.textContent = ""; }, 3500);
        }
        fetch(url, {method: "POST", credentials: "same-origin", headers: {"X-Requested-With": "vl", "Content-Type": "application/x-www-form-urlencoded"}, body: body.toString()})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d && d.status == 1) {
                    if (!plain) form.reset(); else form.querySelectorAll("input[type=text], input:not([type])").forEach(function (f) { f.value = ""; });
                    if (d.data) draw_entry(form, d.data);
                    if (form.getAttribute("data-vl-delete")) document.querySelectorAll(form.getAttribute("data-vl-delete")).forEach(function (el) { el.remove(); });
                    if (form.hasAttribute("data-vl-reload")) { location.reload(); return; }
                    say(d.message, true);
                    form.dispatchEvent(new CustomEvent("vl:done", {bubbles: true, detail: d.data || {}}));
                } else say((d && d.message) || "Something went wrong", false);
            })
            .catch(function () { say("Something went wrong", false); })
            .then(function () { form.__busy = false; buttons.forEach(function (b) { b.disabled = false; }); form.dispatchEvent(new CustomEvent("vl:idle", {bubbles: true})); });
    }

    /* elements other than <form> */
    document.addEventListener("click", function (e) {
        const send = e.target.closest ? e.target.closest("[data-vl-send]") : null;
        const host = send ? send.closest("[data-vl-form]") : null;
        if (!host || host.tagName === "FORM") return;
        e.preventDefault();
        submit(host);
    });
    document.addEventListener("keydown", function (e) {
        if (e.key !== "Enter" || !e.target.closest) return;
        const host = e.target.closest("[data-vl-form]");
        if (!host || host.tagName === "FORM" || e.target.tagName === "TEXTAREA" || e.target.tagName === "BUTTON") return;
        e.preventDefault();
        submit(host);
    });
    document.addEventListener("change", function (e) {
        const host = e.target.matches && e.target.matches("[data-vl-form][data-vl-auto]") ? e.target : null;
        if (host) submit(host);
    });

    document.addEventListener("submit", function (e) {
        const form = e.target;
        if (!form.matches || !form.matches("form[data-vl-form]") || e.defaultPrevented) return;
        e.preventDefault();
        submit(form);
    });

    window.vl = {scope: scope, scan: scan, actions: ACTIONS, forms: FORMS};
    function start() {
        scan();
        inbox();
        new MutationObserver(function (list) {
            /* only inserted elements can carry new directives */
            if (list.some(function (m) { return Array.prototype.some.call(m.addedNodes, function (n) { return n.nodeType === 1; }); })) scan();
        }).observe(document.body, {childList: true, subtree: true});
    }
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start); else start();
})();
