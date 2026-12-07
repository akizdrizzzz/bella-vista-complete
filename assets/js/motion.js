/* Bella Vista — scroll motion. Only transform + opacity are animated (GPU friendly).
   Everything is skipped when the visitor asks for reduced motion, and content is never left hidden. */
(function () {
  var root = document.documentElement;
  var reduce = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  if (reduce) { return; }
  root.classList.add("mo");

  /* ---- reveal on scroll: fires as soon as ANY part of the block is visible, so tall sections never stay hidden ---- */
  $$("[data-stagger]").forEach(function (g) { Array.prototype.forEach.call(g.children, function (c, i) { c.style.setProperty("--i", Math.min(i, 8)); }); });
  var targets = $$("[data-reveal], [data-stagger]");
  if ("IntersectionObserver" in window) {
    var io = new IntersectionObserver(function (list) {
      list.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add("in"); io.unobserve(en.target); } });
    }, { threshold: 0, rootMargin: "0px 0px -6% 0px" });
    targets.forEach(function (t) { io.observe(t); });
  } else { targets.forEach(function (t) { t.classList.add("in"); }); }
  /* safety net: anything already above the fold or missed by the observer is shown after a moment */
  setTimeout(function () { targets.forEach(function (t) { var r = t.getBoundingClientRect(); if (r.top < innerHeight && r.bottom > 0) { t.classList.add("in"); } }); }, 900);

  /* ---- scroll-linked effects (one rAF loop) ---- */
  var hero = $("[data-hero]"), stick = $("[data-h4-stick]"), sweep = $("[data-h4-sweep]"), tint = $("[data-h4-tint]"), center = $("[data-h4-center]"), mq = $("[data-h4-marquee]"), track = $("[data-h4-track]");
  var heads = $$("[data-parallax]"), bar = $("#progress"), ticking = false;
  if (hero) { root.classList.add("has-hero"); }
  function clamp(v) { return Math.max(0, Math.min(1, v)); }
  function ease(t) { return t * t * (3 - 2 * t); }
  function frame() {
    ticking = false;
    var y = window.pageYOffset, vh = window.innerHeight;
    root.classList.toggle("navshow", y > 24 || !hero);
    if (bar) { var max = document.documentElement.scrollHeight - vh; bar.style.transform = "scaleX(" + (max > 0 ? clamp(y / max) : 0) + ")"; }
    if (hero && stick) {
      var span = Math.max(1, hero.offsetHeight - vh), p = clamp(y / span);
      stick.style.setProperty("--hs", (1.02 + p * 0.12).toFixed(4));              /* photo + hotel cut-out zoom together, so they stay aligned */
      var b = ease(clamp((p - 0.02) / 0.5));                                        /* 0 -> 1 : the colour blend */
      sweep.style.transform = "translate3d(0," + ((1 - b) * 66.7).toFixed(2) + "%,0)";   /* green rises from the bottom */
      tint.style.opacity = clamp(b * 1.6).toFixed(3);                                  /* the photo warms to olive while it dims */
      mq.style.opacity = (1 - ease(clamp(p / 0.32))).toFixed(3);                   /* looping title fades out */
      var c = ease(clamp((p - 0.3) / 0.3));                                          /* small centred title fades in */
      center.style.opacity = c.toFixed(3);
      center.style.transform = "translate3d(-50%," + (-38 - c * 12 + (1 - c) * 6) + "%,0)";
    }
    heads.forEach(function (h) {
      var r = h.getBoundingClientRect(); if (r.bottom < 0 || r.top > vh) { return; }
      var t = clamp(-r.top / Math.max(1, r.height));
      h.style.setProperty("--py", (t * 14) + "%"); h.style.setProperty("--ps", (1.06 + t * 0.06).toFixed(3));
    });
  }
  function onScroll() { if (!ticking) { ticking = true; requestAnimationFrame(frame); } }
  window.addEventListener("scroll", onScroll, { passive: true }); window.addEventListener("resize", onScroll);
  frame();

  /* ---- the hero title loops by itself, right to left, behind the hotel ---- */
  if (track && track.children.length) {
    var x = 0, last = performance.now(), unit = 0, speed = 85;   /* pixels per second */
    var tick = function (now) {
      var dt = Math.min(0.05, (now - last) / 1000); last = now;
      if (window.pageYOffset < window.innerHeight * 1.6) {
        unit = unit || track.children[0].getBoundingClientRect().width;
        x -= speed * dt; if (unit && -x >= unit) { x += unit; }
        track.style.transform = "translate3d(" + x + "px,0,0)";
      }
      requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
    window.addEventListener("resize", function () { unit = 0; });
  }
})();
