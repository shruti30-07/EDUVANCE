-- ============================================================================
-- EDUVANCE – Smart School Management System
-- Relational Database Schema (MySQL 8.0+ / MariaDB 10.4+, 3NF Normalized)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `eduvance_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `eduvance_db`;

SET FOREIGN_KEY_CHECKS = 0;

DROP VIEW IF EXISTS `v_exam_results_summary`;
DROP VIEW IF EXISTS `v_student_fee_summary`;
DROP VIEW IF EXISTS `v_attendance_summary`;
DROP VIEW IF EXISTS `v_student_profiles`;

DROP TABLE IF EXISTS `system_settings`;
DROP TABLE IF EXISTS `school_events`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `announcements`;
DROP TABLE IF EXISTS `timetables`;
DROP TABLE IF EXISTS `fee_payments`;
DROP TABLE IF EXISTS `student_fees`;
DROP TABLE IF EXISTS `fee_structures`;
DROP TABLE IF EXISTS `marks`;
DROP TABLE IF EXISTS `exam_schedules`;
DROP TABLE IF EXISTS `examinations`;
DROP TABLE IF EXISTS `attendance`;
DROP TABLE IF EXISTS `enrollments`;
DROP TABLE IF EXISTS `student_parent`;
DROP TABLE IF EXISTS `parents`;
DROP TABLE IF EXISTS `students`;
DROP TABLE IF EXISTS `teacher_subjects`;
DROP TABLE IF EXISTS `teachers`;
DROP TABLE IF EXISTS `class_subjects`;
DROP TABLE IF EXISTS `subjects`;
DROP TABLE IF EXISTS `sections`;
DROP TABLE IF EXISTS `classes`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `academic_sessions`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Academic Sessions
CREATE TABLE `academic_sessions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_name` VARCHAR(30) NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `is_current` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_session_name` (`session_name`),
  KEY `idx_session_current` (`is_current`),
  CONSTRAINT `chk_session_dates` CHECK (`end_date` > `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Users (Central Authentication & RBAC Identity)
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'teacher', 'student', 'parent') NOT NULL,
  `phone` VARCHAR(25) DEFAULT NULL,
  `avatar_path` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_status` (`role`, `status`),
  KEY `idx_users_name` (`full_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Classes (Grade Levels)
CREATE TABLE `classes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `class_name` VARCHAR(60) NOT NULL,
  `numeric_level` TINYINT UNSIGNED NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_class_name` (`class_name`),
  UNIQUE KEY `uq_class_level` (`numeric_level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Sections (1:N with Classes)
CREATE TABLE `sections` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `class_id` INT UNSIGNED NOT NULL,
  `section_name` VARCHAR(20) NOT NULL,
  `room_number` VARCHAR(30) DEFAULT NULL,
  `capacity` SMALLINT UNSIGNED NOT NULL DEFAULT 40,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_class_section` (`class_id`, `section_name`),
  CONSTRAINT `fk_sections_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_section_capacity` CHECK (`capacity` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Subjects
CREATE TABLE `subjects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subject_code` VARCHAR(20) NOT NULL,
  `subject_name` VARCHAR(100) NOT NULL,
  `department` VARCHAR(60) NOT NULL DEFAULT 'General',
  `is_elective` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subject_code` (`subject_code`),
  KEY `idx_subject_name` (`subject_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Class-Subject Curriculum Mapping (M:N between Classes and Subjects)
CREATE TABLE `class_subjects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `class_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `max_marks` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
  `pass_marks` DECIMAL(5,2) NOT NULL DEFAULT 35.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_class_subject` (`class_id`, `subject_id`),
  CONSTRAINT `fk_cs_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_cs_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_cs_marks` CHECK (`pass_marks` >= 0 AND `max_marks` > 0 AND `pass_marks` <= `max_marks`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Teachers (1:1 with Users)
CREATE TABLE `teachers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `employee_code` VARCHAR(30) NOT NULL,
  `qualification` VARCHAR(120) NOT NULL,
  `specialization` VARCHAR(100) DEFAULT NULL,
  `experience_years` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `joining_date` DATE NOT NULL,
  `salary` DECIMAL(10,2) DEFAULT NULL,
  `gender` ENUM('Male', 'Female', 'Other') NOT NULL DEFAULT 'Female',
  `date_of_birth` DATE DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_teacher_user` (`user_id`),
  UNIQUE KEY `uq_teacher_emp_code` (`employee_code`),
  CONSTRAINT `fk_teachers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Teacher Subject Assignments (M:N across Teacher, Class, Section, Subject, Session)
CREATE TABLE `teacher_subjects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `teacher_id` INT UNSIGNED NOT NULL,
  `class_id` INT UNSIGNED NOT NULL,
  `section_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `session_id` INT UNSIGNED NOT NULL,
  `is_class_teacher` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_assignment_slot` (`class_id`, `section_id`, `subject_id`, `session_id`),
  KEY `idx_ts_teacher` (`teacher_id`, `session_id`),
  CONSTRAINT `fk_ts_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ts_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ts_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ts_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ts_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Students (1:1 with Users)
CREATE TABLE `students` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `admission_no` VARCHAR(30) NOT NULL,
  `admission_date` DATE NOT NULL,
  `date_of_birth` DATE NOT NULL,
  `gender` ENUM('Male', 'Female', 'Other') NOT NULL,
  `blood_group` VARCHAR(10) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `emergency_contact` VARCHAR(25) DEFAULT NULL,
  `photo_path` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('active', 'inactive', 'graduated', 'transferred') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_user` (`user_id`),
  UNIQUE KEY `uq_student_admission` (`admission_no`),
  KEY `idx_student_status` (`status`),
  CONSTRAINT `fk_students_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Parents (1:1 with Users)
CREATE TABLE `parents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `occupation` VARCHAR(100) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `alternate_phone` VARCHAR(25) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_parent_user` (`user_id`),
  CONSTRAINT `fk_parents_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Student-Parent Link (M:N Relationship)
CREATE TABLE `student_parent` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `parent_id` INT UNSIGNED NOT NULL,
  `relationship` ENUM('Father', 'Mother', 'Guardian') NOT NULL DEFAULT 'Guardian',
  `is_primary` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_parent` (`student_id`, `parent_id`),
  KEY `idx_sp_parent` (`parent_id`),
  CONSTRAINT `fk_sp_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_sp_parent` FOREIGN KEY (`parent_id`) REFERENCES `parents` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Enrollments (Links Student to Class, Section, Academic Session)
CREATE TABLE `enrollments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `class_id` INT UNSIGNED NOT NULL,
  `section_id` INT UNSIGNED NOT NULL,
  `session_id` INT UNSIGNED NOT NULL,
  `roll_number` SMALLINT UNSIGNED NOT NULL,
  `enrollment_date` DATE NOT NULL,
  `status` ENUM('active', 'promoted', 'withdrawn') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_session` (`student_id`, `session_id`),
  UNIQUE KEY `uq_roll_in_section` (`class_id`, `section_id`, `session_id`, `roll_number`),
  KEY `idx_enroll_class_sec_sess` (`class_id`, `section_id`, `session_id`),
  CONSTRAINT `fk_enroll_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_enroll_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_enroll_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_enroll_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Attendance (Prevents duplicate entry per student per date via UNIQUE constraint)
CREATE TABLE `attendance` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id` INT UNSIGNED NOT NULL,
  `attendance_date` DATE NOT NULL,
  `status` ENUM('present', 'absent', 'late') NOT NULL,
  `remarks` VARCHAR(200) DEFAULT NULL,
  `marked_by` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attendance_daily` (`enrollment_id`, `attendance_date`),
  KEY `idx_attendance_date` (`attendance_date`),
  KEY `idx_attendance_status` (`status`),
  CONSTRAINT `fk_att_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_att_marked_by` FOREIGN KEY (`marked_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Examinations
CREATE TABLE `examinations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` INT UNSIGNED NOT NULL,
  `exam_name` VARCHAR(100) NOT NULL,
  `exam_type` ENUM('Unit Test', 'Midterm', 'Final', 'Practical') NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_published` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_session_name` (`session_id`, `exam_name`),
  KEY `idx_exam_dates` (`start_date`, `end_date`),
  CONSTRAINT `fk_exam_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_exam_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_exam_dates` CHECK (`end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Exam Schedules (Subject & Max Marks per Exam & Class)
CREATE TABLE `exam_schedules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `examination_id` INT UNSIGNED NOT NULL,
  `class_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `exam_date` DATE NOT NULL,
  `start_time` TIME NOT NULL DEFAULT '09:00:00',
  `end_time` TIME NOT NULL DEFAULT '12:00:00',
  `max_marks` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
  `pass_marks` DECIMAL(5,2) NOT NULL DEFAULT 35.00,
  `room_number` VARCHAR(30) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_class_subject` (`examination_id`, `class_id`, `subject_id`),
  KEY `idx_es_date` (`exam_date`),
  CONSTRAINT `fk_es_exam` FOREIGN KEY (`examination_id`) REFERENCES `examinations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_es_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_es_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_es_marks` CHECK (`max_marks` > 0 AND `pass_marks` >= 0 AND `pass_marks` <= `max_marks`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Marks (Student Scores per Scheduled Exam)
CREATE TABLE `marks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `exam_schedule_id` INT UNSIGNED NOT NULL,
  `enrollment_id` INT UNSIGNED NOT NULL,
  `marks_obtained` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `is_absent` TINYINT(1) NOT NULL DEFAULT 0,
  `teacher_remarks` VARCHAR(255) DEFAULT NULL,
  `entered_by` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_marks_entry` (`exam_schedule_id`, `enrollment_id`),
  KEY `idx_marks_enrollment` (`enrollment_id`),
  CONSTRAINT `fk_marks_schedule` FOREIGN KEY (`exam_schedule_id`) REFERENCES `exam_schedules` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_marks_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_marks_entered_by` FOREIGN KEY (`entered_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_marks_non_negative` CHECK (`marks_obtained` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Fee Structures
CREATE TABLE `fee_structures` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` INT UNSIGNED NOT NULL,
  `class_id` INT UNSIGNED NOT NULL,
  `fee_title` VARCHAR(100) NOT NULL,
  `fee_category` ENUM('Tuition', 'Lab', 'Library', 'Transport', 'Exam', 'Sports', 'Misc') NOT NULL DEFAULT 'Tuition',
  `amount` DECIMAL(10,2) NOT NULL,
  `frequency` ENUM('Monthly', 'Quarterly', 'Annual', 'One-Time') NOT NULL DEFAULT 'Monthly',
  `due_day` TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fs_class_session` (`class_id`, `session_id`),
  CONSTRAINT `fk_fs_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_fs_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_fs_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Student Fees (Assigned Fee Invoices)
CREATE TABLE `student_fees` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `enrollment_id` INT UNSIGNED NOT NULL,
  `fee_structure_id` INT UNSIGNED NOT NULL,
  `fee_month` VARCHAR(7) NOT NULL COMMENT 'YYYY-MM format',
  `amount_due` DECIMAL(10,2) NOT NULL,
  `discount_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `due_date` DATE NOT NULL,
  `status` ENUM('unpaid', 'partial', 'paid', 'overdue') NOT NULL DEFAULT 'unpaid',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_fee_month` (`enrollment_id`, `fee_structure_id`, `fee_month`),
  KEY `idx_sf_status_due` (`status`, `due_date`),
  KEY `idx_sf_month` (`fee_month`),
  CONSTRAINT `fk_sf_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_sf_structure` FOREIGN KEY (`fee_structure_id`) REFERENCES `fee_structures` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_sf_amounts` CHECK (`amount_due` > 0 AND `discount_amount` >= 0 AND `discount_amount` <= `amount_due`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. Fee Payments (Receipts)
CREATE TABLE `fee_payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_fee_id` INT UNSIGNED NOT NULL,
  `receipt_no` VARCHAR(40) NOT NULL,
  `amount_paid` DECIMAL(10,2) NOT NULL,
  `payment_date` DATE NOT NULL,
  `payment_mode` ENUM('Cash', 'Card', 'UPI', 'Bank Transfer', 'Cheque') NOT NULL DEFAULT 'UPI',
  `transaction_ref` VARCHAR(100) DEFAULT NULL,
  `remarks` VARCHAR(255) DEFAULT NULL,
  `collected_by` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_receipt_no` (`receipt_no`),
  KEY `idx_fp_date` (`payment_date`),
  KEY `idx_fp_student_fee` (`student_fee_id`),
  CONSTRAINT `fk_fp_student_fee` FOREIGN KEY (`student_fee_id`) REFERENCES `student_fees` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_fp_collected_by` FOREIGN KEY (`collected_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_fp_amount` CHECK (`amount_paid` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. Timetables (Conflict-free via UNIQUE keys for class, teacher, and classroom)
CREATE TABLE `timetables` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` INT UNSIGNED NOT NULL,
  `class_id` INT UNSIGNED NOT NULL,
  `section_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `teacher_id` INT UNSIGNED NOT NULL,
  `day_of_week` ENUM('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday') NOT NULL,
  `period_number` TINYINT UNSIGNED NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `room_number` VARCHAR(30) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tt_class_slot` (`session_id`, `class_id`, `section_id`, `day_of_week`, `period_number`),
  UNIQUE KEY `uq_tt_teacher_slot` (`session_id`, `teacher_id`, `day_of_week`, `period_number`),
  UNIQUE KEY `uq_tt_room_slot` (`session_id`, `room_number`, `day_of_week`, `period_number`),
  KEY `idx_tt_day` (`day_of_week`, `period_number`),
  CONSTRAINT `fk_tt_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tt_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tt_section` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tt_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tt_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_tt_time` CHECK (`end_time` > `start_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. Announcements
CREATE TABLE `announcements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(160) NOT NULL,
  `content` TEXT NOT NULL,
  `audience` ENUM('all', 'teachers', 'students', 'parents', 'class') NOT NULL DEFAULT 'all',
  `target_class_id` INT UNSIGNED DEFAULT NULL,
  `target_section_id` INT UNSIGNED DEFAULT NULL,
  `priority` ENUM('normal', 'important', 'urgent') NOT NULL DEFAULT 'normal',
  `created_by` INT UNSIGNED NOT NULL,
  `expires_at` DATE DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ann_audience` (`audience`, `target_class_id`),
  KEY `idx_ann_created` (`created_at`),
  CONSTRAINT `fk_ann_class` FOREIGN KEY (`target_class_id`) REFERENCES `classes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ann_section` FOREIGN KEY (`target_section_id`) REFERENCES `sections` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_ann_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22. Notifications
CREATE TABLE `notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(140) NOT NULL,
  `message` VARCHAR(255) NOT NULL,
  `notif_type` ENUM('announcement', 'attendance_alert', 'fee_due', 'exam', 'general') NOT NULL DEFAULT 'general',
  `link_url` VARCHAR(255) DEFAULT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`, `is_read`, `created_at`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 23. School Events & Holidays (Activity Calendar)
CREATE TABLE `school_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(150) NOT NULL,
  `event_type` ENUM('holiday', 'event', 'exam', 'meeting') NOT NULL DEFAULT 'event',
  `event_date` DATE NOT NULL,
  `end_date` DATE DEFAULT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_event_date` (`event_date`, `event_type`),
  CONSTRAINT `fk_se_session` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_se_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 24. System Settings (Configurable Thresholds & Metadata)
CREATE TABLE `system_settings` (
  `setting_key` VARCHAR(60) NOT NULL,
  `setting_value` VARCHAR(255) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- RELATIONAL VIEWS (For Simplified Analytics, Reports & Dashboards)
-- ============================================================================

CREATE VIEW `v_student_profiles` AS
SELECT
  s.id AS student_id,
  u.id AS user_id,
  u.full_name,
  u.email,
  u.phone,
  u.status AS user_status,
  s.admission_no,
  s.admission_date,
  s.date_of_birth,
  s.gender,
  s.blood_group,
  s.address,
  s.emergency_contact,
  s.photo_path,
  s.status AS student_status,
  e.id AS enrollment_id,
  e.roll_number,
  e.session_id,
  sess.session_name,
  c.id AS class_id,
  c.class_name,
  c.numeric_level,
  sec.id AS section_id,
  sec.section_name
FROM students s
JOIN users u ON u.id = s.user_id
LEFT JOIN enrollments e ON e.student_id = s.id AND e.status = 'active'
LEFT JOIN academic_sessions sess ON sess.id = e.session_id
LEFT JOIN classes c ON c.id = e.class_id
LEFT JOIN sections sec ON sec.id = e.section_id;

CREATE VIEW `v_attendance_summary` AS
SELECT
  e.id AS enrollment_id,
  e.student_id,
  e.class_id,
  e.section_id,
  e.session_id,
  COUNT(a.id) AS total_days,
  SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_days,
  SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late_days,
  SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent_days,
  ROUND(
    CASE
      WHEN COUNT(a.id) = 0 THEN 0
      ELSE (SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) / COUNT(a.id)) * 100
    END,
    2
  ) AS attendance_percentage
FROM enrollments e
LEFT JOIN attendance a ON a.enrollment_id = e.id
GROUP BY e.id, e.student_id, e.class_id, e.section_id, e.session_id;

CREATE VIEW `v_student_fee_summary` AS
SELECT
  sf.id AS student_fee_id,
  sf.enrollment_id,
  e.student_id,
  sf.fee_structure_id,
  fs.fee_title,
  fs.fee_category,
  sf.fee_month,
  sf.amount_due,
  sf.discount_amount,
  (sf.amount_due - sf.discount_amount) AS net_payable,
  COALESCE(SUM(fp.amount_paid), 0.00) AS total_paid,
  ((sf.amount_due - sf.discount_amount) - COALESCE(SUM(fp.amount_paid), 0.00)) AS balance_due,
  sf.due_date,
  sf.status
FROM student_fees sf
JOIN enrollments e ON e.id = sf.enrollment_id
JOIN fee_structures fs ON fs.id = sf.fee_structure_id
LEFT JOIN fee_payments fp ON fp.student_fee_id = sf.id
GROUP BY
  sf.id, sf.enrollment_id, e.student_id, sf.fee_structure_id,
  fs.fee_title, fs.fee_category, sf.fee_month, sf.amount_due,
  sf.discount_amount, sf.due_date, sf.status;

CREATE VIEW `v_exam_results_summary` AS
SELECT
  m.id AS mark_id,
  m.enrollment_id,
  e.student_id,
  e.class_id,
  e.section_id,
  ex.id AS examination_id,
  ex.exam_name,
  ex.exam_type,
  ex.start_date AS exam_start_date,
  es.id AS exam_schedule_id,
  es.subject_id,
  sub.subject_code,
  sub.subject_name,
  es.max_marks,
  es.pass_marks,
  m.marks_obtained,
  m.is_absent,
  ROUND((m.marks_obtained / es.max_marks) * 100, 2) AS percentage,
  m.teacher_remarks
FROM marks m
JOIN exam_schedules es ON es.id = m.exam_schedule_id
JOIN examinations ex ON ex.id = es.examination_id
JOIN subjects sub ON sub.id = es.subject_id
JOIN enrollments e ON e.id = m.enrollment_id;
