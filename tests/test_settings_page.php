<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Every setting in settings.json must be on the settings page: the page lists its settings by name, tab by tab,
 * so one added to settings.json alone never shows up (it happened with Count aircraft on the ground in 1.11.0).
 *   php tests/test_settings_page.php [settings page]
 */
$root = dirname(__DIR__);
$settings = json_decode((string) file_get_contents("$root/settings.json"), true)['settings'] ?? [];
$page = (string) file_get_contents($argv[1] ?? "$root/www/settings.php");
// Only the places that put settings on the page count: each tab's airdefender_print_group(...) call. (A name used
// elsewhere, in a script say, doesn't make the setting appear.)
preg_match_all('/<\?php\s+airdefender_print_group\((.*?)\?>/s', $page, $m);
$groups = implode("\n", $m[1]);
$missing = [];
foreach (array_keys($settings) as $key) {
    if (!preg_match("/['\"]" . preg_quote($key, '/') . "['\"]/", $groups)) {
        $missing[] = $key;
    }
}
echo ($missing ? "FAIL: not on the settings page: " . implode(', ', $missing) : "ok:   all " . count($settings) . " settings are on the settings page") . "\n";
echo $missing ? "1 FAILED\n" : "All passed\n";
exit($missing ? 1 : 0);
