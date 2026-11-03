<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Turns the site's akeeba-e2e-notices.jsonl (written by config/e2e-prepend.php) into akeeba-e2e-notices-report.md in
 * the site root. Both files live in docker/www, which is git-ignored.
 *
 * Usage: php notices-report.php [path-to-site-root]
 *
 * Notices are grouped by level, message and location. Each group is classified:
 *
 *   OURS     the notice was raised in a file of ours (the path contains "aitiny").
 *   CALLED   it was raised elsewhere (usually Joomla) but our code is in the stack: probably something we called
 *            wrongly, or a deprecated API we still use. These are the ones worth analysing first.
 *   EXTERNAL no AITiny code in the stack. Not ours to fix.
 *
 * The classification is a heuristic, based on file paths only.
 */

$siteRoot = rtrim($argv[1] ?? __DIR__ . '/www', '/');
$logFile  = $siteRoot . '/akeeba-e2e-notices.jsonl';
$report   = $siteRoot . '/akeeba-e2e-notices-report.md';

$isOurs = static fn(string $path): bool => stripos($path, 'aitiny') !== false && !str_contains($path, 'e2e-prepend');

$groups = [];
$total  = 0;

foreach (is_file($logFile) ? file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line)
{
	$entry = json_decode($line, true);

	if (!is_array($entry))
	{
		continue;
	}

	$total++;

	$file  = str_replace('/var/www/html/', '', $entry['file']);
	$class = $isOurs($entry['file']) ? 'OURS' : (array_filter($entry['trace'] ?? [], $isOurs) ? 'CALLED' : 'EXTERNAL');
	$key   = implode('|', [$class, $entry['level'], $entry['message'], $file, $entry['line']]);

	$groups[$key] ??= [
		'class' => $class, 'level' => $entry['level'], 'message' => $entry['message'], 'file' => $file,
		'line'  => $entry['line'], 'count' => 0, 'uris' => [], 'ourFrame' => null,
	];

	$groups[$key]['count']++;
	$groups[$key]['uris'][$entry['uri']] = true;
	$groups[$key]['ourFrame'] ??= current(array_filter($entry['trace'] ?? [], $isOurs)) ?: null;
}

$order = ['OURS' => 0, 'CALLED' => 1, 'EXTERNAL' => 2];

uasort($groups, static fn($a, $b) => [$order[$a['class']], $b['count']] <=> [$order[$b['class']], $a['count']]);

$out   = ["# PHP notices, warnings and deprecations seen during the E2E run", ''];
$out[] = sprintf('%d notice(s), %d distinct.', $total, count($groups));
$out[] = '';

foreach (['OURS' => 'Raised in our code', 'CALLED' => 'Raised elsewhere, with our code in the stack', 'EXTERNAL' => 'External (no AITiny code involved)'] as $class => $title)
{
	$subset = array_filter($groups, static fn($g) => $g['class'] === $class);

	$out[] = sprintf('## %s (%d)', $title, count($subset));
	$out[] = '';

	foreach ($subset as $g)
	{
		$out[] = sprintf('- **%s** x%d `%s:%d`', $g['level'], $g['count'], $g['file'], $g['line']);
		$out[] = '  ' . str_replace("\n", ' ', $g['message']);

		if ($g['ourFrame'])
		{
			$out[] = '  our frame: `' . str_replace('/var/www/html/', '', $g['ourFrame']) . '`';
		}

		$out[] = '  seen on: ' . implode('; ', array_slice(array_keys($g['uris']), 0, 3)) . (count($g['uris']) > 3 ? '; ...' : '');
	}

	$out[] = '';
}

file_put_contents($report, implode("\n", $out));

$counts = array_count_values(array_column($groups, 'class'));

printf(
	"PHP notices: %d total, %d distinct (ours %d, called-from-ours %d, external %d). Report: %s\n",
	$total, count($groups), $counts['OURS'] ?? 0, $counts['CALLED'] ?? 0, $counts['EXTERNAL'] ?? 0, $report
);
