/* Bella Vista — front-end behaviour. Plain JavaScript, no libraries. */
(function () {
  "use strict";
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var BV = window.BV || { faq: {}, csrf: "", nights: 1 };
  var peso = function (n) { return "₱" + Math.round(n).toLocaleString("en-PH"); };
  var imgUrl = function (f) { f = String(f); return f.indexOf("u_") === 0 ? "/media.php?f=" + encodeURIComponent(f) : "/assets/images/" + f; };
  var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); };

  /* ---------- toast ---------- */
  var toastEl = $("#toast"), toastT;
  function toast(msg, isErr) {
    if (!toastEl) { return; }
    toastEl.innerHTML = msg; toastEl.className = "toast on" + (isErr ? " err" : "");
    clearTimeout(toastT); toastT = setTimeout(function () { toastEl.className = "toast"; }, 3600);
  }
  window.bvToast = toast;

  /* ---------- mobile menu ---------- */
  var burger = $("#burger");
  if (burger) { burger.addEventListener("click", function () { var o = $("#mnav").classList.toggle("open"); burger.setAttribute("aria-expanded", o); }); }

  /* ---------- cart API + drawer ---------- */
  function api(action, data) {
    var fd = new FormData(); fd.append("action", action); fd.append("csrf", BV.csrf);
    Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
    return fetch("/api/cart.php", { method: "POST", body: fd, credentials: "same-origin" }).then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, error: "Network problem. Please try again." }; });
  }
  function paint(res) {
    if (res.html === undefined) { return; }
    $("#cartBody").innerHTML = res.html; $("#cartFoot").innerHTML = res.foot;
    $("#cartCount").textContent = res.count; $("#cartTotal").textContent = res.totalText;
    if (res.cap) { BV.cap = res.cap; BV.capNote = res.capNote; }
    var pill = $("#cartBtn"); pill.classList.remove("bump"); void pill.offsetWidth; pill.classList.add("bump");
  }
  var drawer = $("#cartDrawer"), scrim = $("#scrim"), lastFocus = null;
  function openCart() {
    if (!drawer) { return; }
    lastFocus = document.activeElement; drawer.classList.add("on"); scrim.classList.add("on"); drawer.setAttribute("aria-hidden", "false");
    document.body.style.overflow = "hidden"; setTimeout(function () { $("#cartClose").focus(); }, 300);
    fetch("/api/cart.php?action=state", { credentials: "same-origin" }).then(function (r) { return r.json(); }).then(paint);
  }
  function closeCart() {
    if (!drawer) { return; }
    drawer.classList.remove("on"); scrim.classList.remove("on"); drawer.setAttribute("aria-hidden", "true"); document.body.style.overflow = "";
    if (lastFocus) { lastFocus.focus(); }
  }
  window.bvOpenCart = openCart;
  if (drawer) {
    $("#cartBtn").addEventListener("click", openCart); $("#cartClose").addEventListener("click", closeCart); scrim.addEventListener("click", closeCart);
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") { closeCart(); } });
    drawer.addEventListener("click", function (e) {
      var rm = e.target.closest("[data-remove]"), q = e.target.closest("[data-qty]");
      if (rm) { api("remove", { uid: rm.dataset.remove }).then(paint); }
      if (q) { api("qty", { uid: q.dataset.qty, qty: q.dataset.to }).then(paint); }
    });
    if (location.hash === "#cart") { openCart(); }
  }
  /* adds something and gives feedback; callback gets the response */
  function addToCart(action, data, okMsg, done) {
    return api(action, data).then(function (res) {
      if (res.ok) { paint(res); toast(okMsg + " <b>Added to cart</b>"); } else { toast(esc(res.error || "Something went wrong."), true); }
      if (done) { done(res); }
      return res;
    });
  }

  /* ---------- generic number stepper ---------- */
  document.addEventListener("click", function (e) {
    var b = e.target.closest(".stepper [data-d]"); if (!b) { return; }
    var inp = $("input", b.parentNode), min = +inp.min || 0, max = +inp.max || 999;
    inp.value = Math.max(min, Math.min(max, (+inp.value || 0) + (+b.dataset.d)));
    inp.dispatchEvent(new Event("input", { bubbles: true }));
  });
  /* dialogs: close on backdrop click */
  $$("dialog").forEach(function (d) { d.addEventListener("click", function (e) { if (e.target === d) { d.close(); } }); });
  $$("[data-close]").forEach(function (b) { b.addEventListener("click", function () { b.closest("dialog").close(); }); });

  /* ---------- gallery lightbox ---------- */
  var lb = $("#lightbox");
  if (lb) {
    $$(".bento figure, .masonry figure, .gl-track figure, .occ figure, .vmosaic figure").forEach(function (f) { f.addEventListener("click", function () { $("img", lb).src = $("img", f).src; $("p", lb).textContent = $("figcaption", f).textContent; lb.classList.add("on"); }); });
    lb.addEventListener("click", function () { lb.classList.remove("on"); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") { lb.classList.remove("on"); } });
  }

  /* ---------- rooms: details modal ---------- */
  var rd = $("#roomDialog");
  if (rd) {
    var R = null, slide = 0, unitId = 0, unitName = "";
    var today = new Date().toISOString().slice(0, 10);
    var rIn = $("#rIn"), rOut = $("#rOut"), rG = $("#rGuests");
    rIn.min = today;
    /* which unit (Room A / Room B ...) the photo at position i belongs to; photos are stored unit after unit */
    function unitAt(i) {
      var n = 0; for (var k = 0; k < R.units.length; k++) { var f = R.unitImages && R.unitImages[R.units[k].name]; if (!f || !f.length) { continue; } n += f.length; if (i < n) { return R.units[k].name; } }
      return "";
    }
    function showSlide(follow) {
      var im = $("#rImg"); im.classList.add("swap");
      setTimeout(function () { im.src = imgUrl(R.images[slide]); im.alt = R.name + " photo " + (slide + 1); im.classList.remove("swap"); }, 130);
      $("#rCount").textContent = (slide + 1) + "/" + R.images.length;
      $("#rDots").innerHTML = R.images.map(function (x, i) { return "<i" + (i === slide ? ' class="on"' : "") + "></i>"; }).join("");
      if (follow) {   /* sliding into another room's photos moves the highlighted box (and the selected unit) with it */
        var own = unitAt(slide), ub = own ? $('#rUnits button[data-name="' + own + '"]') : null;
        if (ub && !ub.disabled && !ub.classList.contains("on")) { $$("#rUnits button").forEach(function (x) { x.classList.remove("on"); }); ub.classList.add("on"); unitId = +ub.dataset.id; unitName = ub.dataset.name; updatePrice(); }
      }
    }
    function unitStart(name) { var f = R.unitImages && R.unitImages[name]; if (!f || !f.length) { return -1; } return R.images.indexOf(f[0]); }
    function nights() { var a = new Date(rIn.value), b = new Date(rOut.value); var n = Math.round((b - a) / 864e5); return n > 0 ? n : 0; }
    function updatePrice() {
      var n = nights(), g = +rG.value, extra = Math.max(0, g - R.base);
      $("#rPrice").textContent = n ? peso((R.rate + R.fee * extra) * n) + " · " + n + " night" + (n > 1 ? "s" : "") : "Select your dates";
      $("#rExtraNote").style.display = extra ? "block" : "none";
      $("#rExtraNote").textContent = extra ? extra + " extra guest" + (extra > 1 ? "s" : "") + " × " + peso(R.fee) + " per night included." : "";
      var btn = $("#rAdd"); btn.textContent = unitName ? "Add to cart · " + unitName : "Select a unit"; btn.disabled = !unitName;
    }
    function checkAvail() {
      if (!rIn.value || !rOut.value || nights() < 1) { $$("#rUnits button").forEach(function (b) { b.disabled = false; }); return; }
      fetch("/api/cart.php?action=availability&type_id=" + R.id + "&check_in=" + rIn.value + "&check_out=" + rOut.value, { credentials: "same-origin" }).then(function (r) { return r.json(); }).then(function (d) {
        $$("#rUnits button").forEach(function (b) { var free = d.free.indexOf(+b.dataset.id) > -1; b.disabled = !free; if (!free && +b.dataset.id === unitId) { unitId = 0; unitName = ""; b.classList.remove("on"); } });
        var allBusy = $$("#rUnits button").every(function (b) { return b.disabled; });
        $("#rErr").style.display = allBusy ? "block" : "none"; $("#rErr").textContent = allBusy ? "Sorry, every unit is booked for those dates. Try other dates." : "";
        updatePrice();
      });
    }
    $$(".detail").forEach(function (btn) {
      btn.addEventListener("click", function () {
        R = JSON.parse(btn.dataset.room); slide = 0; unitId = 0; unitName = ""; showSlide();
        $("#rName").textContent = R.name; $("#rDesc").textContent = R.full || R.desc;
        $("#rFeat").innerHTML = (R.features || []).map(function (t) { return "<li>" + esc(t) + "</li>"; }).join(""); $("#rFeat").style.display = (R.features && R.features.length) ? "" : "none";
        $("#rEyebrow").textContent = R.capLabel || (R.max > R.base ? R.base + "–" + R.max + " guests" : "Up to " + R.max + " guests");
        $("#rChips").innerHTML = "<div><small>Covers</small><b>" + R.base + " guests</b></div><div><small>Maximum</small><b>" + R.max + " guests</b></div><div><small>Extra person</small><b>" + (R.fee ? peso(R.fee) : "No fee") + "</b></div>";
        $("#rNight").innerHTML = peso(R.rate) + "<span> /night</span>";
        $("#rUnits").innerHTML = R.units.map(function (u) { var uf = R.unitImages && R.unitImages[u.name] ? R.unitImages[u.name][0] : R.images[0]; return '<button type="button" data-id="' + u.id + '" data-name="' + esc(u.name) + '"><img src="' + esc(imgUrl(uf)) + '" alt=""><b>' + esc(u.name) + "</b><small>" + esc(R.name.replace(/ Room$/, "") + " " + u.name.replace(/^Room /, "")) + "</small></button>"; }).join("");
        rG.max = R.max; rG.value = Math.min(R.base, R.max); $("#rErr").style.display = "none";
        if (btn.dataset.pick) { var pre = $('#rUnits button[data-name="' + btn.dataset.pick + '"]'); if (pre) { pre.click(); } }
        updatePrice(); rd.showModal();
      });
    });
    $("#rPrev").addEventListener("click", function () { slide = (slide + R.images.length - 1) % R.images.length; showSlide(true); });
    $("#rNext").addEventListener("click", function () { slide = (slide + 1) % R.images.length; showSlide(true); });
    $("#rUnits").addEventListener("click", function (e) {
      var b = e.target.closest("button"); if (!b || b.disabled) { return; }
      $$("#rUnits button").forEach(function (x) { x.classList.remove("on"); }); b.classList.add("on"); unitId = +b.dataset.id; unitName = b.dataset.name; var st = unitStart(unitName); if (st > -1) { slide = st; showSlide(); } updatePrice();
    });
    rIn.addEventListener("change", function () { var n = new Date(rIn.value); n.setDate(n.getDate() + 1); rOut.min = n.toISOString().slice(0, 10); if (rOut.value && rOut.value <= rIn.value) { rOut.value = ""; } updatePrice(); checkAvail(); });
    rOut.addEventListener("change", function () { updatePrice(); checkAvail(); }); rG.addEventListener("input", updatePrice);
    $("#rAdd").addEventListener("click", function () {
      var err = $("#rErr"); err.style.display = "none";
      if (!rIn.value || !rOut.value || nights() < 1) { err.textContent = "Please choose your check-in and check-out dates."; err.style.display = "block"; return; }
      if (!unitId) { err.textContent = "Please choose a room unit."; err.style.display = "block"; return; }
      addToCart("add_room", { type_id: R.id, room_id: unitId, check_in: rIn.value, check_out: rOut.value, guests: rG.value }, esc(R.name) + " · " + esc(unitName) + ".", function (res) {
        if (res.ok) { rd.close(); setTimeout(openCart, 150); } else { err.textContent = res.error; err.style.display = "block"; }
      });
    });
  }

  $$(".room").forEach(function (c) { c.addEventListener("click", function (e) { if (e.target.closest("button")) { return; } var d = $(".detail", c); if (d) { d.click(); } }); });
  $$(".tgo").forEach(function (b) { b.addEventListener("click", function () { var f = b.closest(".tform"); var o = f.classList.toggle("open"); b.setAttribute("aria-expanded", o); }); });

  /* ---------- extras: filter + quantity modal ---------- */
  var ed = $("#extraDialog");
  if (ed) {
    $$(".filters button").forEach(function (b) { b.addEventListener("click", function () {
      $$(".filters button").forEach(function (x) { x.classList.remove("on"); }); b.classList.add("on");
      $$(".extra").forEach(function (c) { var show = (b.dataset.cat === "all" || c.dataset.cat === b.dataset.cat); c.parentNode.style.display = show ? "" : "none"; if (show) { c.parentNode.classList.remove("refade"); void c.parentNode.offsetWidth; c.parentNode.classList.add("refade"); } });
    }); });
    var X = null, eq = $("#eQty"), eBox = $("#eQtyBox"), eNote = $("#eCapNote"), eErr = $("#eErr");
    // Per-guest items: limit = what the rooms in the cart hold (3 Standard / 5 Family) unless the item has its own limit (Event Catering = 5).
    function eCap() { return X.rule === "once" ? 1 : (X.own_cap > 0 ? X.own_cap : (BV.cap || 3)); }
    function eSub() { var m = X.rule === "pn" ? (BV.nights || 1) : 1; $("#eSub").textContent = peso(X.price * m * (+eq.value)); }
    $$(".extra").forEach(function (c) { c.addEventListener("click", function () {
      X = JSON.parse(c.dataset.extra); $("#eName").textContent = X.name; $("#eCat").textContent = X.cat || "";
      var m = X.rule === "pn" ? (BV.nights || 1) : 1;
      $("#ePrice").textContent = peso(X.price * m) + " " + ({ person: "per person", pn: "per person" + (m > 1 ? " × " + m + " nights" : " · per night"), once: "· fixed rate, one-time fee" })[X.rule];
      eq.value = 1; eErr.style.display = "none"; eNote.style.color = "";
      if (X.rule === "once") { eBox.style.display = "none"; }   // fixed-rate / per-room items: no stepper at all
      else {
        eBox.style.display = ""; eq.max = eCap();
        eNote.textContent = X.own_cap > 0 ? "Up to " + X.own_cap + " guests per order" : (BV.capNote || ("Up to " + eq.max + " guests for the room in your cart"));
      }
      eSub(); ed.showModal();
    }); c.addEventListener("keydown", function (e) { if (e.key === "Enter" && e.target === c) { c.click(); } }); });
    eq.addEventListener("input", eSub);
    $("#eAdd").addEventListener("click", function () { var q = X.rule === "once" ? 1 : eq.value; addToCart("add_extra", { extra_id: X.id, qty: q }, esc(X.name) + (q > 1 ? " × " + q : "") + ".", function (r) { if (r.ok) { ed.close(); } else if (r.error) { eErr.textContent = r.error; eErr.style.display = "block"; } }); });
  }

  /* ---------- transport requests ---------- */
  $$(".tform").forEach(function (f) {
    var d = $('input[name="date"]', f); d.min = new Date().toISOString().slice(0, 10);
    var tsel = $('select[name="terminal_id"]', f), tfee = $("[data-fee]", f);   // show the fixed rate of the chosen terminal
    if (tsel && tfee) { tsel.addEventListener("change", function () { var o = tsel.options[tsel.selectedIndex]; tfee.textContent = o && o.dataset.price ? o.dataset.price : "Choose a terminal"; }); f.addEventListener("reset", function () { tfee.textContent = "Choose a terminal"; }); }
    f.addEventListener("submit", function (e) {
      e.preventDefault(); var err = $(".merr", f); err.style.display = "none";
      var data = { kind: f.dataset.kind }; $$("input, select", f).forEach(function (i) { if (i.name) { data[i.name] = i.value; } });
      addToCart("add_transport", data, (f.dataset.kind === "arrival" ? "Arrival pickup" : "Departure drop-off") + " request.", function (res) {
        if (res.ok) { f.reset(); $('input[name="pax"]', f).value = 1; setTimeout(openCart, 150); } else { err.textContent = res.error; err.style.display = "block"; }
      });
    });
  });

  /* ---------- shared: payment block (checkout + event reservation) ---------- */
  var ACCTS = window.BV_ACCTS || { GCash: ["0917 123 4567", "Bella Vista Hotel & Events Place", "GCash", ""], Maya: ["0918 765 4321", "Bella Vista Hotel & Events Place", "Maya", ""], Bank: ["0012 3456 7890", "Bella Vista Hotel & Events Place", "BDO Bank Transfer", ""] };
  /* the payment QR: the real image staff uploaded in Settings, otherwise a genuine scannable QR holding the account details */
  function paintQR(el, title, num, name, img) {
    if (!el) { return; }
    if (img) { el.innerHTML = '<img src="' + esc(img) + '" alt="' + esc(title) + ' QR code">'; el.classList.add("real"); return; }
    try { el.innerHTML = window.BVQR ? window.BVQR.svg(title + " | " + num + " | " + name, 4) : ""; } catch (x) { el.innerHTML = ""; }
  }
  function initPayment(form) {
    function plan() { var r = $('input[name="pay_option"]:checked', form); return r ? +r.value : 50; }
    function pay() {
      var grand = +form.dataset.grand || 0, p = plan(), due = Math.round(grand * p) / 100;
      $$("[data-due]", form.closest(".twocol") || document).forEach(function (n) { n.textContent = peso(due); });
      $$("[data-bal]", form.closest(".twocol") || document).forEach(function (n) { n.textContent = peso(grand - due); });
      $$("[data-grandtxt]", form.closest(".twocol") || document).forEach(function (n) { n.textContent = peso(grand); });
      $$("[data-planlabel]", form.closest(".twocol") || document).forEach(function (n) { n.textContent = p === 100 ? "Due now (full payment)" : "Due now (50% downpayment)"; });
      var sb = $("[data-submit]", form.closest(".twocol") || document); if (sb) { sb.textContent = "Submit reservation · " + peso(due); }
      var ag = $("[data-agreedown]", form); if (ag) { ag.textContent = p === 100 ? "I confirm I have paid the full amount shown above and that it is non-refundable if I cancel less than 3 days before check-in." : "I understand the 50% downpayment secures my reservation, is non-refundable if I cancel less than 3 days before check-in, and the balance is paid on arrival."; }
    }
    function method(m) {
      $("#method", form).value = m; var a = ACCTS[m];
      $$("#payTabs button", form).forEach(function (b) { b.classList.toggle("on", b.dataset.m === m); });
      $("#acctBox", form).innerHTML = '<div class="qr" id="qr"></div><dl><dt>' + a[2].toUpperCase() + ' ACCOUNT</dt><dd>' + a[0] + '</dd><dt>ACCOUNT NAME</dt><dd>' + a[1] + '</dd><dt>SEND EXACTLY</dt><dd data-due style="color:#8a5f14;font-size:1.1rem"></dd></dl>';
      paintQR($("#qr", form), a[2], a[0], a[1], a[3]);
      pay();
    }
    $$('input[name="pay_option"]', form).forEach(function (r) { r.addEventListener("change", pay); });
    $$("#payTabs button", form).forEach(function (b) { b.addEventListener("click", function () { method(b.dataset.m); }); });
    var pf = $("#proof", form);
    if (pf) { pf.addEventListener("change", function () {
      var f = pf.files[0], img = $("#preview", form), fe = $("#proofErr", form); fe.textContent = ""; img.style.display = "none";
      if (!f) { return; }
      if (f.size > 3000000) { fe.textContent = "The image must be smaller than 3 MB."; pf.value = ""; return; }
      if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { fe.textContent = "Proof must be a JPG, PNG or WEBP image."; pf.value = ""; return; }
      img.src = URL.createObjectURL(f); img.style.display = "block"; $("#proofName", form).textContent = f.name;
    }); }
    form._pay = pay; method($("#method", form).value || "GCash");
  }
  /* inline validation helpers */
  function setErr(form, name, msg) {
    var box = $('[data-f="' + name + '"]', form); if (!box) { return; }
    var m = $(".ferr", box); box.classList.toggle("has-err", !!msg); if (m) { m.textContent = msg || ""; }
  }
  function clearErrs(form) { $$("[data-f]", form).forEach(function (b) { b.classList.remove("has-err"); var m = $(".ferr", b); if (m) { m.textContent = ""; } }); }
  function localISO(d) { var m = d.getMonth() + 1, day = d.getDate(); return d.getFullYear() + "-" + (m < 10 ? "0" : "") + m + "-" + (day < 10 ? "0" : "") + day; }
  var rules = {
    first_name: function (v) { return v.trim() ? "" : "Please enter your first name."; },
    last_name: function (v) { return v.trim() ? "" : "Please enter your last name."; },
    full_name: function (v) { return v.trim() ? "" : "Please enter your full name."; },
    email: function (v) { return /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v.trim()) ? "" : "Please enter a valid email address."; },
    phone: function (v) { return /^09\d{9}$/.test(v.replace(/[\s-]/g, "")) ? "" : "Enter an 11-digit mobile number starting with 09 (e.g. 09171234567)."; },
    address: function (v) { return v.length <= 250 ? "" : "Address is too long (250 characters max)."; },   // address is optional
    reference: function (v) { return /^[A-Za-z0-9\-\s]{6,40}$/.test(v.trim()) ? "" : "Enter the transaction reference number from your payment (6–40 letters/numbers)."; },
    event_start: function (v) { return v && v >= localISO(new Date()) ? "" : "Please choose a start date today or later."; },
    event_end: function (v) { var st = $("#f_event_start"); return !v ? "Please choose an end date." : (st && st.value && v <= st.value ? "The end date must be after the start date." : ""); },
    event_date: function (v) { return v && v >= new Date().toISOString().slice(0, 10) ? "" : "Please choose a date today or later."; },
    event_type: function (v) { return v ? "" : "Please choose the type of event."; },
    event_type_other: function (v) { var sel = $("#f_event_type"); if (!sel || sel.value !== "Other") { return ""; } return v.trim().length >= 2 ? "" : "Please tell us what type of event it is."; }
  };
  /* "Other" type of event -> show the box where the guest types it */
  function syncEventOther() { var sel = $("#f_event_type"), w = $("#evOtherWrap"); if (!sel || !w) { return; } var on = sel.value === "Other"; w.hidden = !on; if (!on) { var i = $("input", w); if (i) { i.value = ""; } w.classList.remove("has-err"); } }
  document.addEventListener("change", function (e) { if (e.target.id === "f_event_type") { syncEventOther(); if (e.target.value === "Other") { var i = $("#f_event_type_other"); if (i) { i.focus(); } } } });
  syncEventOther();
  function validate(form, names, banner) {
    var bad = [];
    names.forEach(function (n) { var el = form.elements[n]; if (!el) { return; } var m = rules[n] ? rules[n](el.value) : ""; setErr(form, n, m); if (m) { bad.push(n); } });
    ["agree", "agree_down"].forEach(function (n) {
      if (names.indexOf(n) < 0) { return; } var el = form.elements[n]; var m = el.checked ? "" : (n === "agree" ? "Please accept the Terms & Conditions to continue." : "Please confirm the payment agreement."); setErr(form, n, m); if (m) { bad.push(n); }
    });
    if (banner) { banner.style.display = bad.length ? "flex" : "none"; }
    if (bad.length) { var first = $('[data-f="' + bad[0] + '"]', form); if (first) { first.scrollIntoView({ behavior: "smooth", block: "center" }); var inp = $("input,select,textarea", first); if (inp) { inp.focus({ preventScroll: true }); } } }
    return bad;
  }
  /* contact number: digits only (spaces/dashes tolerated), max 11 digits */
  function fmtPhone(d) { return d.slice(0, 4) + (d.length > 4 ? " " + d.slice(4, 7) : "") + (d.length > 7 ? " " + d.slice(7) : ""); }
  document.addEventListener("input", function (e) { if (e.target.name === "phone" && e.target.closest("form")) { var d = e.target.value.replace(/\D/g, "").slice(0, 11); e.target.value = e.target.dataset.fmt ? fmtPhone(d) : d; } });
  /* live clearing of errors as the guest types */
  document.addEventListener("input", function (e) { var b = e.target.closest("[data-f]"); if (b && b.classList.contains("has-err") && rules[e.target.name] && !rules[e.target.name](e.target.value)) { setErr(b.closest("form"), e.target.name, ""); } });

  document.addEventListener("change", function (e) { var t = e.target; if (t.type === "checkbox" && t.checked && t.closest("[data-f]")) { setErr(t.closest("form"), t.name, ""); } });

  /* ---------- cart: Terms & Conditions window before checkout ---------- */
  var ct = $("#cartTerms");
  if (ct) {
    var ctBox = $("#ctBox"), ctGo = $("#ctGo");
    ctBox.addEventListener("change", function () { ctGo.disabled = !ctBox.checked; });
    document.addEventListener("click", function (e) {
      var pr = e.target.closest("[data-proceed]");
      if (pr) { e.preventDefault(); ctBox.checked = false; ctGo.disabled = true; ct.showModal(); return; }
      if (e.target.closest("[data-ct-close]")) { ct.close(); return; }
      if (e.target === ct) { ct.close(); }
    });
    ctGo.addEventListener("click", function () {
      if (!ctBox.checked) { return; }
      ctGo.disabled = true; ctGo.textContent = "One moment…";
      api("agree_terms", {}).then(function (res) {
        if (res.ok) { location.href = "/checkout.php"; return; }
        ctGo.textContent = "Agree & continue"; ctGo.disabled = false; toast(esc(res.error || "Something went wrong."), true);
      });
    });
  }

  /* ---------- checkout ---------- */
  var cf = $("#checkoutForm");
  if (cf) {
    initPayment(cf);
    var banner = $("#errBanner");
    cf.addEventListener("submit", function (e) {
      var bad = validate(cf, ["first_name", "last_name", "email", "phone", "reference", "agree_down"], banner);
      if (bad.length) { e.preventDefault(); return; }
      var b = $("[data-submit]"); b.disabled = true; b.textContent = "Submitting…";
    });
    if (banner && banner.dataset.server) { var f1 = $(".has-err", cf); if (f1) { setTimeout(function () { f1.scrollIntoView({ block: "center" }); }, 100); } }
  }

  /* ---------- event reservation (one page: details · guest details · terms & payment) ---------- */
  var ef = $("#eventForm");
  if (ef) {
    var base = +ef.dataset.base, fee = +ef.dataset.fee, bcap = +ef.dataset.bcap, maxg = +ef.dataset.max, accts = {};
    try { accts = JSON.parse(ef.dataset.accts || "{}"); } catch (x) { accts = {}; }
    var sIn = ef.elements.event_start, eIn = ef.elements.event_end, num = $("#evGnum"), rng = $("#evGuests"), banner2 = $("#errBanner"), availBox = $("#evAvail");
    var avail = { ok: null, msg: "" }, availTimer = null, availSeq = 0;
    var ISO = /^\d{4}-\d{2}-\d{2}$/;
    function parseISO(v) { var q = v.split("-"); return new Date(+q[0], +q[1] - 1, +q[2]); }
    function addDays(v, n) { var d = parseISO(v); d.setDate(d.getDate() + n); return localISO(d); }
    function nightsOf() { if (!ISO.test(sIn.value) || !ISO.test(eIn.value)) { return 0; } var n = Math.round((parseISO(eIn.value) - parseISO(sIn.value)) / 864e5); return n > 0 ? n : 0; }
    function guests() { var g = parseInt(num.value, 10); if (isNaN(g)) { g = bcap; } return Math.max(1, Math.min(maxg, g)); }
    function plural(n, w) { return n + " " + w + (n === 1 ? "" : "s"); }
    function planNow() { var r = $('input[name="pay_option"]:checked', ef); return r ? +r.value : 50; }

    /* live price summary + plan amounts */
    function calc() {
      var n = Math.max(1, nightsOf()), g = guests(), extra = Math.max(0, g - bcap), lodge = base * n, extraAmt = fee * extra * n, total = lodge + extraAmt, p = planNow(), due = Math.round(total * p) / 100, half = total / 2;
      ef.dataset.grand = total; rng.style.setProperty("--p", ((g - +rng.min) / (+rng.max - +rng.min) * 100) + "%");
      $("#evBreak").innerHTML = '<div class="r"><span>' + peso(base) + " × " + plural(n, "night") + "</span><span>" + peso(lodge) + "</span></div>" +
        (extra ? '<div class="r"><span>' + plural(extra, "extra guest") + " × " + peso(fee) + " × " + plural(n, "night") + "</span><span>" + peso(extraAmt) + "</span></div>" : "");
      $("#evTotal").textContent = peso(total); $("#evDue").textContent = peso(due); $("#evDueLbl").textContent = "Due now (" + p + "%)";
      $$("[data-ev-half]", ef).forEach(function (x) { x.textContent = peso(half); }); $$("[data-ev-full]", ef).forEach(function (x) { x.textContent = peso(total); });
      var ag = $("[data-ev-agreedown]", ef);
      if (ag) { ag.textContent = p === 100 ? "I understand that full payment is required to confirm this reservation, and that nothing further is due at check-in." : "I understand that a downpayment is required to confirm this reservation, and that the remaining balance is settled upon check-in."; }
      showAcct();
    }

    /* e-wallet / bank tabs */
    function showAcct(m) {
      var inp = $("#method", ef); if (m) { inp.value = m; } m = inp.value; var a = accts[m] || accts.GCash || [m, "", ""];
      $$("#payTabs button", ef).forEach(function (b) { var on = b.dataset.m === m; b.classList.toggle("on", on); b.setAttribute("aria-selected", on); });
      var due = Math.round((+ef.dataset.grand) * planNow()) / 100;
      $("#acctBox", ef).innerHTML = '<div class="row"><div class="qr" id="qr"></div><dl><dt>' + esc(a[0]).toUpperCase() + ' ACCOUNT</dt><dd>' + esc(a[1]) + '</dd><dt>ACCOUNT NAME</dt><dd>' + esc(a[2]) + '</dd><dt>SEND EXACTLY</dt><dd class="amt">' + peso(due) + '</dd></dl></div><em>' + (a[3] ? "Scan the QR" : "Scan the QR to see the account details") + ' or send to the account above, then enter the reference number below.</em>';
      paintQR($("#qr", ef), a[0], a[1], a[2], a[3]);
    }
    $$("#payTabs button", ef).forEach(function (b) { b.addEventListener("click", function () { showAcct(b.dataset.m); }); });
    $$('input[name="pay_option"]', ef).forEach(function (r) { r.addEventListener("change", calc); });

    /* proof of payment (optional, up to 5 MB) */
    var pf = $("#proof", ef);
    pf.addEventListener("change", function () {
      var f = pf.files[0], img = $("#preview", ef), fe = $("#proofErr", ef), nm = $("#proofName", ef); fe.textContent = ""; img.style.display = "none"; setErr(ef, "proof", "");
      if (!f) { nm.textContent = "Choose an image"; return; }
      var bad = f.size > 5000000 ? "The image must be smaller than 5 MB." : !/^image\/(jpeg|png|webp)$/.test(f.type) ? "Proof must be a JPG, PNG or WEBP image." : "";
      if (bad) { setErr(ef, "proof", bad); pf.value = ""; nm.textContent = "Choose an image"; return; }
      img.src = URL.createObjectURL(f); img.style.display = "block"; nm.textContent = f.name;
    });

    /* dates + availability */
    function setAvail(state, msg) { availBox.dataset.state = state; $(".m", availBox).textContent = msg; avail.ok = state === "ok" ? true : state === "no" ? false : null; avail.msg = msg; }
    function checkAvail() {
      clearTimeout(availTimer);
      if (!ISO.test(sIn.value) || !ISO.test(eIn.value)) { setAvail("no", "Please choose both a start and an end date."); return; }
      if (sIn.value < localISO(new Date())) { setAvail("no", "The start date must be today or later."); return; }
      if (eIn.value <= sIn.value) { setAvail("no", "The end date must be after the start date."); return; }
      setAvail("wait", "Checking availability…"); var seq = ++availSeq;
      availTimer = setTimeout(function () {
        fetch("/api/event-availability.php?start=" + encodeURIComponent(sIn.value) + "&end=" + encodeURIComponent(eIn.value), { headers: { Accept: "application/json" } })
          .then(function (r) { return r.json(); })
          .then(function (j) { if (seq === availSeq) { setAvail(j.available ? "ok" : "no", j.message); } })
          .catch(function () { if (seq === availSeq) { setAvail("wait", "We could not check availability right now. We will confirm it when you submit."); } });
      }, 250);
    }
    sIn.min = localISO(new Date());
    function syncEnd() { eIn.min = ISO.test(sIn.value) ? addDays(sIn.value, 1) : ""; }
    sIn.addEventListener("change", function () { if (ISO.test(sIn.value) && (!ISO.test(eIn.value) || eIn.value <= sIn.value)) { eIn.value = addDays(sIn.value, 1); } syncEnd(); setErr(ef, "event_start", ""); setErr(ef, "event_end", ""); calc(); checkAvail(); });
    eIn.addEventListener("change", function () { setErr(ef, "event_end", ""); calc(); checkAvail(); });

    /* guests: slider and number box stay in sync (1 – max; extra-person fee applies beyond the base capacity) */
    rng.addEventListener("input", function () { num.value = rng.value; calc(); });
    num.addEventListener("input", function () { var g = parseInt(num.value, 10); if (!isNaN(g)) { rng.value = Math.max(1, Math.min(maxg, g)); } calc(); });
    num.addEventListener("blur", function () { num.value = guests(); rng.value = num.value; calc(); });

    /* terms dialog */
    var tInline = $("#termsInline");
    /* the box stays locked until the guest has opened the Terms & Conditions */
    function openTerms(show) { tInline.hidden = show === undefined ? !tInline.hidden : !show; if (!tInline.hidden) { ef.elements.agree.disabled = false; tInline.scrollIntoView({ behavior: "smooth", block: "nearest" }); } }
    $$("[data-terms]").forEach(function (a) { a.addEventListener("click", function (e) { e.preventDefault(); openTerms(); }); });
    var agreeLabel = ef.elements.agree.closest("label");
    agreeLabel.addEventListener("click", function (e) { if (ef.elements.agree.disabled && !e.target.closest("[data-terms]")) { e.preventDefault(); openTerms(true); setErr(ef, "agree", "Please read the Terms & Conditions first, then tick the box."); } });
    $("#termsAccept").addEventListener("click", function () { ef.elements.agree.disabled = false; ef.elements.agree.checked = true; setErr(ef, "agree", ""); tInline.hidden = true; });

    /* add the Event Hall to the cart, so catering, pick-ups and other extras can be booked together with it */
    function eventInCart() {   /* hall is in the cart: guest details + payment move to checkout (asked once) */
      ["evSec2", "evSec3"].forEach(function (id) { var n = document.getElementById(id); if (n) { n.hidden = true; } });
      ["evNotice", "evAddRooms"].forEach(function (id) { var n = document.getElementById(id); if (n) { n.hidden = false; } });
      var sb = $("[data-submit]"); if (sb) { sb.hidden = true; }
      var ab = $("[data-addcart]"); if (ab) { ab.textContent = ab.getAttribute("data-label-upd"); }
    }
    var addBtn = $("[data-addcart]");
    if (addBtn) {
      addBtn.addEventListener("click", function () {
        num.value = guests(); calc();
        var bad = validate(ef, ["event_start", "event_end", "event_type", "event_type_other"], banner2);
        if (!bad.length && avail.ok === false) { bad = ["event_end"]; setErr(ef, "event_end", "Please choose different dates."); $("span", banner2).textContent = avail.msg; banner2.style.display = "flex"; }
        else if (bad.length) { $("span", banner2).textContent = "Please check the highlighted fields"; }
        if (bad.length) { return; }
        addBtn.disabled = true;
        api("add_event", { event_start: sIn.value, event_end: eIn.value, guests: guests(), event_type: ef.elements.event_type.value, event_type_other: ef.elements.event_type_other.value, notes: ef.elements.notes.value, first_name: ef.elements.first_name.value, last_name: ef.elements.last_name.value, email: ef.elements.email.value, phone: ef.elements.phone.value, address: ef.elements.address.value, special_requests: ef.elements.special_requests.value }).then(function (res) {
          addBtn.disabled = false;
          if (res.ok) { banner2.style.display = "none"; paint(res); toast("Event Hall added to your cart"); eventInCart(); openCart(); }
          else { toast(esc(res.error || "Could not add the Event Hall."), true); }
        });
      });
    }

    /* submit: required fields, optional ones (address, special requests, proof) never block */
    ef.addEventListener("submit", function (e) {
      num.value = guests(); calc();
      var bad = validate(ef, ["event_start", "event_end", "event_type", "event_type_other", "first_name", "last_name", "email", "phone", "address", "agree", "reference", "agree_down"], banner2);
      if (!bad.length && avail.ok === false) {
        bad = ["event_end"]; setErr(ef, "event_end", "Please choose different dates."); $("span", banner2).textContent = avail.msg; banner2.style.display = "flex";
        $('[data-f="event_start"]', ef).scrollIntoView({ behavior: "smooth", block: "center" });
      } else if (bad.length) { $("span", banner2).textContent = "Please check the highlighted fields"; }
      if (bad.length) { e.preventDefault(); return; }
      var b = $("[data-submit]"); b.disabled = true; b.lastChild.textContent = "Submitting…";
    });

    var ph = ef.elements.phone; if (ph.value) { ph.value = fmtPhone(ph.value.replace(/\D/g, "").slice(0, 11)); }
    syncEnd(); calc(); checkAvail();
    if (banner2 && banner2.style.display === "flex") { var f1 = $(".has-err", ef); if (f1) { setTimeout(function () { f1.scrollIntoView({ block: "center" }); }, 150); } }
  }

  /* ---------- photo carousel (event hall): cross-fade, arrows, dots, "1/5" counter ---------- */
  $$("[data-carousel]").forEach(function (c) {
    var files = c.dataset.carousel.split(","), i = 0, box = $(".slides", c), cnt = $(".count", c), dots = $(".dots", c), imgs = [], t = null;
    files.forEach(function (f, n) {
      var im = document.createElement("img"); im.src = imgUrl(f.trim()); im.alt = (c.dataset.alt || "Photo") + " " + (n + 1); if (n) { im.loading = "lazy"; }
      box.appendChild(im); imgs.push(im);
      var d = document.createElement("i"); d.addEventListener("click", function () { go(n); stop(); }); dots.appendChild(d);
    });
    function go(n) { i = (n + imgs.length) % imgs.length; imgs.forEach(function (im, k) { im.classList.toggle("on", k === i); }); $$("i", dots).forEach(function (d, k) { d.classList.toggle("on", k === i); }); cnt.textContent = (i + 1) + "/" + imgs.length; }
    function stop() { clearInterval(t); }
    $(".prev", c).addEventListener("click", function () { go(i - 1); stop(); }); $(".next", c).addEventListener("click", function () { go(i + 1); stop(); });
    go(0); t = setInterval(function () { go(i + 1); }, 5000);
  });

  /* ---------- scroll effects: fade-up reveal, staggered cards, header shadow, active menu link ---------- */
  var reduce = window.matchMedia && matchMedia("(prefers-reduced-motion: reduce)").matches;
  $$(".stagger").forEach(function (g) { $$(".grid > *", g).concat(g.classList.contains("grid") ? $$(":scope > *", g) : []).forEach(function (k, n) { k.style.setProperty("--i", n); }); });
  var reveal = $$(".rv, .stagger");
  if ("IntersectionObserver" in window && !reduce) {
    var io = new IntersectionObserver(function (list) { list.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add("in"); io.unobserve(en.target); } }); }, { threshold: 0.12, rootMargin: "0px 0px -6% 0px" });
    reveal.forEach(function (el) { io.observe(el); });
  } else { reveal.forEach(function (el) { el.classList.add("in"); }); }
  var navBar = $(".nav");
  function onScroll() { if (navBar) { navBar.classList.toggle("scrolled", window.scrollY > 30); } }
  window.addEventListener("scroll", onScroll, { passive: true }); onScroll();
  var links = $$(".links a[href^='#']");   // home page only: highlight the section you are reading
  if (links.length && "IntersectionObserver" in window) {
    var spy = new IntersectionObserver(function (list) { list.forEach(function (en) { if (en.isIntersecting) { links.forEach(function (a) { a.classList.toggle("on", a.getAttribute("href") === "#" + en.target.id); }); } }); }, { rootMargin: "-45% 0px -50% 0px" });
    links.forEach(function (a) { var sec = $(a.getAttribute("href")); if (sec) { spy.observe(sec); } });
  }
  $$("#mnav a").forEach(function (a) { a.addEventListener("click", function () { $("#mnav").classList.remove("open"); }); });

  /* ---------- home gallery strip: arrows scroll one card at a time ---------- */
  var glT = $("#glTrack");
  if (glT) {
    function step(dir) { var f = $("figure", glT); glT.scrollBy({ left: dir * (f.offsetWidth + 18), behavior: "smooth" }); }
    $("#glPrev").addEventListener("click", function () { step(-1); }); $("#glNext").addEventListener("click", function () { step(1); });

    /* auto-play: the strip drifts left by itself and loops forever; it pauses while the visitor hovers, touches, drags or uses the arrows */
    var reduceG = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (!reduceG) {
      var originals = $$("figure", glT);
      originals.forEach(function (f) { var c = f.cloneNode(true); c.setAttribute("aria-hidden", "true"); c.addEventListener("click", function () { f.click(); }); glT.appendChild(c); });
      glT.classList.add("auto");
      var gpos = glT.scrollLeft, gpause = 0, gvis = true, glast = performance.now(), gspeed = 60;   /* pixels per second */
      var loopW = function () { var first = originals[0], lastO = originals[originals.length - 1]; return lastO.offsetLeft + lastO.offsetWidth - first.offsetLeft + 18; };   /* width of one full set + gap */
      var holdAuto = function (ms) { gpause = performance.now() + ms; gpos = glT.scrollLeft; };
      ["mouseenter", "focusin"].forEach(function (ev) { glT.addEventListener(ev, function () { gpause = Infinity; }); });
      ["mouseleave", "focusout"].forEach(function (ev) { glT.addEventListener(ev, function () { holdAuto(600); }); });
      ["touchstart", "wheel"].forEach(function (ev) { glT.addEventListener(ev, function () { holdAuto(2500); }, { passive: true }); });
      $("#glPrev").addEventListener("click", function () { holdAuto(3500); }); $("#glNext").addEventListener("click", function () { holdAuto(3500); });
      var gdown = false, gx = 0, gsl = 0;                                        /* drag with the mouse */
      glT.addEventListener("click", function (e) { if (glT.classList.contains("dragging")) { e.stopPropagation(); e.preventDefault(); } }, true);   /* a drag must not open the photo viewer */
      glT.addEventListener("pointerdown", function (e) { if (e.pointerType === "mouse") { gdown = true; gx = e.clientX; gsl = glT.scrollLeft; } });
      window.addEventListener("pointermove", function (e) { if (gdown) { var dx = e.clientX - gx; if (Math.abs(dx) > 4) { glT.classList.add("dragging"); } glT.scrollLeft = gsl - dx; } });
      window.addEventListener("pointerup", function () { if (gdown) { gdown = false; setTimeout(function () { glT.classList.remove("dragging"); }, 0); holdAuto(1500); } });
      if ("IntersectionObserver" in window) { new IntersectionObserver(function (l) { gvis = l[0].isIntersecting; }, { threshold: 0 }).observe(glT); }
      var gtick = function (now) {
        var dt = Math.min(0.05, (now - glast) / 1000); glast = now;
        if (gvis && !document.hidden && now > gpause) {
          var w = loopW(); gpos += gspeed * dt;
          if (gpos >= w) { gpos -= w; }                 /* jump back by exactly one set: looks seamless */
          glT.scrollLeft = gpos;
        } else if (gvis) { gpos = glT.scrollLeft; }
        requestAnimationFrame(gtick);
      };
      requestAnimationFrame(gtick);
    }
  }

  /* ---------- receipt: success toast ---------- */
  if (/[?&]new=1/.test(location.search) && $(".receipt")) { toast("✓ Reservation submitted! <b>Keep your booking reference</b>"); }

  /* ---------- support widget (live chat with the front desk) ---------- */
  var fab = $("#chatFab"), panel = $("#chatPanel");
  if (fab) {
    var body = $("#chatBody"), pills = $("#chatPills"), form = $("#chatForm"), ta = form.elements.message, reset = $("#chatReset"), sendBtn = $(".send", form);
    var lastId = 0, seen = {}, live = false, timer = null, loaded = false, notedClosed = false, unread = 0;
    function bubble(t, cls) { var d = document.createElement("div"); d.className = "bub " + cls; d.innerHTML = t; body.appendChild(d); body.scrollTop = body.scrollHeight; }
    /* chat messages: guest = right / dark green, front desk = left / light with a "Front desk" label */
    function addMsg(m) {
      if (seen[m.id]) { return; } seen[m.id] = true; lastId = Math.max(lastId, m.id);
      var w = document.createElement("div"); w.className = "msg " + (m.sender === "staff" ? "staff" : "guest");
      w.innerHTML = '<small>' + (m.sender === "staff" ? "Front desk" : "You") + ' · ' + esc(m.time) + '</small><div class="bub ' + (m.sender === "staff" ? "bot" : "me") + '">' + esc(m.body).replace(/\n/g, "<br>") + '</div>';
      body.appendChild(w); body.scrollTop = body.scrollHeight;
    }
    function setLive(on) { live = on; form.classList.toggle("live", on); if (on) { pills.hidden = true; } }
    function badge(n) { unread = n; fab.classList.toggle("ping", n > 0); fab.setAttribute("data-n", n > 0 ? n : ""); }
    function poll() {
      if (!live) { return; }
      fetch("/api/support.php?action=fetch&after=" + lastId, { credentials: "same-origin", cache: "no-store" }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok || !res.thread) { return; }
        var fresh = 0; res.messages.forEach(function (m) { if (!seen[m.id] && m.sender === "staff") { fresh++; } addMsg(m); });
        if (panel.hidden && fresh) { badge(unread + fresh); }
        if (res.thread.status !== "open" && !notedClosed) { notedClosed = true; bubble("This chat was closed by our front desk. Send a new message anytime to start another.", "bot"); }
        if (res.thread.status === "open") { notedClosed = false; }
      }).catch(function () { /* offline: try again next tick */ });
    }
    function schedule() { clearInterval(timer); if (live) { timer = setInterval(function () { if (!document.hidden) { poll(); } }, panel.hidden ? 15000 : 3000); } }
    function loadHistory() {
      if (loaded) { return; } loaded = true;
      fetch("/api/support.php?action=fetch&after=0", { credentials: "same-origin", cache: "no-store" }).then(function (r) { return r.json(); }).then(function (res) {
        if (res.ok && res.thread) { body.innerHTML = ""; res.messages.forEach(addMsg); setLive(true); schedule(); if (res.thread.status !== "open") { notedClosed = true; bubble("This chat was closed by our front desk. Send a new message anytime to start another.", "bot"); } }
      });
    }
    function togglePanel(open) { panel.hidden = !open; fab.setAttribute("aria-expanded", open); fab.style.transform = ""; if (open) { badge(0); loadHistory(); poll(); body.scrollTop = body.scrollHeight; } schedule(); }
    fab.addEventListener("click", function () { togglePanel(panel.hidden); });
    $("#chatClose").addEventListener("click", function () { togglePanel(false); });
    if (BV.chat) { loadHistory(); }   // returning guest: start quietly checking for replies, so the button can show a dot
    pills.addEventListener("click", function (e) {
      var b = e.target.closest("button"); if (!b) { return; }
      if (b.dataset.staff) { form.classList.add("askwho"); pills.hidden = true; bubble("Leave your name and email, then type your message. Our front desk replies right here.", "bot"); form.elements.name.focus(); return; }
      var q = b.dataset.q; bubble(esc(q), "me");
      var a = esc(BV.faq[q] || "");
      if (q === "Check my booking") { a += ' <a href="/find-booking.php">Open booking lookup →</a>'; }
      if (q === "Event Hall") { a += ' <a href="/events.php#reserve">Reserve the hall →</a>'; }
      if (q === "Rooms & rates") { a += ' <a href="/rooms.php">View rooms →</a>'; }
      if (q === "Pickups & drop-offs") { a += ' <a href="/transport.php">Request transport →</a>'; }
      setTimeout(function () { bubble(a, "bot"); }, 250);
    });
    function syncSend() { sendBtn.disabled = !ta.value.trim(); ta.style.height = "auto"; ta.style.height = Math.min(ta.scrollHeight, 110) + "px"; }
    ta.addEventListener("input", syncSend);
    ta.addEventListener("focus", function () { if (!live) { form.classList.add("askwho"); } });   /* a guest who starts typing is asked for a name and email so we can reply */
    var greetText = (body.querySelector("[data-greet]") || {}).textContent || "";
    reset.addEventListener("click", function () {   /* reload: back to the greeting and the topic buttons, even after a live chat started */
      if (live) {
        if (!window.confirm("Start over? This chat will be cleared from this device. Our front desk still keeps the conversation.")) { return; }
        var fd = new FormData(form); fd.append("action", "reset"); fetch("/api/support.php", { method: "POST", body: fd, credentials: "same-origin" }).catch(function () {});
        clearInterval(timer); lastId = 0; seen = {}; notedClosed = false; loaded = true; badge(0); setLive(false);
      }
      body.innerHTML = ""; var d = document.createElement("div"); d.className = "bub bot"; d.setAttribute("data-greet", "1"); d.textContent = greetText; body.appendChild(d);
      pills.hidden = false; form.classList.remove("askwho"); ta.value = ""; syncSend(); $$("em", form).forEach(function (m) { m.textContent = ""; });
    });
    var sending = false;
    form.addEventListener("submit", function (e) {
      e.preventDefault(); if (sending) { return; }
      $$("em", form).forEach(function (m) { m.textContent = ""; });
      if (!ta.value.trim()) { return; }
      sending = true; var fd = new FormData(form); fd.append("action", "send"); fd.append("after", lastId);
      fetch("/api/support.php", { method: "POST", body: fd, credentials: "same-origin" }).then(function (r) { return r.json(); }).then(function (res) {
        if (res.ok) {
          ta.value = ""; syncSend(); if (!live) { body.innerHTML = ""; lastId = 0; seen = {}; } setLive(true); loaded = true;
          res.messages.forEach(addMsg); schedule(); ta.focus();
        } else if (res.errors) {
          form.classList.add("askwho");
          Object.keys(res.errors).forEach(function (k) { var inp = form.elements[k]; if (inp) { var em = $("em", inp.parentNode); if (em) { em.textContent = res.errors[k]; } } });
          if (res.errors.message && !form.classList.contains("live")) { form.querySelector(".cerr").textContent = res.errors.message; }
        } else { form.querySelector(".cerr").textContent = res.error || "Could not send. Please try again."; }
      }).catch(function () { form.querySelector(".cerr").textContent = "Network problem. Please try again."; }).then(function () { sending = false; });
    });
    ta.addEventListener("keydown", function (e) { if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });
  }
  /* ---------- guest reviews: show more / read more, and the "Share your experience" window with its gold star picker ---------- */
  var revMore = $("#revMore");
  if (revMore) {
    revMore.addEventListener("click", function () {
      $$(".rcard.rmore").forEach(function (c) { c.classList.remove("rmore"); });
      revMore.parentNode.removeChild(revMore);
    });
  }
  $$(".rcard .rexp").forEach(function (b) {
    b.addEventListener("click", function () { var open = b.closest(".rcard").classList.toggle("open"); b.textContent = open ? "Show less" : "Read more"; });
  });
  var rvDlg = $("#reviewDialog"), rvForm = $("#reviewForm");
  if (rvDlg && rvForm) {
    var rvWords = { 1: "Poor", 2: "Fair", 3: "Good", 4: "Very good", 5: "Exceptional" };
    var rvText = $("#rText"), rvCount = $("#rCount"), rvGen = $("#rGen"), rvBtn = $("#rSubmit"), rvBusy = false;
    var rvComment = $("#f_comment");
    function rvPicked() { var c = $('input[name="rating"]:checked', rvForm); return c ? +c.value : 0; }
    function rvShow(n) {
      rvText.textContent = n ? n + " of 5 · " + rvWords[n] : "Tap a star to rate";
      rvText.classList.toggle("set", !!n);
    }
    $$('input[name="rating"]', rvForm).forEach(function (i) { i.addEventListener("change", function () { rvShow(rvPicked()); setErr(rvForm, "rating", ""); }); });
    $$(".starrow label", rvForm).forEach(function (l) {
      l.addEventListener("mouseenter", function () { rvShow(+l.dataset.v); });
      l.addEventListener("mouseleave", function () { rvShow(rvPicked()); });
    });
    function rvTick() { rvCount.textContent = rvComment.value.length; }
    /* optional photo: JPG / PNG / WEBP, 3 MB (the server checks the real file again) */
    var rvPhoto = rvForm.elements.review_photo, rvPName = $("#rvPhotoName"), rvPPrev = $("#rvPhotoPrev"), rvPClear = $("#rvPhotoClear");
    function rvPhotoCheck() {
      var f = rvPhoto.files && rvPhoto.files[0]; if (!f) { return ""; }
      if (!/\.(jpe?g|png|webp)$/i.test(f.name) || !/^image\/(jpeg|png|webp)$/.test(f.type)) { return "Photos must be JPG, PNG or WEBP."; }
      if (f.size > 3 * 1024 * 1024) { return "Your photo is too large. Please choose one under 3 MB."; }
      return "";
    }
    function rvPhotoShow() {
      var f = rvPhoto.files && rvPhoto.files[0], bad = rvPhotoCheck();
      setErr(rvForm, "review_photo", bad);
      if (!f || bad) { if (bad) { rvPhoto.value = ""; } rvPName.textContent = "Choose a photo"; rvPPrev.hidden = true; rvPPrev.removeAttribute("src"); rvPClear.hidden = true; return; }
      rvPName.textContent = f.name; rvPClear.hidden = false; rvPPrev.src = URL.createObjectURL(f); rvPPrev.hidden = false;
    }
    rvPhoto.addEventListener("change", rvPhotoShow);
    rvPClear.addEventListener("click", function () { rvPhoto.value = ""; rvPhotoShow(); });
    rvComment.addEventListener("input", rvTick);
    function rvReset() {
      rvForm.reset(); clearErrs(rvForm); rvGen.hidden = true; rvGen.textContent = "";
      $("#rvOtherWrap").hidden = true; rvShow(0); rvTick(); rvPhotoShow(); rvForm.hidden = false; $("#reviewThanks").hidden = true;
      rvBtn.disabled = false; rvBtn.textContent = "Submit my review"; rvBusy = false;
    }
    document.addEventListener("click", function (e) {
      var o = e.target.closest("[data-review-open]"); if (!o) { return; }
      e.preventDefault(); rvReset(); rvDlg.showModal();
    });
    // same rules as includes/reviews.php (the server checks again)
    function rvGibberish(t) {   /* quick version of review_quality_error(); the server checks again */
      var words = t.split(/\s+/).filter(Boolean);
      if (words.length < 2) { return "Please write at least two words so we can understand your review."; }
      var msg = "That doesn't look like a real review. Please describe your stay or event in a few words.";
      var letters = t.toLowerCase().replace(/[^a-zñáéíóú]+/g, "");
      if (/([a-z0-9])\1{5,}/i.test(t) || /(qwer|asdf|zxcv|hjkl|uiop|sdfg|dfgh)/.test(letters)) { return msg; }
      if (letters.length >= 8 && ((letters.match(/[aeiou]/g) || []).length / letters.length < 0.2 || new Set(letters).size < 5)) { return msg; }
      return "";
    }
    function rvCheck() {
      var errs = {}, mail = rvForm.elements.guest_email.value.trim();
      var ref = rvForm.elements.booking_ref.value.replace(/\s+/g, ""), txt = rvComment.value.trim();
      if (!rvPicked()) { errs.rating = "Please choose a star rating from 1 to 5."; }
      if (!rvForm.elements.experience_type.value) { errs.experience_type = "Please choose what you are reviewing."; }
      else if (rvForm.elements.experience_type.value === "Other" && rvForm.elements.experience_other.value.trim().length < 2) { errs.experience_other = "Please tell us what you are reviewing."; }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mail)) { errs.guest_email = "Please enter the email you booked with. It is never shown publicly."; }
      if (!ref) { errs.booking_ref = "Please enter your booking reference. You can find it on your receipt."; }
      else if (!/^[A-Za-z0-9-]{6,20}$/.test(ref)) { errs.booking_ref = "That doesn't look like a booking reference (for example BV-261118-K7M2X)."; }
      if (txt.length > 0) {   /* the written review is optional; what is written must be clean (the server also checks for offensive words) */
        if (txt.length < 10) { errs.comment = "Please share a little more (at least 10 characters), or leave the box empty."; }
        else if (txt.length > 1000) { errs.comment = "Please keep your review under 1,000 characters."; }
        else if (/(https?:\/\/|www\.)/i.test(txt)) { errs.comment = "Please remove web links from your review."; }
        else if (/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/.test(txt)) { errs.comment = "Please remove email addresses from your review."; }
        else if (/\d(?:[\s\-.()]*\d){9,}/.test(txt)) { errs.comment = "Please remove phone numbers from your review."; }
        else { var g = rvGibberish(txt); if (g) { errs.comment = g; } }
      }
      var pe = rvPhotoCheck(); if (pe) { errs.review_photo = pe; }
      return errs;
    }
    rvForm.elements.experience_type.addEventListener("change", function () {   /* "Other" -> ask what is being reviewed */
      var w = $("#rvOtherWrap"), on = this.value === "Other"; w.hidden = !on; if (on) { rvForm.elements.experience_other.focus(); } else { rvForm.elements.experience_other.value = ""; setErr(rvForm, "experience_other", ""); }
    });
    function rvShowErrs(errs) {
      var order = ["rating", "booking_ref", "guest_email", "experience_type", "experience_other", "comment", "review_photo"], first = null;
      order.forEach(function (k) { if (errs[k]) { setErr(rvForm, k, errs[k]); if (!first) { first = k; } } });
      if (first) { var box = $('[data-f="' + first + '"]', rvForm), f = box && $("input:not([type=radio]), select, textarea", box); if (f) { f.focus(); } else if (box) { var r = $('input[type="radio"]', box); if (r) { r.focus(); } } }
    }
    rvForm.addEventListener("submit", function (e) {
      e.preventDefault(); if (rvBusy) { return; }
      clearErrs(rvForm); rvGen.hidden = true;
      var errs = rvCheck(); if (Object.keys(errs).length) { rvShowErrs(errs); return; }
      rvBusy = true; rvBtn.disabled = true; rvBtn.textContent = "Sending…";
      fetch("/api/reviews.php", { method: "POST", body: new FormData(rvForm), credentials: "same-origin" })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res.ok) { $("#thanksMsg").textContent = res.message; rvForm.hidden = true; $("#reviewThanks").hidden = false; rvDlg.scrollTop = 0; return; }
          if (res.errors) { rvShowErrs(res.errors); } else { rvGen.textContent = res.error || "Something went wrong. Please try again."; rvGen.hidden = false; }
          rvBusy = false; rvBtn.disabled = false; rvBtn.textContent = "Submit my review";
        })
        .catch(function () { rvGen.textContent = "Network problem. Please try again."; rvGen.hidden = false; rvBusy = false; rvBtn.disabled = false; rvBtn.textContent = "Submit my review"; });
    });
  }

  /* ---------- guest reviews scroller: the review nearest the top of the window is "active", the others fade; star filter 1-5 ---------- */
  var gl = $("#guestlist");
  if (gl) {
    var gtick2 = false;
    var focusCard = function () {
      gtick2 = false; var cards = $$(".rcard", gl).filter(function (c) { return !c.hidden; }); if (!cards.length) { return; }
      var top = gl.getBoundingClientRect().top, best = null, bd = 1e9;
      cards.forEach(function (c) { var d = Math.abs(c.getBoundingClientRect().top - top - 6); if (d < bd) { bd = d; best = c; } });
      if (gl.scrollTop + gl.clientHeight >= gl.scrollHeight - 4) { best = cards[cards.length - 1]; }   /* the last review can be read in full */
      $$(".rcard", gl).forEach(function (c) { c.classList.toggle("is-active", c === best); });
    };
    gl.addEventListener("scroll", function () { if (!gtick2) { gtick2 = true; requestAnimationFrame(focusCard); } }, { passive: true });
    window.addEventListener("resize", focusCard); focusCard();
    var sf = $("#starFilter"), none = $("#rvNone");
    if (sf) {
      sf.addEventListener("click", function (e) {
        var b = e.target.closest("button[data-stars]"); if (!b) { return; }
        var want = b.getAttribute("data-stars"), shown = 0;
        $$("button", sf).forEach(function (x) { var on = x === b; x.classList.toggle("on", on); x.setAttribute("aria-pressed", on ? "true" : "false"); });
        $$(".rcard", gl).forEach(function (c) { var ok = want === "all" || c.getAttribute("data-rating") === want; c.hidden = !ok; if (ok) { shown++; } });
        if (none) { none.hidden = shown > 0; if (shown === 0) { none.querySelector("b").textContent = want + " star" + (want === "1" ? "" : "s"); } }
        gl.scrollTop = 0; focusCard();
      });
    }
  }
  /* review photos open in the gallery lightbox */
  document.addEventListener("click", function (e) {
    var im = e.target.closest(".rphoto"), box = $("#lightbox"); if (!im || !box) { return; }
    e.preventDefault(); var li = $("img", box), cap = $("p", box); li.src = im.getAttribute("href"); if (cap) { cap.textContent = im.getAttribute("data-cap") || ""; } box.classList.add("on");
  });
})();
