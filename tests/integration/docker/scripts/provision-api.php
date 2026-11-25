<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Runs INSIDE the php container (mounted read-only at /opt/e2e). Lets the Joomla API application serve the API test
 * personas, and prints {username: token} for the users named on STDIN, plus the Super User:
 *
 *   echo '{"users": {"apimanager": 6, "apiauthor": 3, "apireader": 2}}' \
 *       | docker compose exec -T php php /opt/e2e/provision-api.php
 *
 * The users must already exist, in the given group. Safe to run again: each run mints new tokens.
 *
 * A user who is not a Super User can only use the API application when ALL FOUR of these hold. Miss one and every
 * request is a 401, which reads like any other refusal:
 *
 *   1. plg_api-authentication_token is enabled: it reads the X-Joomla-Token header.
 *   2. plg_user_token is enabled AND its allowedUserGroups parameter holds the user's group. It defaults to Super Users
 *      only, which is what makes "API token" look like "Super User".
 *   3. The group has "Web Services Login" (core.login.api) on the root asset.
 *   4. The user has a joomlatoken.token seed and joomlatoken.enabled = 1 in #__user_profiles.
 *
 * On Joomla 5.4.11+ / 6.2.1+, AITiny also requires "Access Web Services" (core.api) on the root asset. Only Manager
 * (group 6) is granted it here; Author (3) and Registered (2) are not. Registered is the parent of Author, and Manager
 * descends from neither, so no grant leaks from one persona to another.
 *
 * The token a client sends is not the stored seed but
 * base64_encode("sha256:{userId}:" . hash_hmac('sha256', base64_decode($seed), $siteSecret)).
 *
 * Reference: j5-akeeba/akeebabackup/tests/integration/docker/provision-api.php (relative to the common projects root).
 */

require '/var/www/html/configuration.php';

const SUPER_USER_ID = 1234;

$config  = new JConfig();
$prefix  = $config->dbprefix;
$request = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$users   = $request['users'] ?? [];

$pdo = new PDO(
	sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config->host, $config->db),
	$config->user,
	$config->password,
	[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

// 1. The two token plugins.
$pdo->prepare(
	"UPDATE `{$prefix}extensions` SET `enabled` = 1 WHERE `type` = 'plugin' AND `element` = 'token'"
	. " AND `folder` IN ('user', 'api-authentication')"
)->execute();

// 2. Let the personas' groups hold API tokens.
$statement = $pdo->prepare(
	"SELECT `params` FROM `{$prefix}extensions` WHERE `type` = 'plugin' AND `folder` = 'user' AND `element` = 'token'"
);
$statement->execute();
$tokenParams = json_decode((string) $statement->fetchColumn(), true) ?: [];
$allowed     = (array) ($tokenParams['allowedUserGroups'] ?? [8]);

$tokenParams['allowedUserGroups'] = array_values(array_unique(array_map('intval', [...$allowed, 8, ...array_values($users)])));

$pdo->prepare(
	"UPDATE `{$prefix}extensions` SET `params` = ? WHERE `type` = 'plugin' AND `folder` = 'user' AND `element` = 'token'"
)->execute([json_encode($tokenParams)]);

// 3. Web Services Login for every persona's group; Access Web Services for Manager only (see the top of this file).
$statement = $pdo->prepare("SELECT `rules` FROM `{$prefix}assets` WHERE `name` = 'root.1'");
$statement->execute();
$rules = json_decode((string) $statement->fetchColumn(), true) ?: [];

foreach (array_unique(array_values($users)) as $group)
{
	$rules['core.login.api'][(string) $group] = 1;
}

$rules['core.api']['6'] = 1;

$pdo->prepare("UPDATE `{$prefix}assets` SET `rules` = ? WHERE `name` = 'root.1'")->execute([json_encode($rules)]);

// 4. A token for each persona and the Super User.
$userIds = ['superuser' => SUPER_USER_ID];

foreach (array_keys($users) as $username)
{
	$statement = $pdo->prepare("SELECT `id` FROM `{$prefix}users` WHERE `username` = ?");
	$statement->execute([$username]);
	$id = $statement->fetchColumn();

	if ($id === false)
	{
		fwrite(STDERR, "No such user: $username\n");

		exit(1);
	}

	$userIds[$username] = (int) $id;
}

$tokens = [];

foreach ($userIds as $username => $userId)
{
	$seed = base64_encode(random_bytes(32));

	$pdo->prepare("DELETE FROM `{$prefix}user_profiles` WHERE `user_id` = ? AND `profile_key` LIKE 'joomlatoken.%'")
		->execute([$userId]);

	// Stored raw, not JSON-encoded: plg_user_token writes them with a plain quote(), and the authentication plugin
	// base64_decode()s the column as it is.
	$insert = $pdo->prepare(
		"INSERT INTO `{$prefix}user_profiles` (`user_id`, `profile_key`, `profile_value`, `ordering`) VALUES (?, ?, ?, ?)"
	);
	$insert->execute([$userId, 'joomlatoken.token', $seed, 0]);
	$insert->execute([$userId, 'joomlatoken.enabled', '1', 1]);

	$tokens[$username] =
		base64_encode('sha256:' . $userId . ':' . hash_hmac('sha256', base64_decode($seed), $config->secret));
}

echo json_encode($tokens);
