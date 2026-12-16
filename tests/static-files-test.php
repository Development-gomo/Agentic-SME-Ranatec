<?php
/**
 * Fast agent files (Ranatec_Agent_Static_Files): the plugin only writes, replaces or deletes files it wrote itself.
 * Runs against a temporary web root with a fake HTTP check (each case sets what the URL check returns).
 * Usage: php tests/static-files-test.php <empty-temp-dir>. Prints PASS/FAIL lines.
 */
$root = rtrim($argv[1], '/') . '/';
define('ABSPATH', $root);
require __DIR__ . '/wp-stubs.php';
mkdir($root . '.well-known', 0755, true);

function insert_with_markers($file, $marker, $lines) {
    $t = is_file($file) ? file_get_contents($file) : '';
    $t = preg_replace("/# BEGIN $marker.*?# END $marker\n?/s", '', $t);
    return file_put_contents($file, $t . "# BEGIN $marker\n" . implode("\n", $lines) . "\n# END $marker\n") !== false;
}
function home_url($p = '') { return 'https://ranatec.example' . $p; }
// The fake URL check: 'ok' answers with the file on disk and the plugin's headers; any number is that HTTP status.
$GLOBALS['http'] = 'ok';
function wp_remote_get($url, $args = []) {
    $rel = ltrim(parse_url($url, PHP_URL_PATH), '/');
    if ($GLOBALS['http'] !== 'ok') return ['code' => (int) $GLOBALS['http'], 'body' => 'Service Unavailable', 'headers' => ['content-type' => 'text/html']];
    $type = Ranatec_Agent_Static_Files::FILES[$rel][1];
    return ['code' => 200, 'body' => (string) @file_get_contents(ABSPATH . $rel), 'headers' => ['content-type' => $type, 'access-control-allow-origin' => '*', 'cache-control' => 'public, max-age=3600']];
}
function wp_remote_retrieve_response_code($r) { return $r['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function wp_remote_retrieve_header($r, $h) { return $r['headers'][strtolower($h)] ?? ''; }

require dirname(__DIR__) . '/ranatec-api/ranatec-api.php';
$ok = function ($n, $c, $i = '') { echo ($c ? 'PASS ' : 'FAIL ') . $n . ($i !== '' ? " ($i)" : '') . "\n"; };
$state = fn($rel) => Ranatec_Agent_Static_Files::status()['files'][$rel]['state'] ?? null;
$ours = Ranatec_Agent_API::render_static('llms.txt');

// 1. Codex's case: a site-owned llms.txt is already there, and the URL check fails (HTTP 503)
file_put_contents($root . 'llms.txt', "# the site's own llms.txt\n");
$GLOBALS['http'] = 503;
Ranatec_Agent_Static_Files::publish();
$ok('an existing file the plugin did not write is never overwritten', file_get_contents($root . 'llms.txt') === "# the site's own llms.txt\n" && $state('llms.txt') === 'site');
$ok('…and not deleted when the URL check fails', is_file($root . 'llms.txt'));
$ok('a new file whose URL check fails (503) is removed again, so PHP serves the URL', !is_file($root . 'ai.txt') && $state('ai.txt') === 'php');
$ok('nothing is recorded as owned after failed checks', Ranatec_Agent_Static_Files::owned() === []);

// 2. Working check: the plugin writes its own files; the site's llms.txt still stays
$GLOBALS['http'] = 'ok';
Ranatec_Agent_Static_Files::publish();
$ok('files the plugin may write are published and verified', $state('ai.txt') === 'static' && $state('api-catalog.json') === 'static' && $state('.well-known/api-catalog') === 'static');
$ok('the site-owned llms.txt is still untouched', file_get_contents($root . 'llms.txt') === "# the site's own llms.txt\n" && $state('llms.txt') === 'site');
$ok('ownership is recorded with a checksum of what was written', isset(Ranatec_Agent_Static_Files::owned()['ai.txt']) && !isset(Ranatec_Agent_Static_Files::owned()['llms.txt']));

// 3. Once the site owner removes their file, the plugin can take the URL over
unlink($root . 'llms.txt');
Ranatec_Agent_Static_Files::publish();
$ok('after the site file is gone, the plugin publishes its own', $state('llms.txt') === 'static' && file_get_contents($root . 'llms.txt') === $ours);

// 4. The owner edits a file the plugin wrote: from then on it is theirs
file_put_contents($root . 'ai.txt', "# edited by the site owner\n");
Ranatec_Agent_Static_Files::publish();
$ok('a plugin file the owner changed is no longer overwritten', file_get_contents($root . 'ai.txt') === "# edited by the site owner\n" && $state('ai.txt') === 'site');

// 5. An owned file whose check later fails is removed (PHP serves the current content); others stay
$GLOBALS['http'] = 503;
Ranatec_Agent_Static_Files::publish();
$ok('an owned file whose check fails is removed', !is_file($root . 'llms.txt') && $state('llms.txt') === 'php');
$ok('…while the owner-edited file is kept', file_get_contents($root . 'ai.txt') === "# edited by the site owner\n");

// 6. Deactivation / switch off: only the plugin's own unchanged files go
$GLOBALS['http'] = 'ok';
Ranatec_Agent_Static_Files::publish();
Ranatec_Agent_Static_Files::remove();
$ok('deactivation removes the plugin\'s own files', !is_file($root . 'llms.txt') && !is_file($root . 'api-catalog.json') && !is_file($root . '.well-known/api-catalog'));
$ok('…and keeps the site owner\'s file', file_get_contents($root . 'ai.txt') === "# edited by the site owner\n");

// 7. Upgrade from 1.4.0–1.5.3 (no ownership record): only files the last run verified as static are adopted
unlink($root . 'ai.txt');
file_put_contents($root . 'llms.txt', $ours);
file_put_contents($root . 'llms-full.txt', "# someone else's\n");
unset($GLOBALS['wp_options']['ranatec_api_static_owned']);
$GLOBALS['wp_options']['ranatec_api_static_status'] = ['files' => ['llms.txt' => ['state' => 'static'], 'llms-full.txt' => ['state' => 'php', 'reason' => 'x']]];
$o = Ranatec_Agent_Static_Files::owned();
$ok('upgrade: a file verified as the plugin\'s is adopted, others are not', isset($o['llms.txt']) && !isset($o['llms-full.txt']));
Ranatec_Agent_Static_Files::publish();
$ok('upgrade: the unverified file is left untouched', file_get_contents($root . 'llms-full.txt') === "# someone else's\n" && $state('llms-full.txt') === 'site');
