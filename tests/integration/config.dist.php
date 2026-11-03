<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Template of the config.php which tests/integration/docker/run.sh GENERATES on every provisioning run (from
 * docker/.env and the provisioned site). Do not copy it by hand. No secrets live here: the AI provider settings reach
 * the tests through the environment only.
 */

$testConfiguration = [
	'site'      => [
		'url'  => 'http://localhost:8180',
		'root' => __DIR__ . '/docker/www',
	],
	'docker'    => __DIR__ . '/docker',
	'db'        => [
		'name'     => 'integration',
		'prefix'   => 'test_',
		'rootPass' => 'root',
	],
	'admin'     => ['username' => 'admin', 'password' => 'test'],
	'frontend'  => ['username' => 'reader', 'password' => 'Reader-Passw0rd-E2E'],
	'articleId' => 0,
	'image'     => 'images/aitiny-e2e/sample.png',
	'joomla'    => '',
];
