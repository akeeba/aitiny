<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Runs INSIDE the php container (mounted read-only at /opt/e2e). Reads a JSON object from STDIN and merges it into
 * the AITiny plugin's parameters (#__extensions.params), recursively, so a nested object such as customactions
 * replaces only the keys it names.
 *
 * Values arrive on STDIN, never on the command line: they include API keys, and a command line shows up in process
 * listings and in the error text of a failed `docker compose exec`.
 *
 *   docker compose exec -T php php /opt/e2e/merge-params.php < overrides.json
 */

require '/var/www/html/configuration.php';

$config    = new JConfig();
$overrides = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);

if (!is_array($overrides))
{
	fwrite(STDERR, "STDIN must hold a JSON object.\n");

	exit(1);
}

$pdo = new PDO(
	sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config->host, $config->db),
	$config->user,
	$config->password,
	[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$table  = $config->dbprefix . 'extensions';
$where  = "`type` = 'plugin' AND `folder` = 'system' AND `element` = 'aitiny'";
$params = $pdo->query("SELECT `params` FROM `$table` WHERE $where")->fetchColumn();

if ($params === false)
{
	fwrite(STDERR, "The AITiny plugin is not installed.\n");

	exit(1);
}

$merged = array_replace_recursive(json_decode($params ?: '{}', true) ?: [], $overrides);

$pdo->prepare("UPDATE `$table` SET `params` = ? WHERE $where")
	->execute([json_encode($merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
