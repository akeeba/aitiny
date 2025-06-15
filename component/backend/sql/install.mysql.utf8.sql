/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

CREATE TABLE IF NOT EXISTS `#__aitiny_services`
(
    `id`          SERIAL        NOT NULL,
    `title`       VARCHAR(255)  NOT NULL,
    `type`        VARCHAR(255)  NOT NULL,
    `endpoint`    VARCHAR(1024) NOT NULL,
    `apikey`      VARCHAR(1024) NOT NULL,
    `created`     DATETIME      NOT NULL,
    `created_by`  BIGINT        NOT NULL,
    `modified`    DATETIME      NULL,
    `modified_by` BIGINT        NULL
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

INSERT INTO `#__aitiny_services`
(`title`, `type`, `endpoint`, `apikey`, `created`, `created_by`, `modified`, `modified_by`)
VALUES ('Default Service', 'openai', 'https://api.openai.com/v1/chat/completions', '', NOW(), 1, NULL, NULL);

CREATE TABLE IF NOT EXISTS `#__aitiny_actions`
(
    `id`          SERIAL,
    `service_id`  BIGINT UNSIGNED NOT NULL DEFAULT 1,
    `title`       VARCHAR(255)    NOT NULL,
    `description` TEXT            NOT NULL,
    `published`   TINYINT(1)      NOT NULL DEFAULT 1,
    `predefined`  TINYINT(1)      NOT NULL DEFAULT 0,
    `icon`        VARCHAR(255)    NOT NULL DEFAULT 'fa-comment',
    `model`       VARCHAR(255)    NOT NULL,
    `prompt`      MEDIUMTEXT      NOT NULL,
    `maxtokens`   BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `temperature` DOUBLE          NOT NULL DEFAULT 0.1,
    `top_p`       DOUBLE          NOT NULL DEFAULT 0.95,
    `params`      TEXT            NOT NULL,
    `created`     DATETIME        NOT NULL,
    `created_by`  BIGINT          NOT NULL,
    `modified`    DATETIME        NULL,
    `modified_by` BIGINT          NULL,
    FOREIGN KEY (`service_id`) REFERENCES `#__aitiny_services` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    COLLATE = utf8mb4_unicode_ci;