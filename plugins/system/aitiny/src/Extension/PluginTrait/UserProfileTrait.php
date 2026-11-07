<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryFileControls;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Model\FormEvent;
use Joomla\CMS\Event\User\AfterDeleteEvent;
use Joomla\CMS\Event\User\AfterSaveEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Event\Event;
use Joomla\Registry\Registry;
use Throwable;

/**
 * The AI Preferences tab of the backend user edit form, the memory file controls, and user deletion.
 *
 * The preferences (spec §3.2) are stored in the user's `params`, so Joomla saves them. The memory file controls (spec
 * §7.2) are in a separate form group, `aitiny_memory_file`, shown only to the user editing their own account, and
 * applied in onUserAfterSave() only when the saved user is the current user (the same "only the owner" rule as the
 * Multi-factor Authentication tab).
 *
 * The same rule applies to the preferences about the user's own data ($ownerPreferences): choosing No deletes that
 * data, so another administrator neither sees nor changes them. Nothing more is needed to keep their stored values when
 * another administrator saves the user: Form::filter() drops every submitted value without a field in the form, and
 * User::bind() merges the submitted `params` into the stored ones (Registry::loadArray()).
 *
 * Requires SidecarAccessTrait, PrivacyTrait and LanguageTrait.
 *
 * @since 3.0.0
 */
trait UserProfileTrait
{
	/**
	 * The preferences of the AI Preferences tab, in the order shown.
	 *
	 * @var   string[]
	 * @since 3.0.0
	 */
	private static array $aiPreferences = [
		'aitiny_overlay', 'aitiny_button', 'aitiny_save', 'aitiny_memory', 'aitiny_siteinfo', 'aitiny_dream',
	];

	/**
	 * The preferences only the user can see and change on their own profile: they are about the user's own data.
	 *
	 * @var   string[]
	 * @since 3.0.0
	 */
	private static array $ownerPreferences = ['aitiny_save', 'aitiny_memory', 'aitiny_siteinfo', 'aitiny_dream'];

	/**
	 * Adds the AI Preferences tab to the backend user edit form (com_users.user).
	 *
	 * Called first thing from onPreprocessForm, for every form. Never throws: a failure is logged, and the user edit
	 * page works without the tab.
	 *
	 * @param   Event  $event  The onContentPrepareForm event.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function addUserProfileForm(Event $event): void
	{
		if (!$event instanceof FormEvent || $event->getForm()->getName() !== 'com_users.user')
		{
			return;
		}

		try
		{
			$this->doAddUserProfileForm($event->getForm(), $event->getData());
		}
		catch (Throwable $e)
		{
			// The message tells why (e.g. a missing table); this code talks only to the database, never to an AI service.
			Logger::warning(
				sprintf('AI Preferences: cannot add the fields to the user edit form: %s: %s', get_class($e), $e->getMessage())
			);
		}
	}

	/**
	 * Handles the saving of a user by themselves: the per-user opt-outs, and the memory file controls of their profile.
	 *
	 * @param   Event  $event  The onUserAfterSave event.
	 *
	 * @return  void
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onUserAfterSave(Event $event): void
	{
		try
		{
			if ($event instanceof AfterSaveEvent)
			{
				$userData = $event->getUser();
				$success  = $event->getSavingResult();
			}
			else
			{
				$userData = $event->getArgument('subject') ?? $event->getArgument(0);
				$success  = $event->getArgument('savingResult') ?? $event->getArgument(2);
			}

			$userId = is_array($userData) ? (int) ($userData['id'] ?? 0) : 0;

			if (!$success || $userId <= 0)
			{
				return;
			}

			// Only the owner sees and changes the preferences about their own data, and the memory file controls.
			$me = $this->getApplication()->getIdentity();

			if (!$me instanceof User || $me->guest || (int) $me->id !== $userId)
			{
				return;
			}

			// "Save conversations" or "Memory" resolving to No deletes that data.
			$optedOut = $this->getSidecarPrivacyData()
				->removeOptedOut($userId, $this->toRegistry($userData['params'] ?? null), $this->params);

			if ($optedOut['conversations'] || $optedOut['memory'])
			{
				Logger::info(sprintf('AI Preferences: applied the opt-outs of user #%d', $userId));
			}

			// Their memory file was just deleted; the controls have nothing left to act on.
			if (!$optedOut['memory'])
			{
				$this->applyMemoryFileControls($userId, $userData['aitiny_memory_file'] ?? null);
			}
		}
		catch (Throwable $e)
		{
			Logger::warning('AI Preferences: cannot apply the AI overlay settings of a saved user: ' . get_class($e));
		}
	}

	/**
	 * Deletes the AI overlay data of a deleted user: conversations, messages, memory file and history, Dream state.
	 *
	 * @param   Event  $event  The onUserAfterDelete event.
	 *
	 * @return  void
	 * @since   3.0.0
	 *
	 * @noinspection PhpUnused
	 */
	public function onUserAfterDelete(Event $event): void
	{
		try
		{
			if ($event instanceof AfterDeleteEvent)
			{
				$userData = $event->getUser();
				$success  = $event->getDeletingResult();
			}
			else
			{
				$userData = $event->getArgument('subject') ?? $event->getArgument(0);
				$success  = $event->getArgument('deletingResult') ?? $event->getArgument(1);
			}

			$userId = is_array($userData) ? (int) ($userData['id'] ?? 0) : 0;

			if (!$success || $userId <= 0)
			{
				return;
			}

			$this->getSidecarPrivacyData()->remove($userId);

			Logger::info(sprintf('Deleted the AI overlay data of deleted user #%d', $userId));
		}
		catch (Throwable $e)
		{
			Logger::warning('Cannot delete the AI overlay data of a deleted user: ' . get_class($e));
		}
	}

	/**
	 * Adds the AI Preferences fields the edited user may have, and the owner's memory file controls.
	 *
	 * @param   Form          $form  The com_users.user form.
	 * @param   object|array  $data  The form data; empty while saving.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function doAddUserProfileForm(Form $form, object|array $data): void
	{
		$app = $this->getApplication();

		if (!$app->isClient('administrator'))
		{
			return;
		}

		$me = $app->getIdentity();

		if (!$me instanceof User || $me->guest || (int) $me->id <= 0)
		{
			return;
		}

		// New users have no preferences yet.
		$userId = $this->getEditedUserId($data);

		if ($userId <= 0)
		{
			return;
		}

		$isOwner = $userId === (int) $me->id;
		$user    = $isOwner ? $me : Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userId);

		if ((int) $user->id !== $userId)
		{
			return;
		}

		$access  = $this->getSidecarAccess($isOwner ? null : $user);
		$visible = $this->getVisibleAIPreferences($access, $isOwner);

		// Memory file controls: the owner only, when they have a memory file or may have one.
		$memory         = $isOwner ? $this->getMemoryRepository()->current($userId) : null;
		$showMemoryFile = $isOwner && ($memory !== null || $access->useMemory());

		if (!in_array(true, $visible, true) && !$showMemoryFile)
		{
			return;
		}

		$xml = simplexml_load_file(__DIR__ . '/../../../forms/user_aitiny.xml');

		if (!$xml instanceof \SimpleXMLElement)
		{
			return;
		}

		foreach ($visible as $name => $show)
		{
			if (!$show)
			{
				$this->removeXmlNodes($xml, '//fields[@name="params"]//field[@name="' . $name . '"]');
			}
		}

		if (!in_array(true, $visible, true))
		{
			$this->removeXmlNodes($xml, '//fields[@name="params"]');
		}

		if (!$showMemoryFile)
		{
			$this->removeXmlNodes($xml, '//fields[@name="aitiny_memory_file"]');
		}
		else
		{
			foreach ($xml->xpath('//fields[@name="aitiny_memory_file"]//field') ?: [] as $field)
			{
				switch ((string) $field['name'])
				{
					case 'content':
						$field['validate_regex']    = MemoryFileControls::formValidationRegex();
						$field['validate_modifier'] = MemoryFileControls::FORM_VALIDATION_MODIFIERS;
						break;

					case 'restore':
						$field['userid'] = (string) $userId;
						break;
				}
			}
		}

		$this->loadLanguage();
		FormHelper::addFieldPrefix('Akeeba\Plugin\System\AITiny\Field');

		$form->load($xml);

		if (!$showMemoryFile)
		{
			return;
		}

		// The current memory file goes in the editor, with its version. Form data bound later (e.g. after a failed save)
		// wins, so the version stays the one the form was first opened with.
		$form->setValue('content', 'aitiny_memory_file', $memory->content ?? '');
		$form->setValue('opened_version', 'aitiny_memory_file', (int) ($memory->id ?? 0));

		$document = $app->getDocument();

		if ($document instanceof HtmlDocument)
		{
			$this->pushSidecarTranslations();
			// The anti-CSRF token for the Reset button's request (what HTMLHelper's form.csrf does).
			$document->addScriptOptions('csrf.token', Session::getFormToken());

			$wam = $document->getWebAssetManager();
			$wam->getRegistry()->addExtensionRegistryFile('plg_system_aitiny');
			$wam->useScript('plg_system_aitiny.memory_profile');
		}
	}

	/**
	 * Which AI Preferences can the user have?
	 *
	 * A preference is shown when the user may use its feature, ignoring the user's own preferences (they are what is
	 * being edited); a master switch which is off hides it. The preferences about the user's own data
	 * ($ownerPreferences) are shown to the user only, never to another administrator editing them.
	 *
	 * @param   SidecarAccess  $access   The edited user's access decisions.
	 * @param   bool           $isOwner  Is the edited user the current user?
	 *
	 * @return  array<string, bool>  Preference => shown.
	 * @since   3.0.0
	 */
	private function getVisibleAIPreferences(SidecarAccess $access, bool $isOwner): array
	{
		$overlay       = $access->overlayFeatureAllowed();
		$conversations = $overlay && $access->conversationsFeatureAllowed();
		$memory        = $overlay && $access->memoryFeatureAllowed();
		$dream         = $conversations && $memory
		                 && (int) $this->params->get('dream_enabled', 0) === 1
		                 && $access->groupAllowed('dream');

		$visible = array_combine(
			self::$aiPreferences,
			[$overlay, $overlay, $conversations, $memory, $memory, $dream]
		);

		if (!$isOwner)
		{
			foreach (self::$ownerPreferences as $name)
			{
				$visible[$name] = false;
			}
		}

		return $visible;
	}

	/**
	 * Applies the memory file controls of the current user's own profile.
	 *
	 * Order: delete, restore, edited content (spec §7.2). New content is only saved when the user may use the memory
	 * file, or already has one; content over MemoryFileControls::CAP is rejected with an error message, keeping the
	 * previous version.
	 *
	 * @param   int    $userId    The saved user.
	 * @param   mixed  $controls  The submitted aitiny_memory_file group.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function applyMemoryFileControls(int $userId, mixed $controls): void
	{
		$app = $this->getApplication();

		if (!is_array($controls) || !$app->isClient('administrator'))
		{
			return;
		}

		// Only the owner: the saved user must be the current user.
		$me = $app->getIdentity();

		if (!$me instanceof User || $me->guest || (int) $me->id !== $userId)
		{
			return;
		}

		$repository = $this->getMemoryRepository();
		$savedUser  = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($userId);
		$maySave    = $this->getSidecarAccess($savedUser)->useMemory() || $repository->current($userId) !== null;
		$content    = $controls['content'] ?? null;
		$opened     = $controls['opened_version'] ?? null;

		$result = (new MemoryFileControls($repository))->apply(
			$userId,
			!empty($controls['delete']),
			is_numeric($controls['restore'] ?? null) ? (int) $controls['restore'] : 0,
			is_string($content) ? $content : null,
			$maySave,
			is_numeric($opened) ? max(0, (int) $opened) : null
		);

		if ($result['tooLong'])
		{
			$this->loadLanguage();
			$app->enqueueMessage(
				Text::sprintf('PLG_SYSTEM_AITINY_SIDECAR_PROFILE_MEMORYFILE_ERR_NOT_SAVED', MemoryFileControls::CAP),
				'error'
			);
		}

		if ($result['overwroteNewer'])
		{
			$this->loadLanguage();
			$app->enqueueMessage(Text::_('PLG_SYSTEM_AITINY_SIDECAR_PROFILE_MEMORYFILE_MSG_OVERWROTE_NEWER'), 'info');
		}

		if ($result['deleted'] || $result['restored'] || $result['saved'])
		{
			Logger::info(
				sprintf(
					'AI Preferences: memory file of user #%d: %s',
					$userId,
					implode(', ', array_keys(array_filter($result)))
				)
			);
		}
	}

	/**
	 * Returns the ID of the user being edited.
	 *
	 * While displaying the form, it is in the form data. While saving, com_users loads the form without data; the
	 * record being saved is then the `id` request variable, the same one FormController::save() uses.
	 *
	 * @param   object|array  $data  The form data.
	 *
	 * @return  int  0 for a new user.
	 * @since   3.0.0
	 */
	private function getEditedUserId(object|array $data): int
	{
		$id = is_array($data) ? ($data['id'] ?? null) : ($data->id ?? null);

		if (is_numeric($id) && (int) $id > 0)
		{
			return (int) $id;
		}

		return max(0, (int) $this->getApplication()->getInput()->getInt('id', 0));
	}

	/**
	 * Removes the XML nodes an XPath query matches.
	 *
	 * @param   \SimpleXMLElement  $xml    The XML document.
	 * @param   string             $xpath  The query.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function removeXmlNodes(\SimpleXMLElement $xml, string $xpath): void
	{
		foreach ($xml->xpath($xpath) ?: [] as $node)
		{
			$dom = dom_import_simplexml($node);

			$dom->parentNode?->removeChild($dom);
		}
	}

	/**
	 * Converts user parameters (JSON string, array or Registry) to a Registry.
	 *
	 * @param   mixed  $params  The parameters.
	 *
	 * @return  Registry
	 * @since   3.0.0
	 */
	private function toRegistry(mixed $params): Registry
	{
		if ($params instanceof Registry)
		{
			return $params;
		}

		if (is_array($params) || is_object($params))
		{
			return new Registry($params);
		}

		try
		{
			return new Registry(is_string($params) && $params !== '' ? $params : '{}');
		}
		catch (Throwable)
		{
			return new Registry();
		}
	}
}
