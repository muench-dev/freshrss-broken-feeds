<?php
declare(strict_types=1);

namespace BrokenFeeds\Tests;

use FilesystemIterator;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

if (PHP_SAPI !== 'cli') {
	exit(1);
}

function check(bool $ok, string $message): void {
	if (!$ok) {
		throw new RuntimeException($message);
	}
}

/** @param array<string,mixed> $values */
function config(string $dir, array $values): void {
	file_put_contents($dir . '/config.php', '<?php return ' . var_export($values, true) . ';');
}

function request(string $address, string $query, int $status = 200): string {
	$curl = curl_init("http://$address/i/?$query");
	if ($curl === false) {
		throw new RuntimeException('Cannot initialise cURL');
	}
	curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_PROXY => '']);
	$html = curl_exec($curl);
	$actual = curl_getinfo($curl, CURLINFO_HTTP_CODE);
	if (!is_string($html) || $actual !== $status) {
		$detail = is_string($html) ? substr(strip_tags($html), 0, 500) : curl_error($curl);
		throw new RuntimeException("$query: expected $status, got $actual $detail");
	}
	return $html;
}

$standalone = is_dir(dirname(__DIR__) . '/xExtension-BrokenFeeds');
$root = $standalone ? dirname(__DIR__) : dirname(__DIR__, 3);
$extensions = $standalone ? $root : $root . '/Extensions';
require $root . '/freshrss/app/SQL/install.sql.sqlite.php';
$dir = sys_get_temp_dir() . '/broken-feeds-' . bin2hex(random_bytes(8));
$home = $dir . '/users/alice';
$server = null;
mkdir($dir, 0700);
try {
	mkdir($dir . '/cache');
	mkdir($dir . '/favicons');
	mkdir($dir . '/tokens');
	mkdir($dir . '/users/_', 0700, true);
	mkdir($home);
	touch($dir . '/applied_migrations.txt');
	$settings = ['default_user' => 'alice', 'db' => ['type' => 'sqlite'], 'salt' => bin2hex(random_bytes(16)), 'auth_type' => 'none'];
	config($dir, $settings);
	config($home, ['language' => 'en']);
	$db = new PDO('sqlite:' . $home . '/db.sqlite');
	$schema = $GLOBALS['SQL_CREATE_TABLES'];
	if (!is_string($schema)) {
		throw new RuntimeException('Missing SQLite schema');
	}
	$db->exec($schema);
	$db->exec("INSERT OR REPLACE INTO category (id, name) VALUES (1, 'News'), (2, 'Art &amp; science')");
	$db->exec("INSERT INTO feed (id, category, name, url, error, ttl) VALUES
		(1, 1, 'Healthy', 'https://example.org/a', 0, 0),
		(2, 1, 'Legacy', 'https://example.org/b', 1, 0),
		(3, 1, 'Earlier', 'https://example.org/c', 1700000000, 0),
		(4, 2, 'Muted &lt;news&gt;', 'https://example.org/d', 1750000000, -3600)");

	$socket = stream_socket_server('tcp://127.0.0.1:0');
	if ($socket === false || !is_string($address = stream_socket_get_name($socket, false))) {
		throw new RuntimeException('Cannot allocate a local port');
	}
	fclose($socket);
	$server = proc_open([PHP_BINARY, '-d', 'opcache.enable_cli=0', '-d', 'session.save_path=' . $dir, '-S', $address, '-t', $root . '/freshrss/p'],
		[2 => ['file', $dir . '/server.log', 'a']], $pipes, $root,
		array_replace(getenv(), ['DATA_PATH' => $dir, 'THIRDPARTY_EXTENSIONS_PATH' => $extensions]));
	for ($i = 0; $i < 100; $i++) {
		$client = @stream_socket_client("tcp://$address");
		if ($client !== false) {
			fclose($client);
			break;
		}
		usleep(20000);
	}

	$route = 'c=brokenFeeds';
	check(!str_contains(request($address, 'c=subscription'), $route), 'Disabled menu item');
	request($address, $route, 404);
	$enabled = ['language' => 'en', 'extensions_enabled' => ['Broken Feeds' => true]];
	config($home, $enabled);
	check(substr_count(request($address, 'c=subscription'), 'c=brokenFeeds">Broken feeds</a>') === 1, 'Gear menu link');
	$html = request($address, $route);
	check(str_contains($html, 'Broken feeds (3)') && substr_count($html, '<table') === 1, 'Single list with count');
	check(str_contains($html, 'Art &amp; science') && !str_contains($html, 'Healthy'), 'Category and error filter');
	check(preg_match('/Muted &lt;news&gt;.*Earlier.*Legacy.*Unknown/s', $html) === 1, 'Escaping, order and unknown date');
	check(substr_count($html, '<time datetime=') === 2, 'Only real timestamps');
	check(substr_count($html, 'No details available for this failure') === 3, 'Missing log');
	preg_match_all('/class="btn btn-icon-text" href="[^"]*\?(c=subscription&amp;a=feed&amp;id=(\d+)&amp;from=brokenFeeds)"/', $html, $buttons);
	check($buttons[2] === ['4', '3', '2'] && substr_count($html, 'Feed settings</a>') === 3, 'Visible feed settings buttons');
	preg_match_all('/<a href="[^"]*c=subscription&amp;a=feed&amp;id=(\d+)/', $html, $links);
	check($links[1] === ['4', '3', '2'], 'Feed settings links');

	$log = $home . '/log.txt';
	$warning = static fn (int $time, string $message): string => '[' . date('r', $time) . "] [warning] --- $message\n";
	file_put_contents($log,
		$warning(1699999999, 'cURL error 28: private-token [https://example.org/c]') .
		$warning(1750000000, 'Retrieved unsupported status code "404" [https://example.org/d]') .
		$warning(1750000000, 'HTTP 429 Too Many Requests! [https://example.org/different]') .
		$warning(1750000000, '<script>private-token</script> [https://example.org/b]'));
	$html = request($address, $route);
	check(str_contains($html, 'HTTP 404 — Feed not found') && str_contains($html, 'cURL 28 — The request timed out'), 'Failure reasons');
	check(!str_contains($html, 'private-token') && !str_contains($html, 'HTTP 429'), 'No log text or partial URL matches');
	$form = request($address, html_entity_decode($buttons[1][0]));
	check(str_contains($form, 'id="feed_update" data-feed-id="4"') && str_contains($form, 'HTTP 404 — Feed not found')
		&& str_contains($form, '← Broken feeds'), 'Button opens native form with reason and return link');
	check(!str_contains(request($address, 'c=subscription&a=feed&id=4'), '← Broken feeds'), 'Ordinary settings unchanged');

	$db->exec('UPDATE feed SET error=1750000100 WHERE id=4');
	file_put_contents($log, $warning(1750000100, 'private-token [https://example.org/d]'), FILE_APPEND);
	$html = request($address, $route);
	check(substr_count($html, 'No details available for this failure') === 2 && !str_contains($html, 'HTTP 404')
		&& !str_contains($html, 'private-token'), 'Stale and unrecognised reasons suppressed');
	file_put_contents($log, $warning(1750000100, 'HTML+XPath Web scraping failed for [https://example.org/d]'), FILE_APPEND);
	config($home, ['language' => 'de'] + $enabled);
	check(str_contains(request($address, $route), 'Feed-Einträge konnten nicht mit XPath ausgelesen werden'), 'German XPath explanation');
	config($home, $enabled);

	config($dir, ['auth_type' => 'form', 'allow_anonymous' => true] + $settings);
	request($address, $route, 403);
	$other = $dir . '/users/bob';
	mkdir($other);
	config($other, ['language' => 'de'] + $enabled);
	(new PDO('sqlite:' . $other . '/db.sqlite'))->exec($schema);
	config($dir, ['default_user' => 'bob'] + $settings);
	check(str_contains(request($address, $route), 'Fehlerhafte Feeds (0)'), 'Separate account and German translation');
	config($dir, $settings);

	$db->exec('UPDATE feed SET error=0 WHERE id=4');
	$html = request($address, $route);
	check(str_contains($html, 'Broken feeds (2)') && !str_contains($html, 'Muted &lt;news&gt;'), 'Recovered feed removed');
	$db->exec('UPDATE feed SET error=0');
	$html = request($address, $route);
	check(str_contains($html, 'No feeds have update errors.') && !str_contains($html, '<table'), 'Empty list');
	config($home, ['language' => 'en']);
	check(!str_contains(request($address, 'c=subscription'), $route), 'Menu after deactivation');
	request($address, $route, 404);
	echo "Broken Feeds: activation, list, recovery, translations and access passed\n";
} catch (Throwable $e) {
	fwrite(STDERR, substr((string)@file_get_contents($dir . '/server.log'), -1200));
	throw $e;
} finally {
	if (is_resource($server)) {
		proc_terminate($server);
		proc_close($server);
	}
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
		if ($file instanceof SplFileInfo) {
			$file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
		}
	}
	rmdir($dir);
}
