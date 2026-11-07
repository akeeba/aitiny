--
-- @package   AITiny
-- @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
-- @license   GNU General Public License version 3, or later
--

-- Sidecar conversations. "modified" is the time of the last message, "dream_watermark" the id of the last message
-- Dream processed.
CREATE TABLE IF NOT EXISTS "#__aitiny_conversations" (
  "id" serial NOT NULL,
  "user_id" bigint DEFAULT 0 NOT NULL,
  "title" varchar(255) DEFAULT '' NOT NULL,
  "options" text NOT NULL,
  "created" timestamp without time zone NOT NULL,
  "modified" timestamp without time zone NOT NULL,
  "dream_watermark" bigint DEFAULT 0 NOT NULL,
  PRIMARY KEY ("id")
);
CREATE INDEX IF NOT EXISTS "#__aitiny_conversations_idx_user_modified" ON "#__aitiny_conversations" ("user_id", "modified");
CREATE INDEX IF NOT EXISTS "#__aitiny_conversations_idx_modified" ON "#__aitiny_conversations" ("modified");

-- Sidecar conversation messages, in Markdown. "attachments" is a JSON list of {name, mime}, never the data.
CREATE TABLE IF NOT EXISTS "#__aitiny_messages" (
  "id" serial NOT NULL,
  "conversation_id" bigint DEFAULT 0 NOT NULL,
  "role" varchar(16) DEFAULT '' NOT NULL,
  "content" text NOT NULL,
  "attachments" text NOT NULL,
  "created" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id")
);
CREATE INDEX IF NOT EXISTS "#__aitiny_messages_idx_conversation" ON "#__aitiny_messages" ("conversation_id", "id");

-- Memory file versions. The newest row of a user is their current memory file.
CREATE TABLE IF NOT EXISTS "#__aitiny_memory" (
  "id" serial NOT NULL,
  "user_id" bigint DEFAULT 0 NOT NULL,
  "content" text NOT NULL,
  "source" varchar(16) DEFAULT '' NOT NULL,
  "created" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id")
);
CREATE INDEX IF NOT EXISTS "#__aitiny_memory_idx_user" ON "#__aitiny_memory" ("user_id", "id");

-- Dream processing state per user.
CREATE TABLE IF NOT EXISTS "#__aitiny_dream_state" (
  "user_id" bigint NOT NULL,
  "last_run" timestamp without time zone DEFAULT NULL,
  "lock_until" timestamp without time zone DEFAULT NULL,
  PRIMARY KEY ("user_id")
);
