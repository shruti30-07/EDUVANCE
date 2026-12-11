<?php
/**
 * EDUVANCE – Smart Student Performance Analytics (Powered by Python 3 Engine)
 */
declare(strict_types=1);
require_auth(['admin', 'teacher', 'student', 'parent']);

$canFilterClass = in_array($user['role'], ['admin', 'teacher'], true);
$classes = $canFilterClass ? $pdo->query("SELECT id, class_name FROM classes ORDER BY numeric_level")->fetchAll() : [];
?>

<!-- Python Analytics Header Banner -->
<div class="edu-card p-3 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
  <div>
    <div class="d-flex align-items-center gap-2">
      <span class="badge bg-teal-soft text-teal"><i class="bi bi-filetype-py me-1"></i>Python 3 Analytics Engine</span>
      <span class="small text-muted" id="pyEngineVersion">Ready</span>
    </div>
    <h2 class="h5 fw-bold text-navy mb-0 mt-1">Smart Student Performance &amp; Early-Risk Analytics</h2>
    <p class="small text-muted mb-0">Uses Ordinary Least Squares (OLS) exam trend slopes, cohort subject benchmarks, and explainable multi-factor risk scoring.</p>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <?php if ($canFilterClass): ?>
      <select id="pyClassFilter" class="form-select form-select-sm" style="width:auto;">
        <option value="0">All Accessible Grades</option>
        <?php foreach ($classes as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['class_name']) ?></option><?php endforeach; ?>
      </select>
    <?php endif; ?>
    <button type="button" class="btn btn-sm btn-primary" id="runPythonBtn">
      <i class="bi bi-play-fill me-1"></i> Run Analysis
    </button>
    <button type="button" class="btn btn-sm btn-teal" id="exportPythonBtn">
      <i class="bi bi-download me-1"></i> Generate CSV &amp; HTML Report
    </button>
  </div>
</div>

<!-- Exported Report Download Links -->
<div id="exportBanner" class="alert alert-success border-0 shadow-sm rounded-4 d-none mb-4"></div>

<!-- KPI Summary -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="kpi-card h-100">
      <div><div class="kpi-label">Analyzed</div><div class="kpi-value" id="pyTotal">—</div><small class="text-muted">Cohort avg: <span id="pyAvgScore">—</span></small></div>
      <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-people-fill"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="kpi-card h-100">
      <div><div class="kpi-label">Improving</div><div class="kpi-value text-teal" id="pyImproving">—</div><small class="text-muted">Positive slope (&ge; +4/exam)</small></div>
      <span class="kpi-icon bg-teal-soft text-teal"><i class="bi bi-graph-up-arrow"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="kpi-card h-100">
      <div><div class="kpi-label">Declining</div><div class="kpi-value text-danger" id="pyDeclining">—</div><small class="text-muted">Negative slope (&le; -4/exam)</small></div>
      <span class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-graph-down-arrow"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="kpi-card h-100">
      <div><div class="kpi-label">Needs Attention</div><div class="kpi-value text-warning" id="pyAttention">—</div><small class="text-muted">Explainable rule flags</small></div>
      <span class="kpi-icon bg-warning-subtle text-warning"><i class="bi bi-shield-exclamation"></i></span>
    </div>
  </div>
</div>

<!-- Subject Comparison Chart & Table -->
<div class="row g-3 mb-4">
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <h3 class="h6 fw-bold text-navy mb-2">Subject-Wise Performance Comparison (Mean vs Median %)</h3>
      <div style="height:260px;"><canvas id="pySubjectChart"></canvas></div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <h3 class="h6 fw-bold text-navy mb-2">Statistical Subject Benchmarks</h3>
      <div class="table-wrapper" style="max-height:260px;">
        <table class="table table-sm align-middle">
          <thead><tr><th>Subject</th><th>Mean %</th><th>Median %</th><th>Std Dev</th><th>Pass Rate</th></tr></thead>
          <tbody id="pySubjectTbody"></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Explainable Student Lists -->
<div class="row g-3">
  <!-- Needs Academic Attention -->
  <div class="col-12">
    <div class="edu-card p-3">
      <h3 class="h6 fw-bold text-navy mb-3"><i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>Students Needing Academic Attention (Explainable Risk Factors)</h3>
      <div class="table-wrapper" style="max-height:300px;">
        <table class="table table-hover align-middle">
          <thead><tr><th>Student</th><th>Class</th><th>Attendance</th><th>Latest Avg</th><th>Risk Score</th><th>Explainable Reasons</th></tr></thead>
          <tbody id="pyAttentionTbody"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Improving Students -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <h3 class="h6 fw-bold text-navy mb-3"><i class="bi bi-arrow-up-right-circle-fill text-teal me-2"></i>Improving Trajectory</h3>
      <div class="table-wrapper" style="max-height:300px;">
        <table class="table table-sm table-hover align-middle">
          <thead><tr><th>Student</th><th>First &rarr; Latest</th><th>Gain</th><th>Slope</th></tr></thead>
          <tbody id="pyImprovingTbody"></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Declining Students -->
  <div class="col-lg-6">
    <div class="edu-card p-3 h-100">
      <h3 class="h6 fw-bold text-navy mb-3"><i class="bi bi-arrow-down-right-circle-fill text-danger me-2"></i>Declining Trajectory</h3>
      <div class="table-wrapper" style="max-height:300px;">
        <table class="table table-sm table-hover align-middle">
          <thead><tr><th>Student</th><th>First &rarr; Latest</th><th>Drop</th><th>Slope</th></tr></thead>
          <tbody id="pyDecliningTbody"></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php
$pageScript = <<<JS
$(function () {
  let subChart = null;

  function runPythonAnalytics(exportFlag = false) {
    const \$btn = exportFlag ? $('#exportPythonBtn') : $('#runPythonBtn');
    Eduvance.setBtnLoading(\$btn, true, exportFlag ? 'Generating...' : 'Analyzing...');
    Eduvance.apiGet('ajax/analytics_api.php', {
      class_id: $('#pyClassFilter').length ? $('#pyClassFilter').val() : 0,
      export: exportFlag ? 1 : 0
    }).done(function (res) {
      if (!res.success) return;
      const a = res.analytics;
      const s = a.summary;
      $('#pyEngineVersion').text(a.engine + ' • ' + a.generated_at);
      $('#pyTotal').text(s.total_students_analyzed);
      $('#pyAvgScore').text(s.cohort_avg_score + '%');
      $('#pyImproving').text(s.improving_count);
      $('#pyDeclining').text(s.declining_count);
      $('#pyAttention').text(s.attention_count);

      if (a.exported_files) {
        const csvUrl = Eduvance.url('reports/' + a.exported_files.csv);
        const htmlUrl = Eduvance.url('reports/' + a.exported_files.html);
        $('#exportBanner').html(`
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><i class="bi bi-check-circle-fill me-2"></i><strong>Python Reports Generated:</strong> Download standalone CSV or HTML executive report.</span>
            <div class="d-flex gap-2">
              <a href="\${csvUrl}" download class="btn btn-sm btn-success"><i class="bi bi-filetype-csv me-1"></i> Download CSV</a>
              <a href="\${htmlUrl}" target="_blank" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-code me-1"></i> Open HTML Report</a>
            </div>
          </div>
        `).removeClass('d-none');
      }

      // Subject chart & table
      const subs = a.subject_benchmarks || [];
      if (subChart) subChart.destroy();
      if (subs.length) {
        subChart = new Chart(document.getElementById('pySubjectChart'), {
          type: 'bar',
          data: {
            labels: subs.map(x => x.subject_name),
            datasets: [
              { label: 'Mean %', data: subs.map(x => x.mean_pct), backgroundColor: '#1E4ED8', borderRadius: 6 },
              { label: 'Median %', data: subs.map(x => x.median_pct), backgroundColor: '#0D9488', borderRadius: 6 }
            ]
          },
          options: { responsive: true, maintainAspectRatio: false, scales: { y: { min: 0, max: 100 } } }
        });
      }
      $('#pySubjectTbody').html(subs.length ? subs.map(x => `
        <tr>
          <td><strong>\${Eduvance.escapeHtml(x.subject_name)}</strong></td>
          <td class="fw-semibold text-primary">\${x.mean_pct}%</td>
          <td>\${x.median_pct}%</td>
          <td>&plusmn;\${x.std_dev}</td>
          <td><span class="badge bg-teal-soft text-teal">\${x.pass_rate_pct}%</span></td>
        </tr>
      `).join('') : '<tr><td colspan="5" class="text-center text-muted py-3">No subject scores available.</td></tr>');

      // Needs Attention
      const att = a.needs_attention || [];
      $('#pyAttentionTbody').html(att.length ? att.map(st => {
        const rCls = st.risk_level === 'High' ? 'bg-danger' : 'bg-warning text-dark';
        return `<tr>
          <td><strong>\${Eduvance.escapeHtml(st.full_name)}</strong> <small class="text-muted">(\${Eduvance.escapeHtml(st.admission_no)})</small></td>
          <td>\${Eduvance.escapeHtml(st.class_name + ' ' + st.section_name)}</td>
          <td>\${st.attendance_percentage}%</td>
          <td>\${st.latest_exam_pct}%</td>
          <td><span class="badge \${rCls}">\${st.risk_score} (\${st.risk_level})</span></td>
          <td class="small">\${Eduvance.escapeHtml((st.attention_reasons || []).join('; ') || st.weak_subjects.join('; '))}</td>
        </tr>`;
      }).join('') : '<tr><td colspan="6" class="text-center text-muted py-3">No students currently flagged for academic risk.</td></tr>');

      // Improving
      const imp = a.improving_students || [];
      $('#pyImprovingTbody').html(imp.length ? imp.map(st => `
        <tr>
          <td><strong>\${Eduvance.escapeHtml(st.full_name)}</strong> <small class="text-muted">(\${Eduvance.escapeHtml(st.class_name)})</small></td>
          <td>\${st.first_exam_pct}% &rarr; <strong>\${st.latest_exam_pct}%</strong></td>
          <td><span class="badge bg-success-subtle text-success">+\${st.delta_pct}%</span></td>
          <td class="small text-teal fw-semibold">+\${st.trend_slope}/exam</td>
        </tr>
      `).join('') : '<tr><td colspan="4" class="text-center text-muted py-3">No improving trajectory detected in current filter.</td></tr>');

      // Declining
      const dec = a.declining_students || [];
      $('#pyDecliningTbody').html(dec.length ? dec.map(st => `
        <tr>
          <td><strong>\${Eduvance.escapeHtml(st.full_name)}</strong> <small class="text-muted">(\${Eduvance.escapeHtml(st.class_name)})</small></td>
          <td>\${st.first_exam_pct}% &rarr; <strong>\${st.latest_exam_pct}%</strong></td>
          <td><span class="badge bg-danger-subtle text-danger">\${st.delta_pct}%</span></td>
          <td class="small text-danger fw-semibold">\${st.trend_slope}/exam</td>
        </tr>
      `).join('') : '<tr><td colspan="4" class="text-center text-muted py-3">No declining trajectory detected in current filter.</td></tr>');
    }).fail(function (xhr) {
      Eduvance.toast(xhr.responseJSON?.message || 'Python analytics execution failed.', 'danger');
    }).always(function () {
      Eduvance.setBtnLoading(\$btn, false);
    });
  }

  $('#runPythonBtn, #pyClassFilter').on('click change', function (e) {
    if (e.type === 'click' || e.target.id === 'pyClassFilter') runPythonAnalytics(false);
  });
  $('#exportPythonBtn').on('click', () => runPythonAnalytics(true));

  runPythonAnalytics(false);
});
JS;
?>
