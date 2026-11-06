<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Runs INSIDE the php container (mounted read-only at /opt/e2e). Reads {"username", "type", "ref"} from STDIN and prints
 * an extension-supplied attachment token for that user, signed by the AITiny code deployed on the site with the site's
 * secret: what AITiny puts in a page whose extras name that attachment.
 *
 *   docker compose exec -T php php /opt/e2e/sign-extras.php < request.json
 */

const _JEXEC = 1;

require '/var/www/html/configuration.php';
require '/var/www/html/plugins/system/aitiny/src/Library/Helper/ExtrasSigner.php';

use Akeeba\Plugin\System\AITiny\Library\Helper\ExtrasSigner;

$config  = new JConfig();
$request = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);

$pdo = new PDO(
	sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config->host, $config->db),
	$config->user,
	$config->password,
	[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$statement = $pdo->prepare('SELECT `id` FROM `' . $config->dbprefix . 'users` WHERE `username` = ?');
$statement->execute([$request['username'] ?? '']);
$userId = $statement->fetchColumn();

if ($userId === false)
{
	fwrite(STDERR, "No such user.\n");

	exit(1);
}

echo (new ExtrasSigner($config->secret, (int) $userId))->sign($request['type'], $request['ref']);
