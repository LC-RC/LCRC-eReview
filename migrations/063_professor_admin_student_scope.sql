-- Delegated Professor Admin student visibility.
-- A section grant stores the directory school it applies to. A student is
-- visible only when users.college_school_id equals that school_id and the
-- section name matches. An individual grant stores the same directory school
-- and stays visible only while the student's current college_school_id matches.
-- School ids are not inferred from users.school or users.school_other.
-- Section ids and student user ids are not interchangeable.
-- No rows are backfilled. A delegated account with no assignments sees no students.
-- Full-access accounts are unchanged and do not read these tables.
-- Does not modify users, passwords, admin_page_permissions, or migration 062.
-- Foreign keys are omitted for the same engine-safety reason as 062.
-- college_sections.section_id and college_schools.school_id are validated
-- by the application before insert.
--
-- PRECHECK:
--   SHOW TABLES LIKE 'professor_admin_section_assignments';
--   SHOW TABLES LIKE 'professor_admin_student_assignments';

CREATE TABLE IF NOT EXISTS `professor_admin_section_assignments` (
  `assignment_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `section_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `granted_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`assignment_id`),
  UNIQUE KEY `uq_pasa_user_section_school` (`user_id`, `section_id`, `school_id`),
  KEY `idx_pasa_section` (`section_id`),
  KEY `idx_pasa_school` (`school_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `professor_admin_student_assignments` (
  `assignment_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `student_user_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `granted_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`assignment_id`),
  UNIQUE KEY `uq_past_user_student_school` (`user_id`, `student_user_id`, `school_id`),
  KEY `idx_past_student` (`student_user_id`),
  KEY `idx_past_school` (`school_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
