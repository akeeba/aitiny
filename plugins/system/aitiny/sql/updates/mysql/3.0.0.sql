--
-- @package   AITiny
-- @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
-- @license   GNU General Public License version 3, or later
--

-- Sidecar conversations. `modified` is the time of the last message, `dream_watermark` the id of the last message
-- Dream processed.
CREATE TABLE IF NOT EXISTS `#__aitiny_conversations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT 0,
  `title` varchar(255) NOT NULL DEFAULT '',
  `options` text NOT NULL,
  `created` datetime NOT NULL,
  `modified` datetime NOT NULL,
  `dream_watermark` bigint unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_user_modified` (`user_id`, `modified`),
  KEY `idx_modified` (`modified`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

-- Sidecar conversation messages, in Markdown. `attachments` is a JSON list of {name, mime}, never the data.
CREATE TABLE IF NOT EXISTS `#__aitiny_messages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `conversation_id` int unsigned NOT NULL DEFAULT 0,
  `role` varchar(16) NOT NULL DEFAULT '',
  `content` mediumtext NOT NULL,
  `attachments` text NOT NULL,
  `created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_conversation` (`conversation_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

-- Memory file versions. The newest row of a user is their current memory file.
CREATE TABLE IF NOT EXISTS `#__aitiny_memory` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT 0,
  `content` text NOT NULL,
  `source` varchar(16) NOT NULL DEFAULT '',
  `created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

-- Dream processing state per user.
CREATE TABLE IF NOT EXISTS `#__aitiny_dream_state` (
  `user_id` int unsigned NOT NULL,
  `last_run` datetime NULL DEFAULT NULL,
  `lock_until` datetime NULL DEFAULT NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
