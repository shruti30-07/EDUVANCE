-- ============================================================================
-- EDUVANCE – Smart School Management System
-- DBMS SQL Queries Showcase (Demonstrating Joins, Grouping, Aggregates,
-- Subqueries, Views, Constraints, Updates/Deletes, and Transactions)
-- ============================================================================

USE `eduvance_db`;

-- ----------------------------------------------------------------------------
-- 1. MULTI-TABLE JOIN: Complete Student Directory with Parent & Class Details
-- ----------------------------------------------------------------------------
SELECT
  s.admission_no,
  u.full_name AS student_name,
  c.class_name,
  sec.section_name,
  e.roll_number,
  pu.full_name AS primary_parent,
  sp.relationship,
  pu.phone AS parent_phone
FROM students s
INNER JOIN users u ON u.id = s.user_id
INNER JOIN enrollments e ON e.student_id = s.id AND e.status = 'active'
INNER JOIN classes c ON c.id = e.class_id
INNER JOIN sections sec ON sec.id = e.section_id
LEFT JOIN student_parent sp ON sp.student_id = s.id AND sp.is_primary = 1
LEFT JOIN parents p ON p.id = sp.parent_id
LEFT JOIN users pu ON pu.id = p.user_id
ORDER BY c.numeric_level, sec.section_name, e.roll_number;

-- ----------------------------------------------------------------------------
-- 2. GROUP BY & HAVING: Identify Students Below 75% Attendance Threshold
-- ----------------------------------------------------------------------------
SELECT
  s.admission_no,
  u.full_name AS student_name,
  c.class_name,
  sec.section_name,
  COUNT(a.id) AS total_days,
  SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) AS attended_days,
  ROUND((SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) / COUNT(a.id)) * 100, 2) AS attendance_pct
FROM enrollments e
INNER JOIN students s ON s.id = e.student_id
INNER JOIN users u ON u.id = s.user_id
INNER JOIN classes c ON c.id = e.class_id
INNER JOIN sections sec ON sec.id = e.section_id
INNER JOIN attendance a ON a.enrollment_id = e.id
WHERE e.status = 'active'
GROUP BY e.id, s.admission_no, u.full_name, c.class_name, sec.section_name
HAVING attendance_pct < (
  SELECT CAST(setting_value AS DECIMAL(5,2))
  FROM system_settings
  WHERE setting_key = 'attendance_alert_threshold'
)
ORDER BY attendance_pct ASC;

-- ----------------------------------------------------------------------------
-- 3. AGGREGATE FUNCTIONS: Class-Wise Fee Collection & Pending Balance Report
-- ----------------------------------------------------------------------------
SELECT
  c.class_name,
  COUNT(DISTINCT e.student_id) AS billed_students,
  SUM(sf.amount_due - sf.discount_amount) AS total_billed,
  COALESCE(SUM(fp_agg.paid_sum), 0.00) AS total_collected,
  SUM(sf.amount_due - sf.discount_amount) - COALESCE(SUM(fp_agg.paid_sum), 0.00) AS total_pending,
  ROUND((COALESCE(SUM(fp_agg.paid_sum), 0.00) / SUM(sf.amount_due - sf.discount_amount)) * 100, 2) AS collection_rate_pct
FROM student_fees sf
INNER JOIN enrollments e ON e.id = sf.enrollment_id
INNER JOIN classes c ON c.id = e.class_id
LEFT JOIN (
  SELECT student_fee_id, SUM(amount_paid) AS paid_sum
  FROM fee_payments
  GROUP BY student_fee_id
) fp_agg ON fp_agg.student_fee_id = sf.id
GROUP BY c.id, c.class_name, c.numeric_level
ORDER BY c.numeric_level;

-- ----------------------------------------------------------------------------
-- 4. CORRELATED SUBQUERY: Students Scoring Above Their Class Average in Midterm
-- ----------------------------------------------------------------------------
SELECT
  u.full_name AS student_name,
  c.class_name,
  sub.subject_name,
  m.marks_obtained,
  es.max_marks
FROM marks m
INNER JOIN exam_schedules es ON es.id = m.exam_schedule_id
INNER JOIN examinations ex ON ex.id = es.examination_id
INNER JOIN subjects sub ON sub.id = es.subject_id
INNER JOIN enrollments e ON e.id = m.enrollment_id
INNER JOIN students s ON s.id = e.student_id
INNER JOIN users u ON u.id = s.user_id
INNER JOIN classes c ON c.id = e.class_id
WHERE ex.exam_type = 'Midterm'
  AND m.marks_obtained > (
    SELECT AVG(m2.marks_obtained)
    FROM marks m2
    INNER JOIN enrollments e2 ON e2.id = m2.enrollment_id
    WHERE m2.exam_schedule_id = m.exam_schedule_id
      AND e2.class_id = e.class_id
  )
ORDER BY c.numeric_level, sub.subject_name, m.marks_obtained DESC;

-- ----------------------------------------------------------------------------
-- 5. USING RELATIONAL VIEWS: Top 5 Overall Performers in Current Session
-- ----------------------------------------------------------------------------
SELECT
  vp.admission_no,
  vp.full_name,
  vp.class_name,
  vp.section_name,
  ROUND(AVG(ver.percentage), 2) AS avg_exam_percentage,
  vas.attendance_percentage
FROM v_student_profiles vp
INNER JOIN v_exam_results_summary ver ON ver.enrollment_id = vp.enrollment_id
INNER JOIN v_attendance_summary vas ON vas.enrollment_id = vp.enrollment_id
GROUP BY vp.enrollment_id, vp.admission_no, vp.full_name, vp.class_name, vp.section_name, vas.attendance_percentage
ORDER BY avg_exam_percentage DESC
LIMIT 5;

-- ----------------------------------------------------------------------------
-- 6. TRANSACTION EXAMPLE: Atomic Fee Payment & Invoice Status Update
-- ----------------------------------------------------------------------------
START TRANSACTION;

INSERT INTO fee_payments (student_fee_id, receipt_no, amount_paid, payment_date, payment_mode, transaction_ref, remarks, collected_by)
SELECT
  sf.id,
  CONCAT('REC-DEMO-', sf.id, '-', DATE_FORMAT(NOW(), '%H%i%s')),
  (sf.amount_due - sf.discount_amount),
  CURDATE(),
  'UPI',
  'UPI-DEMO-REF-991',
  'Full settlement via atomic transaction',
  1
FROM student_fees sf
WHERE sf.status = 'unpaid'
LIMIT 1;

UPDATE student_fees sf
JOIN (
  SELECT student_fee_id, SUM(amount_paid) AS paid_total
  FROM fee_payments
  GROUP BY student_fee_id
) fp ON fp.student_fee_id = sf.id
SET sf.status = CASE
  WHEN fp.paid_total >= (sf.amount_due - sf.discount_amount) THEN 'paid'
  WHEN fp.paid_total > 0 THEN 'partial'
  ELSE sf.status
END
WHERE sf.status IN ('unpaid', 'partial', 'overdue');

-- Rollback demo transaction so sample dataset remains untouched
ROLLBACK;

-- ----------------------------------------------------------------------------
-- 7. UPDATE & DELETE EXAMPLES (Wrapped in Transaction for Safe Demonstration)
-- ----------------------------------------------------------------------------
START TRANSACTION;

-- Mark overdue invoices automatically when past due_date
UPDATE student_fees
SET status = 'overdue'
WHERE status IN ('unpaid', 'partial')
  AND due_date < CURDATE();

-- Clean up expired read notifications older than 90 days
DELETE FROM notifications
WHERE is_read = 1
  AND created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);

ROLLBACK;
