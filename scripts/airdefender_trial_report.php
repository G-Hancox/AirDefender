<?php
/*
 * TRIAL ONLY (predictive branch): totals from the Predictive tracking trial file. Remove before publishing.
 *   php scripts/airdefender_trial_report.php [file]
 */
$file = $argv[1] ?? dirname(__DIR__) . '/trial.csv';
$fh = @fopen($file, 'r');
if (!$fh) { fwrite(STDERR, "No trial file at {$file}\n"); exit(1); }
$head = fgetcsv($fh, 0, ',', '"', '');
$rows = [];
while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) { if (count($r) === count($head)) { $rows[] = array_combine($head, $r); } }
$by = function ($t) use ($rows) { return array_values(array_filter($rows, function ($r) use ($t) { return $r['type'] === $t; })); };
$avg = function ($a) { return $a ? round(array_sum($a) / count($a), 1) : '-'; };
$med = function ($a) { if (!$a) return '-'; sort($a); $n = count($a); return $n % 2 ? $a[intdiv($n, 2)] : ($a[$n / 2 - 1] + $a[$n / 2]) / 2; };
$hits = $by('HIT'); $false = $by('FALSE'); $miss = $by('MISSED'); $cl = $by('CLOSURE'); $passed = $by('PASSED');
$first = $rows ? $rows[0]['time'] : '-'; $last = $rows ? end($rows)['time'] : '-';
echo "Predictive tracking trial: {$first} to {$last}\n\n";
$pred = count($hits) + count($false);
echo "Closed early: {$pred}\n";
echo "  HIT (came inside):        " . count($hits) . ($pred ? ' (' . round(100 * count($hits) / $pred) . '%)' : '') . "\n";
echo "  FALSE (never came inside): " . count($false) . ($pred ? ' (' . round(100 * count($false) / $pred) . '%)' : '') . "\n";
$lead = array_map('intval', array_column($hits, 'lead_s'));
echo "  Seconds gained on a HIT:   average {$avg($lead)}, middle {$med($lead)}, most " . ($lead ? max($lead) : '-') . "\n";
$fc = array_map('floatval', array_column($false, 'closest_nm'));
echo "  FALSE, closest it got:     average {$avg($fc)} NM\n";
echo "\nWatched only (dashed line, never closed early, never came in): " . count($passed) . "\n";
// How far out the ones that came in were first watched: is the watch distance about right?
$bands = [0.5, 1, 1.5, 2, 3];
$sn = array_map('floatval', array_filter(array_column($hits, 'start_nm'), 'strlen'));
$sp = array_map('floatval', array_filter(array_column($passed, 'start_nm'), 'strlen'));
if ($sn || $sp) {
    echo "\nFirst watched (distance past your limit): came in / watched only\n";
    $lo = -1;
    foreach ($bands as $hi) {
        $c = count(array_filter($sn, function ($v) use ($lo, $hi) { return $v > $lo && $v <= $hi + 1e-9; }));
        $w = count(array_filter($sp, function ($v) use ($lo, $hi) { return $v > $lo && $v <= $hi + 1e-9; }));
        echo "  up to {$hi} NM past:  {$c} / {$w}\n";
        $lo = $hi;
    }
}
echo "\nCame inside without closing early first (MISSED): " . count($miss) . "\n";
$why = array_count_values(array_column($miss, 'note')); arsort($why);
foreach ($why as $w => $n) { echo "  {$n} x {$w}\n"; }
if ($cl) {
    $useful = array_filter($cl, function ($r) { return strpos($r['note'], 'useful') === 0; });
    $f = array_filter($cl, function ($r) { return strpos($r['note'], 'false') === 0; });
    echo "\nClosures by Predictive tracking: " . count($cl) . " (useful " . count($useful) . ", false " . count($f) . ")\n";
    echo "  False closures lasted:     average {$avg(array_map('intval', array_column($f, 'duration_s')))} s, middle {$med(array_map('intval', array_column($f, 'duration_s')))} s\n";
} else {
    echo "\nNo closures recorded (Predictive tracking off: shadow mode, or none yet).\n";
}
