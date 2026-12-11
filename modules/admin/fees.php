<?php
/**
 * EDUVANCE – Fee Management, Due Reminders, Atomic Payments & Printable Receipts
 * Accessible by Admin (full control) and Student / Parent (scoped view + receipt printing).
 */
declare(strict_types=1);
require_auth(['admin', 'student', 'parent']);

$isAdmin = ($user['role'] === 'admin');
$sessionId = (int) $currentSession['id'];
$currency = $settings['currency_symbol'] ?? '₹';
$preStudentId = (int) ($_GET['student_id'] ?? 0);

$classes = $isAdmin ? $pdo->query("SELECT id, class_name FROM classes ORDER BY numeric_level")->fetchAll() : [];
$structures = $isAdmin ? $pdo->query(
    "SELECT fs.*, c.class_name FROM fee_structures fs JOIN classes c ON c.id = fs.class_id WHERE fs.session_id = {$sessionId} ORDER BY c.numeric_level, fs.fee_title"
)->fetchAll() : [];

$studentsDropdown = [];
if ($isAdmin) {
    $studentsDropdown = $pdo->query("SELECT student_id, full_name, admission_no, class_name FROM v_student_profiles WHERE student_status='active' ORDER BY full_name")->fetchAll();
} elseif ($user['role'] === 'parent') {
    $cids = parent_child_student_ids($pdo, (int)($user['meta']['parent_id'] ?? 0));
    if (!empty($cids)) {
        $ph = implode(',', array_fill(0, count($cids), '?'));
        $st = $pdo->prepare("SELECT student_id, full_name, admission_no, class_name FROM v_student_profiles WHERE student_id IN ({$ph})");
        $st->execute($cids);
        $studentsDropdown = $st->fetchAll();
    }
}
?>

<!-- Admin Action Bar -->
<?php if ($isAdmin): ?>
<div class="edu-card p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div>
    <h2 class="h6 fw-bold text-navy mb-0">Fee Administration &amp; Billing</h2>
    <div class="small text-muted">Define fee structures, generate monthly invoices, and record payments atomically</div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#feeStructureModal">
      <i class="bi bi-plus-square me-1"></i> New Fee Structure
    </button>
    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#assignFeeModal">
      <i class="bi bi-receipt me-1"></i> Assign Fees / Generate Invoices
    </button>
  </div>
</div>
<?php endif; ?>

<!-- Filters -->
<div class="edu-card p-3 mb-4">
  <div class="row g-2 align-items-end">
    <div class="col-md-3">
      <label for="feeSearch" class="form-label small fw-semibold text-navy mb-1">Search</label>
      <input type="search" id="feeSearch" class="form-control form-control-sm" placeholder="Student, admission no, fee...">
    </div>
    <div class="col-6 col-md-2">
      <label for="feeMonth" class="form-label small fw-semibold text-navy mb-1">Month</label>
      <input type="month" id="feeMonth" class="form-control form-control-sm">
    </div>
    <div class="col-6 col-md-2">
      <label for="feeStatus" class="form-label small fw-semibold text-navy mb-1">Status</label>
      <select id="feeStatus" class="form-select form-select-sm">
        <option value="">All Statuses</option>
        <option value="overdue">Overdue</option>
        <option value="unpaid">Unpaid</option>
        <option value="partial">Partial</option>
        <option value="paid">Paid</option>
      </select>
    </div>
    <?php if (!empty($studentsDropdown)): ?>
    <div class="col-md-3">
      <label for="feeStudentId" class="form-label small fw-semibold text-navy mb-1">Student</label>
      <select id="feeStudentId" class="form-select form-select-sm">
        <option value="0">All Accessible Students</option>
        <?php foreach ($studentsDropdown as $sd): ?>
          <option value="<?= (int)$sd['student_id'] ?>" <?= $preStudentId === (int)$sd['student_id'] ? 'selected' : '' ?>>
            <?= e($sd['full_name']) ?> (<?= e($sd['class_name']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <div class="col-md-2">
      <button type="button" class="btn btn-sm btn-light border w-100" id="clearFeeFiltersBtn">Reset Filters</button>
    </div>
  </div>
</div>

<!-- Pending & Due Reminders Summary Banner -->
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="kpi-card py-3">
      <div><div class="kpi-label">Filtered Billed</div><div class="kpi-value" id="feeSumBilled">—</div></div>
      <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-file-earmark-spreadsheet"></i></span>
    </div>
  </div>
  <div class="col-md-4">
    <div class="kpi-card py-3">
      <div><div class="kpi-label">Filtered Collected</div><div class="kpi-value text-teal" id="feeSumPaid">—</div></div>
      <span class="kpi-icon bg-teal-soft text-teal"><i class="bi bi-check2-circle"></i></span>
    </div>
  </div>
  <div class="col-md-4">
    <div class="kpi-card py-3">
      <div><div class="kpi-label">Pending / Due Balance</div><div class="kpi-value text-danger" id="feeSumBalance">—</div></div>
      <span class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-exclamation-circle"></i></span>
    </div>
  </div>
</div>

<!-- Fee Invoices Table -->
<div class="edu-card p-3 mb-4">
  <h3 class="h6 fw-bold text-navy mb-3">Student Fee Invoices &amp; Due Status</h3>
  <div class="table-wrapper" tabindex="0" role="region" aria-label="Fee invoices">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Student</th>
          <th>Fee Description</th>
          <th>Month</th>
          <th>Due Date</th>
          <th>Net Payable</th>
          <th>Paid</th>
          <th>Balance</th>
          <th>Status</th>
          <?php if ($isAdmin): ?><th class="text-end">Action</th><?php endif; ?>
        </tr>
      </thead>
      <tbody id="feesTbody">
        <tr><td colspan="9" class="text-center py-4 text-muted">Loading fee records...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Payment History & Receipts Table -->
<div class="edu-card p-3">
  <h3 class="h6 fw-bold text-navy mb-3">Payment History &amp; Receipts</h3>
  <div class="table-wrapper" tabindex="0" role="region" aria-label="Payment receipts">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Receipt No</th>
          <th>Student</th>
          <th>Fee Title (Month)</th>
          <th>Date</th>
          <th>Mode</th>
          <th>Amount Paid</th>
          <th class="text-end">Receipt</th>
        </tr>
      </thead>
      <tbody id="paymentsTbody">
        <tr><td colspan="7" class="text-center py-4 text-muted">Loading payment history...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Admin Modals -->
<?php if ($isAdmin): ?>
<div class="modal fade" id="feeStructureModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="feeStructureForm">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold">Create Fee Structure</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="action" value="create_structure">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Class *</label>
          <select name="class_id" class="form-select" required>
            <?php foreach ($classes as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['class_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Fee Title *</label>
          <input type="text" name="fee_title" class="form-control" placeholder="e.g. Science Lab & Library Fee" required>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Category</label>
            <select name="fee_category" class="form-select">
              <option>Tuition</option><option>Lab</option><option>Library</option><option>Exam</option><option>Transport</option><option>Sports</option><option>Misc</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Frequency</label>
            <select name="frequency" class="form-select">
              <option>Monthly</option><option>Quarterly</option><option>Annual</option><option>One-Time</option>
            </select>
          </div>
        </div>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label small fw-semibold">Amount (<?= e($currency) ?>) *</label>
            <input type="number" name="amount" min="1" step="0.01" class="form-control" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Due Day of Month</label>
            <input type="number" name="due_day" min="1" max="28" value="10" class="form-control">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Structure</button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="assignFeeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="assignFeeForm">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold">Assign Fee Structure to Students</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="action" value="assign_fees">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Fee Structure *</label>
          <select name="fee_structure_id" class="form-select" required>
            <?php foreach ($structures as $fs): ?>
              <option value="<?= (int)$fs['id'] ?>"><?= e($fs['class_name'] . ' – ' . $fs['fee_title'] . ' (' . $currency . $fs['amount'] . ')') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Billing Month *</label>
            <input type="month" name="fee_month" class="form-control" value="<?= date('Y-m') ?>" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Due Date *</label>
            <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-15') ?>" required>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Target Student (Leave blank for whole class)</label>
          <select name="student_id" class="form-select">
            <option value="0">Entire Class Enrolled in Selected Structure</option>
            <?php foreach ($studentsDropdown as $sd): ?>
              <option value="<?= (int)$sd['student_id'] ?>"><?= e($sd['full_name']) ?> (<?= e($sd['class_name']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="form-label small fw-semibold">Discount (<?= e($currency) ?>)</label>
          <input type="number" name="discount_amount" min="0" step="0.01" value="0" class="form-control">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Generate Invoices</button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="recordPaymentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="recordPaymentForm">
      <div class="modal-header bg-navy text-white">
        <h2 class="modal-title h6 fw-bold">Record Fee Payment</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="action" value="record_payment">
        <input type="hidden" name="student_fee_id" id="payFeeId">
        <div class="alert alert-light border small mb-3" id="paySummaryBox"></div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Amount (<?= e($currency) ?>) *</label>
            <input type="number" name="amount_paid" id="payAmount" step="0.01" min="1" class="form-control" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Payment Date *</label>
            <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Payment Mode</label>
            <select name="payment_mode" class="form-select">
              <option>UPI</option><option>Card</option><option>Bank Transfer</option><option>Cash</option><option>Cheque</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Transaction Ref</label>
            <input type="text" name="transaction_ref" class="form-control" placeholder="UPI/NEFT Ref">
          </div>
        </div>
        <div>
          <label class="form-label small fw-semibold">Remarks</label>
          <input type="text" name="remarks" class="form-control" placeholder="Optional note">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-teal">Confirm Payment &amp; Issue Receipt</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Printable Receipt Modal -->
<div class="modal fade" id="receiptModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-navy text-white no-print">
        <h2 class="modal-title h6 fw-bold">Official Fee Payment Receipt</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="receiptBody"></div>
      <div class="modal-footer no-print">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print Receipt</button>
      </div>
    </div>
  </div>
</div>

<?php
$isAdminJs = $isAdmin ? 'true' : 'false';
$currJs = json_encode($currency);
$schoolNameJs = json_encode($settings['school_name'] ?? 'Eduvance International Academy');
$pageScript = <<<JS
$(function () {
  const isAdmin = {$isAdminJs};
  const curr = {$currJs};
  const schoolName = {$schoolNameJs};
  const receiptModal = new bootstrap.Modal('#receiptModal');
  const payModal = isAdmin ? new bootstrap.Modal('#recordPaymentModal') : null;

  function loadFees() {
    Eduvance.apiGet('ajax/fees_api.php', {
      action: 'list_fees',
      q: $('#feeSearch').val().trim(),
      fee_month: $('#feeMonth').val(),
      status: $('#feeStatus').val(),
      student_id: $('#feeStudentId').length ? $('#feeStudentId').val() : 0
    }).done(function (res) {
      if (!res.success) return;
      const fees = res.fees || [];
      const payments = res.payments || [];

      let sumBilled = 0, sumPaid = 0, sumBal = 0;
      fees.forEach(f => {
        sumBilled += Number(f.net_payable);
        sumPaid += Number(f.total_paid);
        sumBal += Math.max(0, Number(f.balance_due));
      });
      $('#feeSumBilled').text(curr + sumBilled.toLocaleString('en-IN', {minimumFractionDigits:2}));
      $('#feeSumPaid').text(curr + sumPaid.toLocaleString('en-IN', {minimumFractionDigits:2}));
      $('#feeSumBalance').text(curr + sumBal.toLocaleString('en-IN', {minimumFractionDigits:2}));

      if (!fees.length) {
        $('#feesTbody').html('<tr><td colspan="9" class="text-center py-4 text-muted">No fee invoices match filters.</td></tr>');
      } else {
        $('#feesTbody').html(fees.map(f => {
          const stBadge = f.status === 'paid' ? 'bg-success-subtle text-success'
                        : (f.status === 'overdue' ? 'bg-danger text-white'
                        : (f.status === 'partial' ? 'bg-warning-subtle text-warning' : 'bg-info-subtle text-info'));
          const bal = Math.max(0, Number(f.balance_due));
          const actTd = isAdmin
            ? `<td class="text-end">` + (bal > 0
                ? `<button type="button" class="btn btn-sm btn-teal pay-fee-btn" data-id="\${f.student_fee_id}" data-bal="\${bal}" data-title="\${Eduvance.escapeHtml(f.full_name + ' — ' + f.fee_title + ' (' + f.fee_month + ')')}"><i class="bi bi-cash me-1"></i>Collect</button>`
                : `<span class="small text-success fw-semibold"><i class="bi bi-check-all"></i> Settled</span>`) + `</td>`
            : '';
          return `<tr>
            <td><div class="fw-semibold text-navy">\${Eduvance.escapeHtml(f.full_name)}</div><div class="small text-muted">\${Eduvance.escapeHtml(f.class_name + ' ' + f.section_name)}</div></td>
            <td>\${Eduvance.escapeHtml(f.fee_title)}</td>
            <td><span class="font-monospace small">\${Eduvance.escapeHtml(f.fee_month)}</span></td>
            <td>\${Eduvance.escapeHtml(f.due_date)}</td>
            <td>\${curr}\${Number(f.net_payable).toFixed(2)}</td>
            <td class="text-teal fw-semibold">\${curr}\${Number(f.total_paid).toFixed(2)}</td>
            <td class="\${bal > 0 ? 'text-danger fw-bold' : ''}">\${curr}\${bal.toFixed(2)}</td>
            <td><span class="badge \${stBadge} text-uppercase">\${Eduvance.escapeHtml(f.status)}</span></td>
            \${actTd}
          </tr>`;
        }).join(''));
      }

      if (!payments.length) {
        $('#paymentsTbody').html('<tr><td colspan="7" class="text-center py-4 text-muted">No payment receipts found.</td></tr>');
      } else {
        $('#paymentsTbody').html(payments.map(p => `
          <tr>
            <td><span class="font-monospace fw-semibold text-primary">\${Eduvance.escapeHtml(p.receipt_no)}</span></td>
            <td>\${Eduvance.escapeHtml(p.full_name)} <small class="text-muted">(\${Eduvance.escapeHtml(p.class_name)})</small></td>
            <td>\${Eduvance.escapeHtml(p.fee_title)} <small class="text-muted">(\${Eduvance.escapeHtml(p.fee_month)})</small></td>
            <td>\${Eduvance.escapeHtml(p.payment_date)}</td>
            <td><span class="badge bg-light text-navy border">\${Eduvance.escapeHtml(p.payment_mode)}</span></td>
            <td class="fw-bold text-teal">\${curr}\${Number(p.amount_paid).toFixed(2)}</td>
            <td class="text-end">
              <button type="button" class="btn btn-sm btn-outline-primary view-receipt-btn" data-id="\${p.id}">
                <i class="bi bi-printer me-1"></i> Receipt
              </button>
            </td>
          </tr>
        `).join(''));
      }
    });
  }

  let ft = null;
  $('#feeSearch').on('input', function () { clearTimeout(ft); ft = setTimeout(loadFees, 250); });
  $('#feeMonth, #feeStatus, #feeStudentId').on('change', loadFees);
  $('#clearFeeFiltersBtn').on('click', function () {
    $('#feeSearch, #feeMonth, #feeStatus').val('');
    if ($('#feeStudentId').length) $('#feeStudentId').val('0');
    loadFees();
  });

  if (isAdmin) {
    $('#feeStructureForm, #assignFeeForm').on('submit', function (e) {
      e.preventDefault();
      const form = this;
      Eduvance.apiPost('ajax/fees_api.php', $(this).serialize())
        .done(function (res) {
          Eduvance.toast(res.message, 'success');
          bootstrap.Modal.getInstance($(form).closest('.modal')[0]).hide();
          setTimeout(() => location.reload(), 600);
        })
        .fail(function (xhr) {
          Eduvance.toast(xhr.responseJSON?.message || 'Operation failed.', 'danger');
        });
    });

    $(document).on('click', '.pay-fee-btn', function () {
      $('#payFeeId').val($(this).data('id'));
      $('#payAmount').val(Number($(this).data('bal')).toFixed(2)).attr('max', $(this).data('bal'));
      $('#paySummaryBox').text($(this).data('title') + ' — Balance Due: ' + curr + Number($(this).data('bal')).toFixed(2));
      payModal.show();
    });

    $('#recordPaymentForm').on('submit', function (e) {
      e.preventDefault();
      Eduvance.apiPost('ajax/fees_api.php', $(this).serialize())
        .done(function (res) {
          Eduvance.toast(res.message, 'success');
          payModal.hide();
          loadFees();
          if (res.payment_id) openReceipt(res.payment_id);
        })
        .fail(function (xhr) {
          Eduvance.toast(xhr.responseJSON?.message || 'Payment failed.', 'danger');
        });
    });
  }

  function openReceipt(paymentId) {
    $('#receiptBody').html('<div class="text-center py-4 text-muted">Generating receipt...</div>');
    receiptModal.show();
    Eduvance.apiGet('ajax/fees_api.php', { action: 'receipt', payment_id: paymentId })
      .done(function (res) {
        const r = res.receipt;
        $('#receiptBody').html(`
          <div class="p-3 border rounded-4">
            <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
              <div>
                <h3 class="h5 fw-bold text-navy mb-0">\${Eduvance.escapeHtml(schoolName)}</h3>
                <div class="small text-muted">Official Fee Payment Receipt</div>
              </div>
              <div class="text-end">
                <div class="fw-bold text-primary font-monospace">\${Eduvance.escapeHtml(r.receipt_no)}</div>
                <div class="small text-muted">Date: \${Eduvance.escapeHtml(r.payment_date)}</div>
              </div>
            </div>
            <div class="row g-2 small mb-3">
              <div class="col-6"><strong>Student:</strong> \${Eduvance.escapeHtml(r.full_name)}</div>
              <div class="col-6"><strong>Admission No:</strong> \${Eduvance.escapeHtml(r.admission_no)}</div>
              <div class="col-6"><strong>Class:</strong> \${Eduvance.escapeHtml(r.class_name + ' ' + r.section_name)} (Roll #\${r.roll_number})</div>
              <div class="col-6"><strong>Payment Mode:</strong> \${Eduvance.escapeHtml(r.payment_mode)} \${r.transaction_ref ? '(' + Eduvance.escapeHtml(r.transaction_ref) + ')' : ''}</div>
            </div>
            <table class="table table-bordered table-sm mb-3">
              <thead class="table-light"><tr><th>Fee Description</th><th>Billing Month</th><th class="text-end">Amount Paid</th></tr></thead>
              <tbody>
                <tr>
                  <td>\${Eduvance.escapeHtml(r.fee_title)} (\${Eduvance.escapeHtml(r.fee_category)})</td>
                  <td>\${Eduvance.escapeHtml(r.fee_month)}</td>
                  <td class="text-end fw-bold">\${curr}\${Number(r.amount_paid).toFixed(2)}</td>
                </tr>
              </tbody>
            </table>
            <div class="d-flex justify-content-between small text-muted">
              <span>Collected by: \${Eduvance.escapeHtml(r.collected_by_name)}</span>
              <span>Status: <strong class="text-success">PAID / VERIFIED</strong></span>
            </div>
          </div>
        `);
      });
  }

  $(document).on('click', '.view-receipt-btn', function () {
    openReceipt($(this).data('id'));
  });

  loadFees();
});
JS;
?>
