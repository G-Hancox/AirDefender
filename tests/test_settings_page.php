<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Every setting in settings.json must be on the settings page: the page lists its settings by name, tab by tab,
 * so one added to settings.json alone never shows up (it happened with Count aircraft on the ground in 1.11.0).
 *   php tests/test_settings_page.php
 */
$root = dirname(__DIR__);
$settings = json_decode((string) file_get_contents("$root/settings.json"), true)['settings'] ?? [];
$page = (string) file_get_contents("$root/www/settings.php");
$missing = [];
foreach (array_keys($settings) as $key) {
    if (!preg_match("/['\"]" . preg_quote($key, '/') . "['\"]/", $page)) {
        $missing[] = $key;
    }
}
echo ($missing ? "FAIL: not on the settings page: " . implode(', ', $missing) : "ok:   all " . count($settings) . " settings are on the settings page") . "\n";
echo $missing ? "1 FAILED\n" : "All passed\n";
exit($missing ? 1 : 0);
