<?php
// Shared look of the staff sign-in, forgot-password and reset-password pages (split screen: hotel photo + sign-in panel).
function auth_shell($title, $heading_html, $sub, $body_html, $back = array("/index.php", "← Back to website")) {
    ?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · Bella Vista Hotel &amp; Events Place</title><meta name="robots" content="noindex"><?= bv_head_tags() ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{--forest:#14281D;--forest2:#1d3a2a;--cream:#F9F6F0;--beige:#F2ECE1;--line:#E5DEC9;--gold:#D4A359;--ochre:#C69244;--ink:#1c2a22;--muted:#6f7a70;--red:#b3392b;--redbg:#fbe9e5;--serif:"Playfair Display",Georgia,serif;--sans:"Plus Jakarta Sans",system-ui,sans-serif}
*{box-sizing:border-box}html,body{height:100%}body{margin:0;font-family:var(--sans);color:var(--ink);background:var(--cream);-webkit-font-smoothing:antialiased}
.split{display:grid;grid-template-columns:1.1fr 1fr;min-height:100vh}
.hero{position:relative;background:#0e1d15 url(/assets/images/login-hero.jpg) center/cover no-repeat;display:flex;align-items:flex-end;min-height:100%}
.hero::before{content:"";position:absolute;inset:0;background:linear-gradient(to top,rgba(10,26,17,.88) 0%,rgba(10,26,17,.45) 38%,rgba(10,26,17,.08) 70%)}
.hero .cap{position:relative;padding:3rem clamp(1.6rem,4vw,3.4rem);color:#fff;max-width:640px}
.tag{display:inline-block;color:var(--gold);font-weight:700;font-size:.72rem;letter-spacing:.28em;border:1px solid rgba(212,163,89,.6);border-radius:99px;padding:.35rem .9rem;margin-bottom:1rem;background:rgba(10,26,17,.35)}
.hero h2{font-family:var(--serif);font-weight:700;font-size:clamp(2rem,3.6vw,3.2rem);line-height:1.08;margin:0;color:#fff}
.panel{background:var(--cream);display:flex;flex-direction:column;justify-content:center;align-items:center;padding:2.5rem 1.5rem;position:relative}
.box{width:100%;max-width:400px}
.logo{margin-bottom:1.2rem}.logo .bvlogo{display:block}.bvlogo .lg-moon{display:none}
.themebtn{position:absolute;top:1rem;right:1rem;width:40px;height:40px;border-radius:50%;border:1px solid var(--line);background:transparent;color:var(--forest);cursor:pointer;display:grid;place-items:center}.themebtn .ti-sun{display:none}
h1{font-family:var(--serif);font-weight:600;font-size:clamp(2rem,3vw,2.6rem);line-height:1.1;color:var(--forest);margin:0 0 .5rem}h1 em{font-style:italic;font-weight:500;color:var(--ochre)}
.sub{color:var(--muted);margin:0 0 1.8rem;font-size:.95rem;font-style:italic}
form{display:grid;gap:1.1rem}label{display:grid;gap:.4rem;font-size:.78rem;font-weight:700;letter-spacing:.04em;color:var(--forest)}
input{width:100%;font:inherit;font-size:.95rem;font-weight:500;color:var(--ink);background:var(--beige);border:1.5px solid var(--line);border-radius:14px;padding:.85rem 1.1rem;outline:0;transition:.2s}
input::placeholder{color:#a3a99c;font-weight:400}input:focus{border-color:var(--gold);background:#fff;box-shadow:0 0 0 4px rgba(212,163,89,.18)}
.pw{position:relative}.pw input{padding-right:4.2rem}.pw button{position:absolute;right:.5rem;top:50%;transform:translateY(-50%);background:none;border:0;color:var(--ochre);font:700 .74rem var(--sans);cursor:pointer;padding:.4rem .6rem}
.go{margin-top:.4rem;border:0;border-radius:99px;background:#14281D;color:#fff;font:600 .98rem var(--sans);padding:.95rem 1.4rem;cursor:pointer;transition:.2s;box-shadow:0 10px 24px rgba(20,40,29,.22)}.go:hover{background:var(--forest2);transform:translateY(-1px)}
.err{background:var(--redbg);color:var(--red);border-radius:12px;padding:.7rem 1rem;font-size:.88rem;font-weight:500;margin-bottom:1rem}
.back{display:inline-block;margin-top:2rem;color:var(--forest);text-decoration:none;font-weight:600;font-size:.88rem}.back:hover{color:var(--ochre)}
.foot{position:absolute;bottom:1.2rem;left:0;right:0;text-align:center;margin:0;font-size:.72rem;color:var(--muted)}
html[data-theme="dark"] .split .panel{background:#000}
html[data-theme="dark"] .split input{background:#161616;border-color:#2a2a2a}html[data-theme="dark"] .split input:focus{background:#1c1c1c;border-color:var(--gold)}
html[data-theme="dark"] .split .go{background:#1f3a2a}html[data-theme="dark"] .split .go:hover{background:#28493a}
@media(max-width:900px){.split{grid-template-columns:1fr;grid-template-rows:230px 1fr}.hero .cap{padding:1.4rem 1.4rem}.hero h2{font-size:1.7rem}.tag{margin-bottom:.6rem}.panel{justify-content:flex-start;padding:2rem 1.5rem 4rem}}

.ok{background:#e6f2ea;color:#1F6B45;border-radius:12px;padding:.7rem 1rem;font-size:.88rem;font-weight:500;margin-bottom:1rem}
.forgot{display:flex;justify-content:flex-end;margin:-.35rem 0 0}.forgot a{color:var(--ochre);font-weight:700;font-size:.8rem;text-decoration:none}.forgot a:hover{text-decoration:underline}
.hint{font-size:.76rem;color:var(--muted);margin:-.3rem 0 0;font-weight:500;letter-spacing:0}
html[data-theme="dark"] .ok{background:#12251a;color:#8fd1ac}
</style><link rel="stylesheet" href="/assets/css/dark.css?v=<?= (int)@filemtime(__DIR__ . "/../assets/css/dark.css") ?>"></head><body>
<div class="split">
<section class="hero" aria-label="Bella Vista Hotel &amp; Events Place"><div class="cap"><span class="tag">STAFF AREA</span><h2>Bella Vista Hotel &amp; Events Place</h2></div></section>
<main class="panel"><?= bv_theme_btn() ?><div class="box">
<div class="logo" aria-hidden="true"><?= bv_logo(64) ?></div>
<h1><?= $heading_html ?></h1><p class="sub"><?= e($sub) ?></p>
<?= $body_html ?>
<a class="back" href="<?= e($back[0]) ?>"><?= e($back[1]) ?></a>
</div><p class="foot">© 2026 Bella Vista Hotel &amp; Events Place</p></main></div>
<script>var p=document.getElementById("pw"),t=document.getElementById("pwt");if(p&&t){t.addEventListener("click",function(){var s=p.type==="password";p.type=s?"text":"password";t.textContent=s?"Hide":"Show";});}</script>
</body></html>
<?php }
