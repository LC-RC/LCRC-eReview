-- Professor Admin delegated permissions.
-- Separate from admin_page_permissions (System Administrator ACL).
-- Existing professor_admin users are backfilled as full access and stay enabled.
-- A delegated account with no permission rows has no module access.
-- Number 062: 060 is college_auth_credentials and 061 is remember-token portal scope.
--
-- PRECHECK:
--   SHOW TABLES LIKE 'professor_admin_accounts';
--   SHOW TABLES LIKE 'professor_admin_permissions';

CREATE TABLE IF NOT EXISTS `professor_admin_accounts` (
  `user_id` int(11) NOT NULL,
  `access_mode` enum('full','delegated') NOT NULL DEFAULT 'delegated',
  `is_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  KEY `idx_paa_mode` (`access_mode`),
  KEY `idx_paa_enabled` (`is_enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `professor_admin_permissions` (
  `permission_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `permission_key` varchar(64) NOT NULL,
  `granted_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`permission_id`),
  UNIQUE KEY `uq_pap_user_key` (`user_id`, `permission_key`),
  KEY `idx_pap_user` (`user_id`),
  KEY `idx_pap_key` (`permission_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `professor_admin_accounts` (`user_id`, `access_mode`, `is_enabled`, `created_by`)
SELECT u.`user_id`, 'full', 1, NULL
FROM `users` u
WHERE u.`role` = 'professor_admin'
  AND NOT EXISTS (
    SELECT 1 FROM `professor_admin_accounts` a WHERE a.`user_id` = u.`user_id`
  );
