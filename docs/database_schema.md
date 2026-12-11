# EDUVANCE – Database Schema & Normalization Documentation

## 1. Normalization Principles (3NF)

The `eduvance_db` schema is designed to satisfy **Third Normal Form (3NF)**:
- **1NF (Atomic Values & Primary Keys):** Every table uses an unsigned integer surrogate primary key (`id`) or natural primary key (`system_settings.setting_key`), with single-valued atomic columns (no comma-separated lists of subjects, children, or fees).
- **2NF (No Partial Dependencies):** All non-key attributes depend on the full primary key. Multi-entity attributes such as `roll_number` live in `enrollments` (keyed to `(student_id, session_id)`), and `max_marks`/`pass_marks` live in `class_subjects` / `exam_schedules` rather than repeating inside `marks`.
- **3NF (No Transitive Dependencies):**
  - Authentication details (`full_name`, `email`, `password_hash`) reside solely in `users` and are never duplicated in `students`, `teachers`, or `parents`.
  - Grade names (`class_name`) and subject names (`subject_name`) reside solely in `classes` and `subjects`, referenced everywhere else via foreign keys.
  - Derived aggregates (total attendance %, total fees paid, balance due, exam percentages) are never stored redundantly in base tables — instead they are computed dynamically via **4 Relational Views** (`v_student_profiles`, `v_attendance_summary`, `v_student_fee_summary`, `v_exam_results_summary`).

---

## 2. Table Dictionary (24 Base Tables)

| # | Table | Purpose | Key Constraints & Indexes |
|---|-------|---------|---------------------------|
| 1 | `academic_sessions` | Academic years (`2026-2027`) | `UNIQUE(session_name)`, `CHECK(end_date > start_date)` |
| 2 | `users` | Central auth & RBAC (`admin`,`teacher`,`student`,`parent`) | `UNIQUE(email)`, `INDEX(role, status)` |
| 3 | `classes` | Grade levels (`Grade 8`..`Grade 11`) | `UNIQUE(class_name)`, `UNIQUE(numeric_level)` |
| 4 | `sections` | Class divisions (`A`, `B`) & rooms | `UNIQUE(class_id, section_name)`, `CHECK(capacity > 0)` |
| 5 | `subjects` | Master subject catalog | `UNIQUE(subject_code)`, `INDEX(subject_name)` |
| 6 | `class_subjects` | Grade-subject curriculum mapping | `UNIQUE(class_id, subject_id)`, `CHECK(pass_marks <= max_marks)` |
| 7 | `teachers` | Faculty profile linked 1:1 to `users` | `UNIQUE(user_id)`, `UNIQUE(employee_code)` |
| 8 | `teacher_subjects` | Faculty-section-subject allocation | `UNIQUE(class_id, section_id, subject_id, session_id)` |
| 9 | `students` | Student profile linked 1:1 to `users` | `UNIQUE(user_id)`, `UNIQUE(admission_no)` |
| 10 | `parents` | Guardian profile linked 1:1 to `users` | `UNIQUE(user_id)` |
| 11 | `student_parent` | M:N student-guardian link | `UNIQUE(student_id, parent_id)` |
| 12 | `enrollments` | Session-wise class/section/roll assignment | `UNIQUE(student_id, session_id)`, `UNIQUE(class_id, section_id, session_id, roll_number)` |
| 13 | `attendance` | Daily attendance (`present`,`absent`,`late`) | `UNIQUE(enrollment_id, attendance_date)` prevents duplicate daily entries |
| 14 | `examinations` | Exam definitions (`Unit Test`, `Midterm`, `Final`) | `UNIQUE(session_id, exam_name)`, `CHECK(end_date >= start_date)` |
| 15 | `exam_schedules` | Subject paper dates & mark limits | `UNIQUE(examination_id, class_id, subject_id)` |
| 16 | `marks` | Student marks per scheduled paper | `UNIQUE(exam_schedule_id, enrollment_id)`, `CHECK(marks_obtained >= 0)` |
| 17 | `fee_structures` | Fee templates per class & session | `CHECK(amount > 0)` |
| 18 | `student_fees` | Generated fee invoices per student/month | `UNIQUE(enrollment_id, fee_structure_id, fee_month)` |
| 19 | `fee_payments` | Payment transactions & receipts | `UNIQUE(receipt_no)`, `CHECK(amount_paid > 0)` |
| 20 | `timetables` | Conflict-free weekly schedule | `UNIQUE` on `(session,section,day,period)`, `(session,teacher,day,period)`, `(session,room,day,period)` |
| 21 | `announcements` | Targeted school & class notices | `INDEX(audience, target_class_id)` |
| 22 | `notifications` | Per-user alert inbox | `INDEX(user_id, is_read, created_at)` |
| 23 | `school_events` | Unified calendar events & holidays | `INDEX(event_date, event_type)` |
| 24 | `system_settings` | Configurable threshold (`attendance_alert_threshold=75`) & school info | `PK(setting_key)` |

---

## 3. Relational Views

1. **`v_student_profiles`**: Consolidates `students`, `users`, active `enrollments`, `academic_sessions`, `classes`, and `sections`.
2. **`v_attendance_summary`**: Aggregates `total_days`, `present_days`, `late_days`, `absent_days`, and `attendance_percentage` per enrollment.
3. **`v_student_fee_summary`**: Computes `net_payable`, `total_paid`, and `balance_due` across `student_fees` and `fee_payments`.
4. **`v_exam_results_summary`**: Joins `marks`, `exam_schedules`, `examinations`, `subjects`, and `enrollments` with computed percentage.
