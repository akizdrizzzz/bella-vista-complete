/* Staff Portal: slide-over menu, modals, auto-submit selects, walk-in total, confirm prompts */
(function () {
  var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var side = $("#aSide"), scrim = $("#aScrim"), burger = $("#aBurger");
  function menu(open) { side.classList.toggle("on", open); scrim.classList.toggle("on", open); side.setAttribute("aria-hidden", open ? "false" : "true"); burger.setAttribute("aria-expanded", open ? "true" : "false"); document.body.style.overflow = open ? "hidden" : ""; }
  burger.addEventListener("click", function () { menu(true); });
  $("#aClose").addEventListener("click", function () { menu(false); });
  scrim.addEventListener("click", function () { menu(false); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape") { menu(false); } });

  // live notifications: the bell, the Messages menu item and a small pop-up update by themselves when a guest writes
  var bell = $("#aBell");
  if (bell) {
    var known = parseInt(bell.getAttribute("data-n") || "0", 10), lastSeen = parseInt(bell.getAttribute("data-last") || "0", 10), baseTitle = document.title;
    var setBadges = function (n) {
      $$("[data-msg-badge]").forEach(function (b) { b.textContent = n; b.hidden = !n; });
      bell.setAttribute("aria-label", n ? n + " chat" + (n === 1 ? "" : "s") + " waiting for a reply" : "Messages");
      document.title = (n ? "(" + n + ") " : "") + baseTitle.replace(/^\(\d+\)\s*/, "");
    };
    setBadges(known);
    var popup = function (l) {
      var old = $(".ntoast"); if (old) { old.remove(); }
      var a = document.createElement("a"); a.className = "ntoast"; a.href = "/admin/messages.php?t=" + l.id;
      a.innerHTML = "<div><b>New message from " + String(l.name || "a guest").replace(/[<>&]/g, "") + "</b><span>" + String(l.body || "").replace(/[<>&]/g, "") + "</span></div><button type=\"button\" class=\"x\" aria-label=\"Dismiss\">×</button>";
      a.querySelector(".x").addEventListener("click", function (e) { e.preventDefault(); e.stopPropagation(); a.remove(); });
      document.body.appendChild(a); setTimeout(function () { if (a.parentNode) { a.remove(); } }, 9000);
    };
    var poll = function () {
      if (document.hidden) { return; }
      fetch("/admin/notifications.php", { credentials: "same-origin", cache: "no-store" }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d || !d.ok) { return; }
        setBadges(d.messages);
        var rb = $(".aside nav a[href$='reviews.php'] .nb"); if (rb) { rb.textContent = d.reviews; rb.hidden = !d.reviews; }
        var onMsgs = /messages\.php/.test(location.pathname);
        if (d.latest && d.latest.mid > lastSeen) { if (!onMsgs) { popup(d.latest); bell.classList.remove("ring"); void bell.offsetWidth; bell.classList.add("ring"); } lastSeen = d.latest.mid; }
        known = d.messages;
      }).catch(function () {});
    };
    setInterval(poll, 12000); document.addEventListener("visibilitychange", function () { if (!document.hidden) { poll(); } });
  }

  // modals: <button data-open="id"> opens <dialog id>; [data-close] closes it; backdrop click closes it
  document.addEventListener("click", function (e) {
    var o = e.target.closest("[data-open]");
    if (o) { var d = document.getElementById(o.getAttribute("data-open")); if (d && d.showModal) { d.showModal(); } return; }
    if (e.target.closest("[data-close]")) { var m = e.target.closest("dialog"); if (m) { m.close(); } if (m && m.hasAttribute("data-back")) { location.href = m.getAttribute("data-back"); } return; }
    if (e.target.tagName === "DIALOG") { e.target.close(); if (e.target.hasAttribute("data-back")) { location.href = e.target.getAttribute("data-back"); } }
    var p = e.target.closest("[data-print]"); if (p) { window.print(); }
  });
  // drawer footer: [data-reveal="id"] shows a hidden confirmation card (and hides the trigger); [data-hide="id"] puts it back
  document.addEventListener("click", function (e) {
    var r = e.target.closest("[data-reveal]");
    if (r) { var b = document.getElementById(r.getAttribute("data-reveal")); if (b) { b.hidden = false; r.hidden = true; var i = b.querySelector("input[type=text]"); if (i) { i.focus(); } } return; }
    var h = e.target.closest("[data-hide]");
    if (h) { var c = document.getElementById(h.getAttribute("data-hide")); if (c) { c.hidden = true; var t = document.querySelector("[data-reveal=\"" + c.id + "\"]"); if (t) { t.hidden = false; } } }
  });
  // add-a-charge: choosing the smoking fine fills in the 2,000 peso fine
  document.addEventListener("change", function (e) {
    var s = e.target.closest("[data-chargetype]"); if (!s) { return; }
    var a = s.closest("form").querySelector("[data-chargeamt]"); if (a) { var amt = s.options[s.selectedIndex].getAttribute("data-amt") || ""; a.value = amt; if (amt === "") { a.focus(); } }
  });
  $$("dialog[data-autoopen]").forEach(function (d) { if (d.showModal) { d.showModal(); } });
  $$("dialog[data-back]").forEach(function (d) { d.addEventListener("cancel", function () { location.href = d.getAttribute("data-back"); }); });

  // selects/toggles that save immediately
  $$("[data-autosubmit]").forEach(function (el) { el.addEventListener("change", function () { el.form.submit(); }); });
  // confirm before destructive actions
  $$("form[data-confirm]").forEach(function (f) { f.addEventListener("submit", function (e) { if (!confirm(f.getAttribute("data-confirm"))) { e.preventDefault(); } }); });

  // walk-in / new event: live total = (rate + extra fee x extra guests) x nights
  $$("form[data-calc]").forEach(function (f) {
    var types = JSON.parse(f.getAttribute("data-calc") || "{}");
    var out = $("[data-total]", f);
    function peso(n) { return "₱" + Math.round(n).toLocaleString("en-US"); }
    function calc() {
      var tsel = $("[name=room_type_id]", f), t = types[tsel ? tsel.value : "event"]; if (!t || !out) { return; }
      var a = $("[name=check_in]", f).value, bEl = $("[name=check_out]", f), b = bEl ? bEl.value : "", g = +($("[name=guests]", f).value || 1);
      var nights = 1; if (bEl) { nights = Math.round((new Date(b) - new Date(a)) / 86400000); }
      var gl = $("[data-gmax]", f); if (gl) { gl.textContent = "(max " + t.max + ")"; }
      var gi = $("[name=guests]", f); gi.max = t.max;
      if (!(nights >= 1)) { out.textContent = "Choose a check-out date after check-in."; return; }
      var extra = Math.max(0, g - t.base);
      out.textContent = "Total: " + peso((t.rate + t.extra * extra) * nights) + " for " + nights + " night" + (nights > 1 ? "s" : "");
    }
    f.addEventListener("input", calc); f.addEventListener("change", calc); calc();
  });
  // keep check-out after check-in in the walk-in form
  $$("form[data-calc] [name=check_in]").forEach(function (a) {
    a.addEventListener("change", function () {
      var b = $("[name=check_out]", a.form); if (b && a.value && (!b.value || b.value <= a.value)) { var d = new Date(a.value); d.setDate(d.getDate() + 1); b.value = d.toISOString().slice(0, 10); }
    });
  });
  // report presets
  $$("[data-preset]").forEach(function (b) { b.addEventListener("click", function () { var f = b.form; $("[name=from]", f).value = b.getAttribute("data-from"); $("[name=to]", f).value = b.getAttribute("data-to"); f.submit(); }); });

  /* ---------- slide-over detail drawer (right side) ----------
     Any element with data-drawer="url" (table row, card, button, link) loads that fragment and slides the panel open.
     X button, backdrop click or Esc closes it and you are back on the table — no page change. */
  var dr = $("#aDrawer"), dsc = $("#dScrim"), chatTimer = null, listTimer = null;
  function dShow() { dr.classList.add("on"); dsc.classList.add("on"); dr.setAttribute("aria-hidden", "false"); document.body.classList.add("dlock"); }
  function dHide() {
    dr.classList.remove("on"); dsc.classList.remove("on"); dr.setAttribute("aria-hidden", "true"); document.body.classList.remove("dlock"); clearInterval(chatTimer);
    var u = new URL(location.href); if (u.searchParams.has("view") || u.searchParams.has("t")) { u.searchParams.delete("view"); u.searchParams.delete("t"); history.replaceState(null, "", u.pathname + u.search); }
    $$("#threadList .th.on").forEach(function (x) { x.classList.remove("on"); });
  }
  function dLoad(url, tid) {
    dr.innerHTML = '<div class="adh"><div><small class="adk">LOADING</small><h3>…</h3></div><button type="button" class="adx" data-dclose aria-label="Close"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button></div><div class="adb"><p class="muted">Loading…</p></div>';
    dShow();
    return fetch(url, { credentials: "same-origin", headers: { "X-Requested-With": "fetch" } }).then(function (r) { if (r.status === 401 || r.redirected) { location.href = "/admin/login.php"; throw 0; } return r.text(); }).then(function (h) { dr.innerHTML = h; dInit(); }).catch(function () { });
  }
  document.addEventListener("click", function (e) {
    if (e.target.closest("[data-dclose]")) { dHide(); return; }
    if (e.target === dsc) { dHide(); return; }
    var t = e.target.closest("[data-drawer]"); if (!t) { return; }
    var inner = e.target.closest("a,button,select,input,textarea,label,form");
    if (inner && inner !== t && t.contains(inner)) { return; }     // let real controls inside a row work normally
    e.preventDefault();
    $$("#threadList .th.on").forEach(function (x) { x.classList.remove("on"); }); if (t.classList.contains("th")) { t.classList.add("on"); }
    dLoad(t.getAttribute("data-drawer"));
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && dr.classList.contains("on") && !$("dialog[open]")) { dHide(); }
    if ((e.key === "Enter" || e.key === " ") && e.target.matches && e.target.matches("[data-drawer][tabindex]")) { e.preventDefault(); e.target.click(); }
  });
  // opened by a form post / direct link (?view=…): slide it in on load
  if (dr.hasAttribute("data-preload")) { requestAnimationFrame(function () { requestAnimationFrame(function () { dShow(); dInit(); }); }); }

  /* ---------- live chat inside the drawer ---------- */
  function dInit() {
    clearInterval(chatTimer);
    var box = $("#chatMsgs", dr); if (!box) { return; }
    var tid = box.getAttribute("data-thread"), last = +box.getAttribute("data-last") || 0;
    function bottom() { box.scrollTop = box.scrollHeight; } bottom();
    function addHtml(id, html) { if (box.querySelector('[data-id="' + id + '"]')) { return; } var emp = $("p.muted", box); if (emp) { emp.remove(); } box.insertAdjacentHTML("beforeend", html); last = Math.max(last, id); bottom(); }
    function poll() {
      fetch("/admin/messages.php?api=poll&t=" + tid + "&after=" + last, { credentials: "same-origin", cache: "no-store" }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok) { return; }
        res.messages.forEach(function (m) { addHtml(m.id, m.html); });
        var closed = !$("#chatReply", dr);   // drawer was drawn as closed/open
        if ((res.status === "closed") !== closed) { dLoad("/admin/messages.php?api=drawer&t=" + tid); }
      }).catch(function () { });
    }
    chatTimer = setInterval(function () { if (!document.hidden) { poll(); } }, 3000);
    var rf = $("#chatReply", dr);
    if (rf) {
      var inp = rf.elements.body; inp.focus();
      rf.addEventListener("submit", function (e) {
        e.preventDefault(); if (!inp.value.trim()) { return; }
        var fd = new FormData(rf); inp.disabled = true;
        fetch("/admin/messages.php?api=reply", { method: "POST", body: fd, credentials: "same-origin" }).then(function (r) { return r.json(); }).then(function (res) {
          if (res.ok) { addHtml(res.id, res.html); inp.value = ""; } else { alert(res.error || "Could not send."); }
        }).catch(function () { alert("Network problem. Please try again."); }).then(function () { inp.disabled = false; inp.focus(); });
      });
    }
    var sf = $("form[data-chat-status]", dr);
    if (sf) { sf.addEventListener("submit", function (e) {
      e.preventDefault();
      fetch("/admin/messages.php?api=status", { method: "POST", body: new FormData(sf), credentials: "same-origin" }).then(function (r) { return r.json(); }).then(function () { dLoad("/admin/messages.php?api=drawer&t=" + tid); refreshList(true); });
    }); }
  }

  /* ---------- message list: refresh every few seconds so new guest chats show up on their own ---------- */
  var tl = $("#threadList");
  function refreshList(force) {
    if (!tl) { return; }
    var cur = $("#chatMsgs", dr), t = cur && dr.classList.contains("on") ? cur.getAttribute("data-thread") : "";
    fetch("/admin/messages.php?api=list&tab=" + encodeURIComponent(tl.getAttribute("data-tab")) + "&t=" + t, { credentials: "same-origin", cache: "no-store" }).then(function (r) { return r.json(); }).then(function (res) {
      var dot = $("#liveDot"); if (dot) { dot.classList.remove("off"); }
      if (res.ok && (force || res.sig !== tl.getAttribute("data-sig"))) { tl.innerHTML = res.html; tl.setAttribute("data-sig", res.sig); }
    }).catch(function () { var dot = $("#liveDot"); if (dot) { dot.classList.add("off"); } });
  }
  if (tl) { listTimer = setInterval(function () { if (!document.hidden) { refreshList(false); } }, 5000); }
})();

/* ---------- toasts (flash messages) + "Sending…" state on buttons that send email ---------- */
(function () {
  function hide(t) { t.classList.add("out"); setTimeout(function () { if (t.parentNode) { t.parentNode.removeChild(t); } }, 320); }
  document.querySelectorAll(".flash.toast").forEach(function (t) {
    var ok = t.classList.contains("okk"), timer = setTimeout(function () { hide(t); }, ok ? 6000 : 12000);
    var x = t.querySelector(".tx"); if (x) { x.addEventListener("click", function () { clearTimeout(timer); hide(t); }); }
  });
  document.addEventListener("submit", function (e) {
    var f = e.target; if (!f.closest || !f.closest("#aDrawer")) { return; }
    setTimeout(function () {
      if (e.defaultPrevented) { return; }
      var b = f.querySelector("button:not([type=button])"); if (!b) { return; }
      b.classList.add("busy"); if (f.hasAttribute("data-sending")) { b.lastChild.textContent = " Sending…"; }
    }, 0);
  });
})();

/* ---------- Email guest: preview window + real sending (Gmail) ---------- */
(function () {
  var dlg = document.getElementById("mailDlg"); if (!dlg) { return; }
  var $ = function (s) { return dlg.querySelector(s); };
  var cur = null, dirty = false, busy = false, timer = null;

  /* toast usable from anywhere */
  window.bvToast = function (msg, ok) {
    var t = document.createElement("div"); t.className = "flash toast " + (ok ? "okk" : "bad"); t.setAttribute("role", "status");
    var s = document.createElement("span"); s.textContent = msg; var x = document.createElement("button"); x.type = "button"; x.className = "tx"; x.setAttribute("aria-label", "Dismiss"); x.textContent = "×";
    t.appendChild(s); t.appendChild(x); document.body.appendChild(t);
    try { t.setAttribute("popover", "manual"); t.showPopover(); } catch (e) { /* older browsers: z-index is enough */ }
    function hide() { t.classList.add("out"); setTimeout(function () { if (t.parentNode) { t.parentNode.removeChild(t); } }, 320); }
    var tm = setTimeout(hide, ok ? 6000 : 14000); x.addEventListener("click", function () { clearTimeout(tm); hide(); });
  };
  function csrf() { var i = dlg.querySelector('input[name="csrf"]'); return i ? i.value : ""; }
  function result(kind, title, detail) {   // kind: okk | bad | warn | "" (hide)
    var r = $("#mpResult"); if (!kind) { r.hidden = true; r.innerHTML = ""; return; }
    r.className = "mp-result " + kind; r.hidden = false; r.innerHTML = "";
    var b = document.createElement("b"); b.textContent = (kind === "okk" ? "✓ " : kind === "bad" ? "✕ " : "! ") + title; r.appendChild(b);
    if (detail) { if (kind === "bad") { var p = document.createElement("pre"); p.textContent = detail; r.appendChild(p); } else { var d = document.createElement("div"); d.textContent = detail; r.appendChild(d); } }
  }
  var origTo = "";
  function sendLabel(t) { $("#mpSend span").textContent = t; }
  var toDirty = false;   // the staff typed a different address: keep it when the preview reloads (e.g. after adding a note)
  function fill(m, keepSubject, force) {
    if (force) { toDirty = false; }
    $("#mpToName").textContent = m.to_name || "";
    if (!toDirty) { $("#mpTo").value = m.to; origTo = m.to; $("#mpSaveRow").hidden = true; }
    if (!keepSubject || !dirty) { $("#mpSubject").value = m.subject; }
    var st = $("#mpStatus"); st.innerHTML = ""; var bd = document.createElement("span"); bd.className = "bdg " + (m.tone || "gray"); bd.textContent = m.status; st.appendChild(bd);
    $("#mpFrame").srcdoc = m.html;
  }
  function open(type, id, report) {
    cur = { type: type, id: id }; dirty = false; toDirty = false; busy = false; result("");
    $("#mpNote").value = ""; $("#mpSend").disabled = false; $("#mpFrame").srcdoc = "<p style='font:14px Arial;padding:20px;color:#6f7a70'>Loading preview…</p>";
    $("#mpTo").value = ""; $("#mpToName").textContent = ""; $("#mpSaveRow").hidden = true; $("#mpStatus").textContent = "…"; $("#mpSubject").value = ""; $("#mpEngine").textContent = "";
    $("#mpTitle").textContent = "Email preview"; $("#mpSub").textContent = ""; sendLabel("Send email");
    if (!dlg.open) { dlg.showModal(); }
    if (report) {
      fill(report.mail, false);
      $("#mpTitle").textContent = report.sent ? "Email sent" : "Email not sent";
      $("#mpSub").textContent = (report.action ? report.action + " " : "") + (report.sent ? "The guest was emailed automatically. This is what was sent." : "The action was saved, but the guest could not be emailed.");
      result(report.sent ? "okk" : "bad", report.sent ? "Delivered to " + report.mail.to : "Email not sent", report.sent ? "" : report.message);
      sendLabel(report.sent ? "Send again" : "Try again"); return;
    }
    load(false);
  }
  function load(keepSubject) {
    fetch("/admin/notify.php?action=preview&type=" + encodeURIComponent(cur.type) + "&id=" + cur.id + "&note=" + encodeURIComponent($("#mpNote").value), { credentials: "same-origin", headers: { "X-Requested-With": "fetch" } })
      .then(function (r) { if (r.redirected) { location.href = "/admin/login.php"; throw 0; } return r.json(); })
      .then(function (res) {
        if (!res.ok) { result("bad", "Cannot build this email", res.error); $("#mpSend").disabled = true; return; }
        fill(res.message, keepSubject); $("#mpEngine").textContent = "";
        if (res.problem) { result("warn", "Gmail is not ready yet", res.problem); }
      }).catch(function (e) { if (e !== 0) { result("bad", "Could not load the preview", "Network problem. Please try again."); } });
  }
  function send() {
    if (busy || !cur) { return; } busy = true; var b = $("#mpSend"); b.disabled = true; sendLabel("Sending…"); result("");
    var fd = new FormData(); fd.append("csrf", csrf()); fd.append("action", "send"); fd.append("type", cur.type); fd.append("id", cur.id); fd.append("subject", $("#mpSubject").value); fd.append("to", $("#mpTo").value.trim()); fd.append("save_email", $("#mpSave").checked ? "1" : "0"); fd.append("note", $("#mpNote").value);
    fetch("/admin/notify.php", { method: "POST", body: fd, credentials: "same-origin", headers: { "X-Requested-With": "fetch" } })
      .then(function (r) { if (r.status === 403) { throw new Error("Your session expired. Refresh the page and try again."); } if (r.redirected) { location.href = "/admin/login.php"; throw 0; } return r.json(); })
      .then(function (res) {
        if (res.mail) { fill(res.mail, true, !!res.sent); }
        if (res.sent) { result("okk", "Email sent", res.message + " It is on its way to the guest's inbox."); sendLabel("Send again"); window.bvToast(res.message, true); }
        else { result("bad", "Email not sent", res.message || "Unknown error."); sendLabel("Try again"); window.bvToast("Email not sent: " + (res.message || "Unknown error."), false); }
      })
      .catch(function (e) { if (e === 0) { return; } var m = (e && e.message) || "Network problem. Please try again."; result("bad", "Email not sent", m); sendLabel("Try again"); window.bvToast("Email not sent: " + m, false); })
      .then(function () { busy = false; b.disabled = false; });
  }
  document.addEventListener("click", function (e) {
    var t = e.target.closest("[data-mail]"); if (!t) { return; }
    var p = t.getAttribute("data-mail").split(":"); open(p[0], parseInt(p[1], 10));
  });
  $("#mpSend").addEventListener("click", send);
  $("#mpSubject").addEventListener("input", function () { dirty = true; });
  $("#mpTo").addEventListener("input", function () { toDirty = true; $("#mpSaveRow").hidden = $("#mpTo").value.trim().toLowerCase() === (origTo || "").toLowerCase(); });
  $("#mpNote").addEventListener("input", function () { clearTimeout(timer); timer = setTimeout(function () { if (cur) { load(true); } }, 500); });
  if (window.BVA_REPORT) { var r = window.BVA_REPORT; window.BVA_REPORT = null; open(r.type, r.id, r); }
})();


/* ---------- forms marked data-allreq: the submit button stays off until every field is filled in ---------- */
(function () {
  function fields(f) {
    return Array.prototype.slice.call(f.querySelectorAll("input[name], select[name], textarea[name]")).filter(function (i) {
      if (i.type === "hidden" || i.type === "submit" || i.type === "button" || i.hasAttribute("data-optional")) { return false; }
      if (i.hasAttribute("data-reqif")) { var c = i.getAttribute("data-reqif").split("="), src = f.elements[c[0]]; return !!src && src.value === c[1]; }
      return i.required;
    });
  }
  function ready(f) {
    var ok = fields(f).every(function (i) { return String(i.value).trim() !== "" && i.checkValidity(); });
    var inn = f.elements.check_in, out = f.elements.check_out;   // walk-in: check-out must be after check-in
    if (ok && inn && out && out.value <= inn.value) { ok = false; }
    return ok;
  }
  function wire(f) {
    var b = f.querySelector("button:not([type]), button[type=submit]"); if (!b) { return; }
    var hint = document.createElement("p"); hint.className = "reqhint muted"; hint.textContent = "Fill in all the fields above to continue."; b.parentNode.insertBefore(hint, b);
    function sync() { var ok = ready(f); b.disabled = !ok; hint.hidden = ok; f.querySelectorAll("[data-reqif]").forEach(function (i) { i.required = fields(f).indexOf(i) > -1; }); }
    f.addEventListener("input", sync); f.addEventListener("change", sync); sync();
    f.addEventListener("submit", function (e) { if (!ready(f)) { e.preventDefault(); sync(); } });
  }
  document.querySelectorAll("form[data-allreq]").forEach(wire);
})();
