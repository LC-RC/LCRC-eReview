-- Reverse 063_professor_admin_student_scope.sql
-- Drops only the delegated student-scope tables, including their school_id
-- columns. Does not change users, users.college_school_id, users.school,
-- passwords, admin_page_permissions, professor_admin_accounts,
-- professor_admin_permissions, or college_schools.

DROP TABLE IF EXISTS `professor_admin_student_assignments`;
DROP TABLE IF EXISTS `professor_admin_section_assignments`;
