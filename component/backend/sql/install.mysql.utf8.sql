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
    `modified`    datetime      NULL,
    `modified_by` BIGINT        NULL
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;