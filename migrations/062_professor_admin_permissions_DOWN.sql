-- Reverse 062_professor_admin_permissions.sql
-- Drops only the Professor Admin permission tables.
-- Does not change users, passwords, admin_page_permissions, or college_auth_credentials.

DROP TABLE IF EXISTS `professor_admin_permissions`;
DROP TABLE IF EXISTS `professor_admin_accounts`;
