<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Extension;

use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\HousekeepingTrait;
use Akeeba\Plugin\System\AITiny\Library\Dream\DreamStateRepository;
use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryRepository;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\ConversationRepository;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\TempImageStore;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\SqliteTestCase;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\Event;
use Joomla\Registry\Registry;

/**
 * Switching a feature off deletes its stored data (spec §9); expired temporary images are deleted.
 */
final class HousekeepingTraitTest extends SqliteTestCase
{
	private object $plugin;

	protected function setUp(): void
	{
		parent::setUp();

		$this->plugin = new class($this->db) {
			use HousekeepingTrait;

			public Registry $params;

			public function __construct(private DatabaseInterface $db)
			{
				$this->params = new Registry();
			}

			public function getConversationRepository(): ConversationRepository
			{
				return new ConversationRepository($this->db);
			}

			public function getMemoryRepository(): MemoryRepository
			{
				return new MemoryRepository($this->db);
			}

			public function getDreamStateRepository(): DreamStateRepository
			{
				return new DreamStateRepository($this->db);
			}
		};

		$conversations = new ConversationRepository($this->db);
		$id            = $conversations->create(1, 'Chat');
		$conversations->addMessage($id, 1, 'user', 'Hi');
		(new MemoryRepository($this->db))->save(1, 'Memory', 'seed');
		(new DreamStateRepository($this->db))->acquireLock(1, 60);
	}

	public function testExpiredTemporaryImagesOfEveryUserAreDeleted(): void
	{
		$baseDir = sys_get_temp_dir() . '/aitiny_housekeeping_' . bin2hex(random_bytes(6));

		try
		{
			$store = new TempImageStore($baseDir, 7);
			$token = $store->put('x', 'png');
			touch($store->path($token), time() - 2 * 86400);

			$this->plugin->purgeExpiredTemporaryImages($baseDir);

			$this->assertNull($store->path($token));
			$this->assertDirectoryDoesNotExist($baseDir . '/aitiny_sidecar/7', 'The emptied user folder was kept');
		}
		finally
		{
			TempImageStore::deleteUserFolder($baseDir, 7);

			foreach (['/aitiny_sidecar/.gc', '/aitiny_sidecar/index.html'] as $file)
			{
				@unlink($baseDir . $file);
			}

			@rmdir($baseDir . '/aitiny_sidecar');
			@rmdir($baseDir);
		}
	}

	public function testTemporaryImagesHousekeepingNeverThrows(): void
	{
		$this->plugin->purgeExpiredTemporaryImages(sys_get_temp_dir() . '/aitiny_does_not_exist_' . bin2hex(random_bytes(6)));

		$this->addToAssertionCount(1);
	}

	public function testNothingIsDeletedWhileTheFeaturesAreOn(): void
	{
		$this->plugin->purgeDisabledFeatures();

		$this->assertSame([1, 1, 1, 1], $this->counts());
	}

	public function testSavingConversationsOffDeletesConversations(): void
	{
		$this->plugin->params->set('conversations_save', 0);

		$this->plugin->purgeDisabledFeatures();

		$this->assertSame([0, 0, 1, 1], $this->counts());
	}

	public function testMemoryOffDeletesMemoryAndDreamState(): void
	{
		$this->plugin->purgeDisabledFeatures(new Registry(['memory_enabled' => '0']));

		$this->assertSame([1, 1, 0, 0], $this->counts());
	}

	public function testItNeverThrows(): void
	{
		$this->db->setQuery('DROP TABLE jos_aitiny_messages')->execute();

		$this->plugin->purgeDisabledFeatures(new Registry(['conversations_save' => 0, 'memory_enabled' => 0]));

		// The memory part still ran.
		$this->assertSame(0, $this->rowCount('#__aitiny_memory'));
	}

	public function testSavingThePluginOptionsUsesTheSavedOptions(): void
	{
		$this->plugin->onExtensionAfterSave(
			new Event(
				'onExtensionAfterSave',
				[
					'context' => 'com_plugins.plugin',
					'subject' => (object) [
						'type'    => 'plugin',
						'folder'  => 'system',
						'element' => 'aitiny',
						'params'  => '{"conversations_save":"0","memory_enabled":"1"}',
					],
				]
			)
		);

		$this->assertSame([0, 0, 1, 1], $this->counts());
	}

	public function testSavingAnotherExtensionDoesNothing(): void
	{
		$this->plugin->onExtensionAfterSave(
			new Event(
				'onExtensionAfterSave',
				[
					'context' => 'com_plugins.plugin',
					'subject' => (object) [
						'type'    => 'plugin',
						'folder'  => 'system',
						'element' => 'other',
						'params'  => '{"conversations_save":"0","memory_enabled":"0"}',
					],
				]
			)
		);

		$this->assertSame([1, 1, 1, 1], $this->counts());
	}

	/**
	 * @return int[]  Rows in conversations, messages, memory, dream state.
	 */
	private function counts(): array
	{
		return array_map(
			[$this, 'rowCount'],
			['#__aitiny_conversations', '#__aitiny_messages', '#__aitiny_memory', '#__aitiny_dream_state']
		);
	}
}
