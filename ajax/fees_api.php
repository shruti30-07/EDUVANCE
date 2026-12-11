<?php
/**
 * EDUVANCE – AJAX Endpoint: Fee Structures, Billing, Atomic Payments & Receipts
 */

declare(strict_types=1);
define('IS_AJAX_REQUEST', true);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_auth(['admin', 'student', 'parent']);
$pdo = get_db();
$session = get_current_session($pdo);
$sessionId = (int) $session['id'];

$action = $_REQUEST['action'] ?? 'list_fees';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'list_fees') {
        $month     = trim((string) ($_GET['fee_month'] ?? ''));
        $status    = trim((string) ($_GET['status'] ?? ''));
        $studentId = (int) ($_GET['student_id'] ?? 0);
        $q         = trim((string) ($_GET['q'] ?? ''));

        $where = ['vp.session_id = ?'];
        $params = [$sessionId];

        if ($user['role'] === 'student') {
            $where[] = 'vp.student_id = ?';
            $params[] = (int) ($user['meta']['student_id'] ?? 0);
        } elseif ($user['role'] === 'parent') {
            $childIds = parent_child_student_ids($pdo, (int) ($user['meta']['parent_id'] ?? 0));
            if (empty($childIds)) {
                json_response(['success' => true, 'fees' => [], 'payments' => []]);
            }
            if ($studentId > 0 && in_array($studentId, $childIds, true)) {
                $where[] = 'vp.student_id = ?';
                $params[] = $studentId;
            } else {
                $ph = implode(',', array_fill(0, count($childIds), '?'));
                $where[] = "vp.student_id IN ({$ph})";
                $params = array_merge($params, $childIds);
            }
        } else {
            if ($studentId > 0) {
                $where[] = 'vp.student_id = ?';
                $params[] = $studentId;
            }
        }

        if ($month !== '') {
            $where[] = 'vfs.fee_month = ?';
            $params[] = $month;
        }
        if ($status !== '') {
            $where[] = 'vfs.status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $where[] = '(vp.full_name LIKE ? OR vp.admission_no LIKE ? OR vfs.fee_title LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);
        $stmt = $pdo->prepare(
            "SELECT vfs.*, vp.full_name, vp.admission_no, vp.class_name, vp.section_name
             FROM v_student_fee_summary vfs
             JOIN v_student_profiles vp ON vp.enrollment_id = vfs.enrollment_id
             WHERE {$whereSql}
             ORDER BY FIELD(vfs.status,'overdue','unpaid','partial','paid'), vfs.due_date ASC, vp.full_name ASC"
        );
        $stmt->execute($params);
        $fees = $stmt->fetchAll();

        // Payment History
        $payStmt = $pdo->prepare(
            "SELECT fp.*, sf.fee_month, fs.fee_title, vp.full_name, vp.admission_no, vp.class_name, vp.section_name
             FROM fee_payments fp
             JOIN student_fees sf ON sf.id = fp.student_fee_id
             JOIN fee_structures fs ON fs.id = sf.fee_structure_id
             JOIN v_student_profiles vp ON vp.enrollment_id = sf.enrollment_id
             WHERE " . str_replace('vfs.', 'sf.', $whereSql) . "
             ORDER BY fp.payment_date DESC, fp.id DESC
             LIMIT 100"
        );
        // Strip vfs.fee_title reference if q was used
        $payWhere = [];
        $payParams = [$sessionId];
        if ($user['role'] === 'student') {
            $payWhere[] = 'vp.student_id = ?';
            $payParams[] = (int) ($user['meta']['student_id'] ?? 0);
        } elseif ($user['role'] === 'parent') {
            $childIds = parent_child_student_ids($pdo, (int) ($user['meta']['parent_id'] ?? 0));
            if ($studentId > 0 && in_array($studentId, $childIds, true)) {
                $payWhere[] = 'vp.student_id = ?';
                $payParams[] = $studentId;
            } else {
                $ph = implode(',', array_fill(0, count($childIds), '?'));
                $payWhere[] = "vp.student_id IN ({$ph})";
                $payParams = array_merge($payParams, $childIds);
            }
        } elseif ($studentId > 0) {
            $payWhere[] = 'vp.student_id = ?';
            $payParams[] = $studentId;
        }
        if ($month !== '') {
            $payWhere[] = 'sf.fee_month = ?';
            $payParams[] = $month;
        }
        if ($q !== '') {
            $payWhere[] = '(vp.full_name LIKE ? OR vp.admission_no LIKE ? OR fs.fee_title LIKE ?)';
            $like = '%' . $q . '%';
            array_push($payParams, $like, $like, $like);
        }
        $payWhereSql = empty($payWhere) ? '1=1' : implode(' AND ', $payWhere);
        $payStmt = $pdo->prepare(
            "SELECT fp.*, sf.fee_month, fs.fee_title, vp.full_name, vp.admission_no, vp.class_name, vp.section_name
             FROM fee_payments fp
             JOIN student_fees sf ON sf.id = fp.student_fee_id
             JOIN fee_structures fs ON fs.id = sf.fee_structure_id
             JOIN v_student_profiles vp ON vp.enrollment_id = sf.enrollment_id
             WHERE vp.session_id = ? AND {$payWhereSql}
             ORDER BY fp.payment_date DESC, fp.id DESC
             LIMIT 100"
        );
        $payStmt->execute($payParams);

        json_response([
            'success' => true,
            'fees' => $fees,
            'payments' => $payStmt->fetchAll(),
        ]);
    }

    if ($action === 'receipt') {
        $paymentId = (int) ($_GET['payment_id'] ?? 0);
        $stmt = $pdo->prepare(
            "SELECT fp.*, sf.fee_month, sf.amount_due, sf.discount_amount, fs.fee_title, fs.fee_category,
                    vp.student_id, vp.full_name, vp.admission_no, vp.class_name, vp.section_name, vp.roll_number,
                    u_col.full_name AS collected_by_name
             FROM fee_payments fp
             JOIN student_fees sf ON sf.id = fp.student_fee_id
             JOIN fee_structures fs ON fs.id = sf.fee_structure_id
             JOIN v_student_profiles vp ON vp.enrollment_id = sf.enrollment_id
             JOIN users u_col ON u_col.id = fp.collected_by
             WHERE fp.id = ? LIMIT 1"
        );
        $stmt->execute([$paymentId]);
        $rec = $stmt->fetch();
        if (!$rec || !user_can_access_student($pdo, $user, (int) $rec['student_id'], $sessionId)) {
            json_response(['success' => false, 'message' => 'Receipt not found or unauthorized.'], 403);
        }
        json_response(['success' => true, 'receipt' => $rec]);
    }

    json_response(['success' => false, 'message' => 'Unknown action.'], 400);
}

// POST Mutations (Admin only)
require_auth(['admin']);
require_csrf_or_fail();

if ($action === 'create_structure') {
    $classId  = (int) ($_POST['class_id'] ?? 0);
    $title    = trim((string) ($_POST['fee_title'] ?? ''));
    $category = trim((string) ($_POST['fee_category'] ?? 'Tuition'));
    $amount   = (float) ($_POST['amount'] ?? 0);
    $freq     = trim((string) ($_POST['frequency'] ?? 'Monthly'));
    $dueDay   = max(1, min(28, (int) ($_POST['due_day'] ?? 10)));

    if ($classId <= 0 || $title === '' || $amount <= 0) {
        json_response(['success' => false, 'message' => 'Class, fee title, and positive amount are required.'], 422);
    }

    $pdo->prepare(
        "INSERT INTO fee_structures (session_id, class_id, fee_title, fee_category, amount, frequency, due_day)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    )->execute([$sessionId, $classId, $title, $category, $amount, $freq, $dueDay]);

    json_response(['success' => true, 'message' => "Fee structure '{$title}' created."]);
}

if ($action === 'assign_fees') {
    $structureId = (int) ($_POST['fee_structure_id'] ?? 0);
    $feeMonth    = trim((string) ($_POST['fee_month'] ?? date('Y-m')));
    $dueDate     = trim((string) ($_POST['due_date'] ?? ''));
    $studentId   = (int) ($_POST['student_id'] ?? 0);
    $discount    = max(0.0, (float) ($_POST['discount_amount'] ?? 0));

    $fsStmt = $pdo->prepare("SELECT * FROM fee_structures WHERE id = ? LIMIT 1");
    $fsStmt->execute([$structureId]);
    $fs = $fsStmt->fetch();
    if (!$fs || !preg_match('/^\d{4}-\d{2}$/', $feeMonth) || $dueDate === '') {
        json_response(['success' => false, 'message' => 'Invalid fee structure, month, or due date.'], 422);
    }

    $amountDue = (float) $fs['amount'];
    if ($discount > $amountDue) {
        json_response(['success' => false, 'message' => 'Discount cannot exceed fee amount.'], 422);
    }

    try {
        $pdo->beginTransaction();

        if ($studentId > 0) {
            $enrStmt = $pdo->prepare("SELECT id FROM enrollments WHERE student_id = ? AND session_id = ? AND status = 'active' LIMIT 1");
            $enrStmt->execute([$studentId, $sessionId]);
            $enrollments = $enrStmt->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $enrStmt = $pdo->prepare("SELECT id FROM enrollments WHERE class_id = ? AND session_id = ? AND status = 'active'");
            $enrStmt->execute([(int) $fs['class_id'], $sessionId]);
            $enrollments = $enrStmt->fetchAll(PDO::FETCH_COLUMN);
        }

        $ins = $pdo->prepare(
            "INSERT IGNORE INTO student_fees (enrollment_id, fee_structure_id, fee_month, amount_due, discount_amount, due_date, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $status = ($dueDate < date('Y-m-d')) ? 'overdue' : 'unpaid';
        $assigned = 0;
        foreach ($enrollments as $enrId) {
            $ins->execute([(int) $enrId, $structureId, $feeMonth, $amountDue, $discount, $dueDate, $status]);
            $assigned += $ins->rowCount();
        }

        $pdo->commit();
        json_response(['success' => true, 'message' => "Generated {$assigned} new fee invoice(s) for {$feeMonth}."]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

if ($action === 'record_payment') {
    $studentFeeId = (int) ($_POST['student_fee_id'] ?? 0);
    $amountPaid   = (float) ($_POST['amount_paid'] ?? 0);
    $paymentDate  = trim((string) ($_POST['payment_date'] ?? date('Y-m-d')));
    $paymentMode  = trim((string) ($_POST['payment_mode'] ?? 'UPI'));
    $txnRef       = trim((string) ($_POST['transaction_ref'] ?? ''));
    $remarks      = trim((string) ($_POST['remarks'] ?? ''));

    if ($studentFeeId <= 0 || $amountPaid <= 0) {
        json_response(['success' => false, 'message' => 'Valid invoice and positive payment amount required.'], 422);
    }

    try {
        $pdo->beginTransaction();

        $sfStmt = $pdo->prepare("SELECT * FROM v_student_fee_summary WHERE student_fee_id = ? LIMIT 1");
        $sfStmt->execute([$studentFeeId]);
        $fee = $sfStmt->fetch();
        if (!$fee) {
            throw new RuntimeException('Fee invoice not found.');
        }

        $balanceDue = (float) $fee['balance_due'];
        if ($amountPaid > ($balanceDue + 0.01)) {
            throw new RuntimeException('Payment amount exceeds remaining balance of ₹' . number_format($balanceDue, 2));
        }

        $receiptNo = 'REC-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $pdo->prepare(
            "INSERT INTO fee_payments (student_fee_id, receipt_no, amount_paid, payment_date, payment_mode, transaction_ref, remarks, collected_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([$studentFeeId, $receiptNo, $amountPaid, $paymentDate, $paymentMode, $txnRef ?: null, $remarks ?: null, (int) $user['id']]);
        $paymentId = (int) $pdo->lastInsertId();

        $newPaid = (float) $fee['total_paid'] + $amountPaid;
        $netPayable = (float) $fee['net_payable'];
        $newStatus = ($newPaid + 0.01 >= $netPayable) ? 'paid' : 'partial';

        $pdo->prepare("UPDATE student_fees SET status = ? WHERE id = ?")->execute([$newStatus, $studentFeeId]);

        $pdo->commit();
        json_response([
            'success' => true,
            'payment_id' => $paymentId,
            'receipt_no' => $receiptNo,
            'message' => "Payment of ₹" . number_format($amountPaid, 2) . " recorded (Receipt: {$receiptNo}).",
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

json_response(['success' => false, 'message' => 'Unknown action.'], 400);
