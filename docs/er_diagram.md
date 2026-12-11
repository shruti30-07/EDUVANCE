# EDUVANCE – Entity-Relationship (ER) Diagram & Cardinality Guide

## 1. Visual ER Diagram (Mermaid)

```mermaid
erDiagram
    ACADEMIC_SESSIONS ||--o{ ENROLLMENTS : "hosts"
    ACADEMIC_SESSIONS ||--o{ TEACHER_SUBJECTS : "scopes"
    ACADEMIC_SESSIONS ||--o{ EXAMINATIONS : "contains"
    ACADEMIC_SESSIONS ||--o{ FEE_STRUCTURES : "defines"
    ACADEMIC_SESSIONS ||--o{ TIMETABLES : "schedules"
    ACADEMIC_SESSIONS ||--o{ SCHOOL_EVENTS : "tracks"

    USERS ||--o| STUDENTS : "1:1 student profile"
    USERS ||--o| TEACHERS : "1:1 teacher profile"
    USERS ||--o| PARENTS : "1:1 parent profile"
    USERS ||--o{ NOTIFICATIONS : "receives"
    USERS ||--o{ ANNOUNCEMENTS : "publishes"

    CLASSES ||--o{ SECTIONS : "1:N divides into"
    CLASSES ||--o{ CLASS_SUBJECTS : "1:N curriculum"
    SUBJECTS ||--o{ CLASS_SUBJECTS : "1:N assigned to"

    STUDENTS }o--o{ PARENTS : "M:N via STUDENT_PARENT"
    STUDENTS ||--o{ STUDENT_PARENT : "linked"
    PARENTS ||--o{ STUDENT_PARENT : "links"

    STUDENTS ||--o{ ENROLLMENTS : "enrolled per session"
    CLASSES ||--o{ ENROLLMENTS : "contains"
    SECTIONS ||--o{ ENROLLMENTS : "places"

    TEACHERS ||--o{ TEACHER_SUBJECTS : "teaches"
    SECTIONS ||--o{ TEACHER_SUBJECTS : "assigned"
    SUBJECTS ||--o{ TEACHER_SUBJECTS : "taught"

    ENROLLMENTS ||--o{ ATTENDANCE : "daily log"
    ENROLLMENTS ||--o{ MARKS : "scores"
    ENROLLMENTS ||--o{ STUDENT_FEES : "billed"

    EXAMINATIONS ||--o{ EXAM_SCHEDULES : "1:N papers"
    CLASSES ||--o{ EXAM_SCHEDULES : "examined"
    SUBJECTS ||--o{ EXAM_SCHEDULES : "tested"
    EXAM_SCHEDULES ||--o{ MARKS : "records"

    FEE_STRUCTURES ||--o{ STUDENT_FEES : "generates"
    STUDENT_FEES ||--o{ FEE_PAYMENTS : "1:N installments"

    SECTIONS ||--o{ TIMETABLES : "weekly slots"
    SUBJECTS ||--o{ TIMETABLES : "scheduled"
    TEACHERS ||--o{ TIMETABLES : "conducts"
```

---

## 2. Relationship & Cardinality Breakdown

### One-to-One (1:1) Relationships
1. **`users` ↔ `students`** (`students.user_id UNIQUE FK`): Every student has exactly one login identity in `users`, separating authentication credentials (`email`, `password_hash`, `role`) from student-specific attributes (`admission_no`, `blood_group`, `date_of_birth`).
2. **`users` ↔ `teachers`** (`teachers.user_id UNIQUE FK`): Separates core identity from faculty attributes (`employee_code`, `qualification`, `specialization`, `salary`).
3. **`users` ↔ `parents`** (`parents.user_id UNIQUE FK`): Separates login identity from guardian attributes (`occupation`, `alternate_phone`).

### One-to-Many (1:N) Relationships
1. **`classes` → `sections`**: One grade (e.g., `Grade 10`) divides into multiple sections (`A`, `B`), enforced with `UNIQUE(class_id, section_name)`.
2. **`academic_sessions` → `enrollments`**: One academic session contains many student enrollments.
3. **`enrollments` → `attendance`**: One student enrollment accumulates many daily attendance records, constrained by `UNIQUE(enrollment_id, attendance_date)` to prohibit duplicate daily entries.
4. **`examinations` → `exam_schedules` → `marks`**: Each examination defines subject papers per class (`exam_schedules`), and each paper records individual student scores (`marks`).
5. **`fee_structures` → `student_fees` → `fee_payments`**: Supports full and partial installment payments against each generated monthly/term invoice, each producing a unique `receipt_no`.

### Many-to-Many (M:N) Relationships (Resolved via Junction Tables)
1. **`students` ↔ `parents` via `student_parent`**: Supports siblings sharing a parent account as well as multiple guardians linked to one student, carrying `relationship` (`Father`, `Mother`, `Guardian`) and `is_primary`.
2. **`classes` ↔ `subjects` via `class_subjects`**: Maps curriculum subjects to each grade along with grade-specific `max_marks` and `pass_marks`.
3. **`teachers` ↔ `sections` ↔ `subjects` via `teacher_subjects`**: Assigns faculty to exact `(class_id, section_id, subject_id, session_id)` slots and powers strict Teacher Role-Based Access Control (RBAC).
