--
-- @package   AITiny
-- @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
-- @license   GNU General Public License version 3, or later
--

-- SQLite version of plugins/system/aitiny/sql/install/mysql/install.sql, for the unit tests. Keep the two in sync.

CREATE TABLE IF NOT EXISTS `#__aitiny_conversations` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `user_id` INTEGER NOT NULL DEFAULT 0,
  `title` TEXT NOT NULL DEFAULT '',
  `options` TEXT NOT NULL,
  `created` TEXT NOT NULL,
  `modified` TEXT NOT NULL,
  `dream_watermark` INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS `#__aitiny_conversations_idx_user_modified` ON `#__aitiny_conversations` (`user_id`, `modified`);
CREATE INDEX IF NOT EXISTS `#__aitiny_conversations_idx_modified` ON `#__aitiny_conversations` (`modified`);

CREATE TABLE IF NOT EXISTS `#__aitiny_messages` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `conversation_id` INTEGER NOT NULL DEFAULT 0,
  `role` TEXT NOT NULL DEFAULT '',
  `content` TEXT NOT NULL,
  `attachments` TEXT NOT NULL,
  `created` TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS `#__aitiny_messages_idx_conversation` ON `#__aitiny_messages` (`conversation_id`, `id`);

CREATE TABLE IF NOT EXISTS `#__aitiny_memory` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `user_id` INTEGER NOT NULL DEFAULT 0,
  `content` TEXT NOT NULL,
  `source` TEXT NOT NULL DEFAULT '',
  `created` TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS `#__aitiny_memory_idx_user` ON `#__aitiny_memory` (`user_id`, `id`);

CREATE TABLE IF NOT EXISTS `#__aitiny_dream_state` (
  `user_id` INTEGER NOT NULL PRIMARY KEY,
  `last_run` TEXT NULL DEFAULT NULL,
  `lock_until` TEXT NULL DEFAULT NULL
);

-- Core tables the Library code reads, reduced to the columns it uses.
CREATE TABLE IF NOT EXISTS `#__content` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `title` TEXT NOT NULL DEFAULT '',
  `created_by` INTEGER NOT NULL DEFAULT 0,
  `language` TEXT NOT NULL DEFAULT '*'
);
