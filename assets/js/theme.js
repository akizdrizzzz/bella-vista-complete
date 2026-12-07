/* Light / dark theme for the website and the staff portal.
   Loaded in <head> (no defer) so the saved theme is applied before the page paints and there is no white flash.
   The choice is kept in localStorage ("bv_theme"); until a guest chooses, the device setting decides. */
(function () {
  var KEY = "bv_theme", root = document.documentElement;
  function saved() { try { var t = localStorage.getItem(KEY); return t === "dark" || t === "light" ? t : ""; } catch (e) { return ""; } }
  function system() { return window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light"; }
  function apply(t) {
    root.setAttribute("data-theme", t);
    var dark = t === "dark";
    var btns = document.querySelectorAll("[data-theme-toggle]");
    for (var i = 0; i < btns.length; i++) {
      btns[i].setAttribute("aria-pressed", dark ? "true" : "false");
      btns[i].setAttribute("aria-label", dark ? "Switch to light mode" : "Switch to dark mode");
      btns[i].setAttribute("title", dark ? "Light mode" : "Dark mode");
    }
    var m = document.querySelector('meta[name="theme-color"]'); if (m) { m.setAttribute("content", dark ? "#000000" : "#14281D"); }
  }
  apply(saved() || system());
  document.addEventListener("DOMContentLoaded", function () { apply(root.getAttribute("data-theme") || "light"); });
  document.addEventListener("click", function (e) {
    var b = e.target.closest ? e.target.closest("[data-theme-toggle]") : null; if (!b) { return; }
    var next = root.getAttribute("data-theme") === "dark" ? "light" : "dark";
    try { localStorage.setItem(KEY, next); } catch (x) { /* private mode: still switches for this page */ }
    apply(next);
  });
  /* follow the device while the guest has not chosen; keep two open tabs in step */
  if (window.matchMedia) {
    var mq = window.matchMedia("(prefers-color-scheme: dark)"), on = function () { if (!saved()) { apply(system()); } };
    if (mq.addEventListener) { mq.addEventListener("change", on); } else if (mq.addListener) { mq.addListener(on); }
  }
  window.addEventListener("storage", function (e) { if (e.key === KEY) { apply(saved() || system()); } });
})();
