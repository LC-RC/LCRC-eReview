-- Tombstone for a delegated Professor Admin account.
-- deleted_at is nullable and has no default timestamp.
-- Existing rows stay NULL and keep their current access.
-- Do not apply this from request-time PHP.
-- This file was not applied when it was added.
--
-- PRECHECK:
--   SHOW COLUMNS FROM `professor_admin_accounts` LIKE 'deleted_at';

ALTER TABLE `professor_admin_accounts`
  ADD COLUMN `deleted_at` datetime DEFAULT NULL;
