<?php
// Sends a CSV file that Excel opens directly (UTF-8 with BOM, so the peso sign and names with accents look right).
// $rows is a list of arrays; numbers stay numbers, text that starts with = + - @ is made safe so Excel never runs it as a formula.
function csv_send($filename, $headers, $rows) {
    while (ob_get_level() > 0) { ob_end_clean(); }
    header("Content-Type: text/csv; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"" . $filename . "-" . date("Y-m-d") . ".csv\"");
    header("Cache-Control: no-store");
    $out = fopen("php://output", "w"); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $r) {
        $line = array();
        foreach ($r as $v) {
            if (is_int($v) || is_float($v)) { $line[] = is_float($v) ? number_format($v, 2, ".", "") : $v; }
            else { $v = (string)$v; $line[] = ($v != "" && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v; }
        }
        fputcsv($out, $line);
    }
    fclose($out); exit;
}
function csv_button($href) { return '<a class="btn3" href="' . e($href) . '">' . ic("download", 15) . ' CSV</a>'; }
