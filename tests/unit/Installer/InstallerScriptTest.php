<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Installer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PlgSystemAitinyInstallerScript;
use ReflectionMethod;

require_once __DIR__ . '/../../../plugins/system/aitiny/aitiny.script.php';

/**
 * The parameter migration the installer script runs on update. Only the pure array transformation is tested here; the
 * database read and write around it need a Joomla site.
 */
final class InstallerScriptTest extends TestCase
{
	public static function renamedActions(): array
	{
		return [
			'friendly'     => ['friendly'],
			'professional' => ['professional'],
			'concise'      => ['concise'],
			'custom'       => ['custom'],
			'alt'          => ['alt'],
			'metagen'      => ['metagen'],
		];
	}

	#[DataProvider('renamedActions')]
	public function testOldCompletionTokensKeyIsMoved(string $action): void
	{
		$migrated = $this->migrate([$action . '_completion_tokens' => '512']);

		$this->assertSame([$action . '_max_completion_tokens' => '512'], $migrated);
	}

	#[DataProvider('renamedActions')]
	public function testExistingNewKeyIsNotOverwritten(string $action): void
	{
		$migrated = $this->migrate(
			[
				$action . '_completion_tokens'     => '512',
				$action . '_max_completion_tokens' => '1024',
			]
		);

		$this->assertSame([$action . '_max_completion_tokens' => '1024'], $migrated);
	}

	public function testUnrelatedKeysAreKept(): void
	{
		$params = [
			'max_completion_tokens'           => '100',
			'gen_max_completion_tokens'       => '200',
			'proofread_max_completion_tokens' => '300',
			'friendly_system_prompt'          => 'Be friendly.',
			'customactions'                   => [
				'customactions0' => ['system_prompt' => 'x', 'max_completion_tokens' => '400'],
			],
		];

		$this->assertSame($params, $this->migrate($params));
	}

	public function testSecondRunChangesNothing(): void
	{
		$once = $this->migrate(['friendly_completion_tokens' => '512', 'alt_completion_tokens' => '64']);

		$this->assertSame($once, $this->migrate($once));
	}

	private function migrate(array $params): array
	{
		return (new ReflectionMethod(PlgSystemAitinyInstallerScript::class, 'migrateParams'))
			->invoke(new PlgSystemAitinyInstallerScript(), $params);
	}
}
