<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Extension;

use Akeeba\Plugin\System\AITiny\Extension\PluginTrait\UserProfileTrait;
use Akeeba\Plugin\System\AITiny\Library\Dream\DreamStateRepository;
use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryRepository;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\ConversationRepository;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\PrivacyData;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\UserContext;
use Akeeba\Plugin\System\AITiny\Tests\Unit\Support\SqliteTestCase;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\Event;
use Joomla\Registry\Registry;

/**
 * The preferences about a user's own data (Save conversations, Memory, site details, Dream) are the owner's alone:
 * another administrator neither sees them nor, by saving the user, applies them.
 */
final class UserProfileTraitTest extends SqliteTestCase
{
	private const ADMIN = 100;

	private const ALICE = 101;

	private object $plugin;

	private ConversationRepository $conversations;

	private MemoryRepository $memory;

	protected function setUp(): void
	{
		parent::setUp();

		$this->conversations = new ConversationRepository($this->db, $this->clock());
		$this->memory        = new MemoryRepository($this->db, $this->clock());

		$this->plugin = new class($this->db) {
			use UserProfileTrait;

			public Registry $params;

			public int $currentUserId = 0;

			public function __construct(private DatabaseInterface $db)
			{
				$this->params = new Registry(['dream_enabled' => 1]);
			}

			public function getApplication(): object
			{
				return new class($this->currentUserId) {
					public function __construct(private int $userId)
					{
					}

					public function getIdentity(): User
					{
						return new User($this->userId);
					}

					public function isClient(string $client): bool
					{
						return $client === 'administrator';
					}
				};
			}

			public function getSidecarPrivacyData(): PrivacyData
			{
				return new PrivacyData(
					new ConversationRepository($this->db),
					new MemoryRepository($this->db),
					new DreamStateRepository($this->db)
				);
			}

			public function visible(SidecarAccess $access, bool $isOwner): array
			{
				return $this->getVisibleAIPreferences($access, $isOwner);
			}
		};

		$id = $this->conversations->create(self::ALICE, 'Mine');
		$this->conversations->addMessage($id, self::ALICE, 'user', 'Hello');
		$this->memory->save(self::ALICE, '# Memory', 'seed');
	}

	public function testAnotherAdministratorSavingTheUserAppliesNoOptOut(): void
	{
		$this->plugin->currentUserId = self::ADMIN;

		$this->plugin->onUserAfterSave($this->afterSave(self::ALICE, ['aitiny_save' => '0', 'aitiny_memory' => '0']));

		$this->assertSame(1, $this->rowCount('#__aitiny_conversations'), 'Another administrator deleted the conversations');
		$this->assertSame(1, $this->rowCount('#__aitiny_memory'), 'Another administrator deleted the memory file');
	}

	public function testTheOwnerSavingAppliesTheirOptOuts(): void
	{
		$this->plugin->currentUserId = self::ALICE;

		$this->plugin->onUserAfterSave($this->afterSave(self::ALICE, ['aitiny_save' => '0', 'aitiny_memory' => '0']));

		$this->assertSame(0, $this->rowCount('#__aitiny_conversations'));
		$this->assertSame(0, $this->rowCount('#__aitiny_memory'));
	}

	public function testOwnDataPreferencesAreShownToTheOwnerOnly(): void
	{
		$access = new SidecarAccess(
			new Registry(['dream_enabled' => 1]),
			new UserContext(self::ALICE, 'Alice', [8], true, new Registry(), fn(int $level): bool => true)
		);

		$this->assertSame(
			[
				'aitiny_overlay' => true, 'aitiny_button' => true, 'aitiny_save' => true, 'aitiny_memory' => true,
				'aitiny_siteinfo' => true, 'aitiny_dream' => true,
			],
			$this->plugin->visible($access, true)
		);
		$this->assertSame(
			[
				'aitiny_overlay' => true, 'aitiny_button' => true, 'aitiny_save' => false, 'aitiny_memory' => false,
				'aitiny_siteinfo' => false, 'aitiny_dream' => false,
			],
			$this->plugin->visible($access, false)
		);
	}

	/**
	 * An onUserAfterSave event as Joomla 4's generic event, with the saved user's data as com_users passes it.
	 */
	private function afterSave(int $userId, array $params): Event
	{
		return new Event(
			'onUserAfterSave',
			[
				'subject'      => ['id' => $userId, 'params' => json_encode($params)],
				'isNew'        => false,
				'savingResult' => true,
				'errorMessage' => '',
			]
		);
	}
}
