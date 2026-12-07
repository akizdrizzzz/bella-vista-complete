<?php include "auth.php"; require_once __DIR__ . "/../includes/reviews.php";
// Staff side of Guest Ratings & Feedback.
//  * Guests review through the website form (api/reviews.php). A review whose booking reference + email match a real, confirmed booking and whose text is clean
//    is published at once as 'Approved' (Verified Guest). Nothing has to be approved by hand.
//  * Profanity, links, phone numbers and gibberish are refused when the guest submits, so nothing offensive is ever saved. The written comment is optional.
//  * This page is MONITORING only: staff can feature (pin) a review to the front of the home page and write or edit a public reply.
//    There is no Hide and no Delete. (Old rows that were 'Pending' or 'Hidden' before this change can still be put back live with Approve.)
$tabs = array("all" => "All", "approved" => "Approved", "featured" => "Featured", "hidden" => "Hidden", "pending" => "Needs review");
$tab = isset($tabs[get("tab", "all")]) ? get("tab", "all") : "all";
$q = get("q");
$stars = (int)get("stars", "0"); if ($stars < 1 || $stars > 5) { $stars = 0; }   // star filter 1-5 (0 = every rating)

// One small POST form (CSRF token included) for a moderation button.
function rv_form($id, $op, $label, $cls, $from = "", $confirm = "") {
    global $tab, $q, $stars;
    return '<form method="post" action="/admin/reviews.php" class="inl">' . csrf_field()
        . '<input type="hidden" name="id" value="' . (int)$id . '"><input type="hidden" name="op" value="' . e($op) . '"><input type="hidden" name="tab" value="' . e($tab) . '"><input type="hidden" name="q" value="' . e($q) . '"><input type="hidden" name="stars" value="' . (int)$stars . '"><input type="hidden" name="from" value="' . e($from) . '">'
        . '<button class="' . e($cls) . '"' . ($confirm != "" ? ' onclick="return confirm(\'' . e($confirm) . '\')"' : '') . '>' . e($label) . '</button></form>';
}
// The buttons that make sense for a review's current state
function rv_actions($r, $from = "", $sz = " sm") {
    $id = (int)$r["id"]; $h = "";
    if ($r["status"] == "Approved") {
        $h .= $r["is_featured"] ? rv_form($id, "unfeature", "Unfeature", "btn2" . $sz, $from) : rv_form($id, "feature", "Feature", "btng" . $sz, $from);
    } else { $h .= rv_form($id, "approve", "Approve", "btng" . $sz, $from); }   // legacy Pending / Hidden rows only
    return $h;
}
function rv_status_badge($r) {
    $tone = array("Pending" => "amber", "Approved" => "green", "Hidden" => "gray");
    $label = $r["status"] == "Pending" ? "Needs review" : $r["status"];
    return badge($label, isset($tone[$r["status"]]) ? $tone[$r["status"]] : "gray") . ($r["is_featured"] ? ' ' . badge("★ Featured", "gold") : "");
}
// SQL for one review + whether it belongs to a real booking (reference AND email both match)
function rv_select() {
    return "SELECT rv.*, (SELECT r.id FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.booking_code=rv.booking_ref AND LOWER(g.email)=LOWER(rv.guest_email) LIMIT 1) AS res_id FROM reviews rv";
}
function rv_booking_cell($r) {
    if (!review_real_ref($r["booking_ref"])) { return '<span class="muted">No booking</span>'; }
    return $r["res_id"]
        ? '<a class="mono" href="/admin/reservations.php?view=' . (int)$r["res_id"] . '">' . e($r["booking_ref"]) . '</a> ' . badge("Verified", "green")
        : '<span class="mono">' . e($r["booking_ref"]) . '</span> ' . badge("Not matched", "gray");
}
function rv_thumb($r, $size = 44) {
    $u = review_photo_url($r["photo"]);
    return $u != "" ? '<img class="rvthumb" src="' . e($u) . '" alt="Guest photo" width="' . (int)$size . '" height="' . (int)$size . '" loading="lazy">' : '<span class="muted">—</span>';
}
// One review as a right-hand drawer: full text, photo, guest details, public reply form, moderation buttons
function review_drawer($conn, $id) {
    global $tab, $q, $stars;
    $r = mysqli_fetch_assoc(db_query($conn, rv_select() . " WHERE rv.id=?", "i", array($id)));
    if (!$r) { return drawer_frag("GUEST REVIEW", "Not found", "", '<p class="muted">That review no longer exists.</p>'); }
    $flag = review_profanity($r["comment"]);
    $pu = review_photo_url($r["photo"]);
    $body = '<div class="rvstars">' . review_stars($r["rating"]) . '<b class="starnum">' . (int)$r["rating"] . ' / 5</b></div>'
        . ($flag !== "" ? '<p class="flash bad" style="margin-top:.7rem">Possible profanity found in this older review. Check it before approving.</p>' : '')
        . (trim((string)$r["comment"]) !== "" ? '<div class="rvq">' . e($r["comment"]) . '</div>' : '<p class="muted" style="margin-top:.7rem">The guest left a star rating only (no written comment).</p>')
        . ($pu != "" ? '<a href="' . e($pu) . '" target="_blank" rel="noopener"><img class="rvphoto-big" src="' . e($pu) . '" alt="Photo from the guest"></a>' : '')
        . '<dl class="dl"><dt>Guest</dt><dd>' . e($r["guest_name"]) . '</dd><dt>Email</dt><dd><a href="mailto:' . e($r["guest_email"]) . '">' . e($r["guest_email"]) . '</a></dd><dt>Experience</dt><dd>' . e($r["experience_type"]) . '</dd><dt>Booking</dt><dd>' . rv_booking_cell($r) . '</dd><dt>Submitted</dt><dd>' . e(dt_nice($r["created_at"])) . '</dd></dl>'
        . '<h4 style="margin:1.1rem 0 .4rem">Public reply</h4><p class="muted" style="margin:0 0 .5rem">Shown under this review on the website' . ($r["replied_at"] ? ' · last saved ' . e(dt_nice($r["replied_at"])) : '') . '.</p>'
        . '<form method="post" action="/admin/reviews.php" class="f">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$r["id"] . '"><input type="hidden" name="tab" value="' . e($tab) . '"><input type="hidden" name="q" value="' . e($q) . '"><input type="hidden" name="stars" value="' . (int)$stars . '"><input type="hidden" name="from" value="drawer">'
        . '<textarea name="reply" rows="4" maxlength="1000" placeholder="Thank the guest, or answer what they raised…" aria-label="Public reply">' . e((string)$r["admin_reply"]) . '</textarea>'
        . '<div class="actions" style="margin-top:.6rem"><button class="btn sm" name="op" value="reply">' . ($r["admin_reply"] != "" ? "Save reply" : "Post reply") . '</button>' . ($r["admin_reply"] != "" ? '<button class="btn3 sm" name="op" value="unreply" onclick="return confirm(\'Remove the public reply?\')">Remove reply</button>' : '') . '</div></form>';
    return drawer_frag("GUEST REVIEW", $r["guest_name"], rv_status_badge($r), $body, '<div class="actions">' . rv_actions($r, "drawer", "") . '</div>');
}

// ---------------- moderation actions ----------------
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = (int)post("id"); $op = post("op");
    $row = mysqli_fetch_assoc(db_query($conn, "SELECT id, photo FROM reviews WHERE id=?", "i", array($id)));
    $kept = true;
    if (!$row) { flash("That review no longer exists.", false); $kept = false; }
    elseif ($op == "approve") { db_query($conn, "UPDATE reviews SET status='Approved' WHERE id=?", "i", array($id)); flash("Review approved. It is live on the website."); }
    elseif ($op == "feature") { db_query($conn, "UPDATE reviews SET status='Approved', is_featured=1 WHERE id=?", "i", array($id)); flash("Review featured. It appears first in the Reviews section."); }
    elseif ($op == "unfeature") { db_query($conn, "UPDATE reviews SET is_featured=0 WHERE id=?", "i", array($id)); flash("Review is no longer featured."); }
    elseif ($op == "reply") {
        $txt = review_clean_text(isset($_POST["reply"]) ? $_POST["reply"] : "");
        if ($txt === "") { flash("Write a reply first, or use Remove reply.", false); }
        elseif (mb_strlen($txt) > 1000) { flash("Please keep the reply under 1,000 characters.", false); }
        else { db_query($conn, "UPDATE reviews SET admin_reply=?, replied_at=NOW() WHERE id=?", "si", array($txt, $id)); flash("Reply saved. It now shows under the review on the website."); }
    }
    elseif ($op == "unreply") { db_query($conn, "UPDATE reviews SET admin_reply=NULL, replied_at=NULL WHERE id=?", "i", array($id)); flash("Reply removed."); }
    else { flash("Unknown action.", false); $kept = false; }
    $back = array("tab" => isset($tabs[post("tab")]) ? post("tab") : "all");
    if (post("q") != "") { $back["q"] = post("q"); }
    if ((int)post("stars") >= 1 && (int)post("stars") <= 5) { $back["stars"] = (int)post("stars"); }
    if ($kept && post("from") == "drawer") { $back["view"] = $id; }   // keep the drawer open after an action taken inside it
    go("/admin/reviews.php?" . http_build_query($back));
}

if (get("drawer") != "") { header("Content-Type: text/html; charset=utf-8"); echo review_drawer($conn, (int)get("drawer")); exit; }
if (get("view") != "") { $GLOBALS["ADMIN_DRAWER"] = review_drawer($conn, (int)get("view")); }

// ---------------- numbers + list ----------------
$cnt = array("Pending" => 0, "Approved" => 0, "Hidden" => 0); $feat = 0; $replied = 0;
$cq = mysqli_query($conn, "SELECT status, COUNT(*) AS n, SUM(is_featured) AS f, SUM(admin_reply IS NOT NULL AND admin_reply <> '') AS rp FROM reviews GROUP BY status");
while ($c = mysqli_fetch_assoc($cq)) { $cnt[$c["status"]] = (int)$c["n"]; $replied += (int)$c["rp"]; if ($c["status"] == "Approved") { $feat = (int)$c["f"]; } }
$st = review_stats($conn);
$by = array(5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0);
$sq = mysqli_query($conn, "SELECT rating, COUNT(*) AS n FROM reviews GROUP BY rating"); while ($sq && ($x = mysqli_fetch_assoc($sq))) { if (isset($by[(int)$x["rating"]])) { $by[(int)$x["rating"]] = (int)$x["n"]; } }

$where = array(); $types = ""; $params = array();
if ($tab == "pending") { $where[] = "rv.status='Pending'"; }
elseif ($tab == "approved") { $where[] = "rv.status='Approved'"; }
elseif ($tab == "featured") { $where[] = "rv.status='Approved' AND rv.is_featured=1"; }
elseif ($tab == "hidden") { $where[] = "rv.status='Hidden'"; }
if ($stars) { $where[] = "rv.rating=?"; $types .= "i"; $params[] = $stars; }
if ($q != "") { $where[] = "(rv.guest_name LIKE ? OR rv.guest_email LIKE ? OR rv.comment LIKE ? OR rv.booking_ref LIKE ?)"; $like = "%" . $q . "%"; $types .= "ssss"; array_push($params, $like, $like, $like, $like); }
$list = db_query($conn, rv_select() . ($where ? " WHERE " . implode(" AND ", $where) : "") . " ORDER BY rv.created_at DESC, rv.id DESC LIMIT 300", $types, $params);

$items = array("all" => array("All", array_sum($cnt)), "approved" => array("Approved", $cnt["Approved"]), "featured" => array("Featured", $feat), "hidden" => array("Hidden", $cnt["Hidden"]), "pending" => array("Needs review", $cnt["Pending"]));
$extra = array(); if ($q != "") { $extra["q"] = $q; } if ($stars) { $extra["stars"] = $stars; }

admin_head("Reviews", "Verified guests publish straight to the website. Offensive text is blocked before it is saved, so you only monitor: feature the best and reply in public.", '<a class="btn3" href="/index.php#reviews" target="_blank" rel="noopener">' . ic("ext", 14) . ' View on website</a>');
echo '<div class="stats">'
    . stat_card("Average rating", $st["count"] ? e(number_format($st["avg"], 1)) . ' ★' : "—", "From live reviews", "star", "amber")
    . stat_card("Live on website", $cnt["Approved"], "Approved reviews", "check", "", "/admin/reviews.php?tab=approved")
    . stat_card("Older, not live", $cnt["Pending"] + $cnt["Hidden"], "Pending or hidden before this update", "hour", "amber", "/admin/reviews.php?tab=hidden")
    . stat_card("Featured", $feat, $replied . " with a public reply", "star", "blue", "/admin/reviews.php?tab=featured") . '</div>';
// star filter 1-5 (works together with the tabs and the search)
$sf = '<div class="tabs sfil" role="group" aria-label="Filter by stars"><a href="' . e("/admin/reviews.php?" . http_build_query(array_merge(array("tab" => $tab), $q != "" ? array("q" => $q) : array()))) . '" class="' . ($stars ? "" : "on") . '">All stars</a>';
for ($n = 5; $n >= 1; $n--) { $sf .= '<a href="' . e("/admin/reviews.php?" . http_build_query(array_merge(array("tab" => $tab, "stars" => $n), $q != "" ? array("q" => $q) : array()))) . '" class="' . ($stars == $n ? "on" : "") . '">' . $n . ' ★ <em>' . (int)$by[$n] . '</em></a>'; }
echo '<div class="bar">' . tabs("/admin/reviews.php", $items, $tab, "tab", $extra) . '<span class="grow"></span>' . search_box($q, "Search name, email, booking or review", array("tab" => $tab) + ($stars ? array("stars" => $stars) : array())) . '</div>';
echo '<div class="bar">' . $sf . '</div>';
echo '<div class="card tcard"><div class="scrollx">';
if (!mysqli_num_rows($list)) { echo empty_state($q != "" || $stars ? "No matching reviews" : "No " . ($tab == "all" ? "" : $tabs[$tab] . " ") . "reviews", $q != "" || $stars ? "Try a different search or rating." : "Guest reviews from the website appear here.", "star"); }
else {
    echo '<table class="t"><thead><tr><th>Photo</th><th>Guest</th><th>Rating</th><th>Review</th><th>Booking</th><th>Submitted</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    while ($r = mysqli_fetch_assoc($list)) {
        $url = "/admin/reviews.php?" . http_build_query(array("drawer" => $r["id"], "tab" => $tab, "q" => $q, "stars" => $stars));
        $flag = $r["status"] == "Pending" && review_profanity($r["comment"]) !== "";
        echo '<tr' . row_drawer($url) . '><td>' . rv_thumb($r) . '</td><td><b>' . e($r["guest_name"]) . '</b><small>' . e($r["guest_email"]) . '</small><small>' . e($r["experience_type"]) . '</small></td><td class="nowrap">' . review_stars($r["rating"]) . '<span class="starnum">' . (int)$r["rating"] . '</span></td>'
            . '<td class="rvtxt">' . (trim((string)$r["comment"]) !== "" ? e(mb_strimwidth(preg_replace('/\s+/', " ", $r["comment"]), 0, 120, "…")) : '<span class="muted">Rating only</span>') . ($r["admin_reply"] != "" ? '<small>' . badge("Replied", "blue") . '</small>' : '') . '</td><td>' . rv_booking_cell($r) . '</td><td class="nowrap">' . e(date_nice($r["created_at"])) . '</td><td>' . rv_status_badge($r) . ($flag ? '<small>' . badge("Possible profanity", "red") . '</small>' : '') . '</td>'
            . '<td><div class="racts">' . rv_actions($r) . '</div></td></tr>';
    }
    echo '</tbody></table>';
}
echo '</div></div>';
admin_foot();
