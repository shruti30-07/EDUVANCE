#!/usr/bin/env python3
"""
EDUVANCE – Smart Student Performance & Attendance Analytics Engine (Python 3)

Explainable statistical & rule-based analysis:
  1. Ordinary Least Squares (OLS) linear trend slope across chronological exams
     to detect Improving, Declining, and Steady trajectories.
  2. Cohort subject-wise statistical benchmarks (mean, median, std dev, pass rate).
  3. Multi-factor explainable Risk Scoring for students needing academic attention
     (combining attendance deficit, low score average, and negative trend slope).
  4. Automated CSV and HTML analytical report generation into /reports/.

Supports both:
  - Pipe/JSON mode (--stdin): receives structured MySQL query data from PHP
  - Direct MySQL CLI mode (--from-db): connects via mysql-connector-python if installed
"""

from __future__ import annotations

import argparse
import csv
import html
import json
import os
import statistics
import sys
from collections import defaultdict
from datetime import datetime
from pathlib import Path
from typing import Any


def linear_regression_slope(values: list[float]) -> float:
    """Compute OLS slope across equally spaced exam indices [0, 1, ..., n-1]."""
    n = len(values)
    if n < 2:
        return 0.0
    xs = list(range(n))
    mean_x = sum(xs) / n
    mean_y = sum(values) / n
    num = sum((x - mean_x) * (y - mean_y) for x, y in zip(xs, values))
    den = sum((x - mean_x) ** 2 for x in xs)
    return round(num / den, 2) if den > 0 else 0.0


def analyze_payload(payload: dict[str, Any]) -> dict[str, Any]:
    threshold = float(payload.get("attendance_threshold", 75.0))
    passing_pct = float(payload.get("passing_percentage", 35.0))
    students = payload.get("students", [])
    exam_scores = payload.get("exam_scores", [])

    # Group exam scores by student_id -> exam_id (chronological) & by subject
    # exam_scores items: {student_id, exam_id, exam_name, exam_date, subject_name, subject_code, percentage}
    student_exam_map: dict[int, dict[int, list[float]]] = defaultdict(lambda: defaultdict(list))
    exam_meta: dict[int, tuple[str, str]] = {}
    subject_scores: dict[str, list[float]] = defaultdict(list)
    student_subject_latest: dict[int, dict[str, list[float]]] = defaultdict(lambda: defaultdict(list))

    for row in exam_scores:
        sid = int(row["student_id"])
        ex_id = int(row["examination_id"])
        pct = float(row["percentage"])
        subj = str(row["subject_name"])
        exam_meta[ex_id] = (str(row.get("exam_start_date", "")), str(row.get("exam_name", f"Exam {ex_id}")))
        student_exam_map[sid][ex_id].append(pct)
        subject_scores[subj].append(pct)
        student_subject_latest[sid][subj].append(pct)

    # Subject-wise comparison statistics
    subject_benchmarks: list[dict[str, Any]] = []
    subject_means: dict[str, float] = {}
    for subj, vals in sorted(subject_scores.items()):
        mean_val = round(statistics.mean(vals), 2)
        med_val = round(statistics.median(vals), 2)
        stdev_val = round(statistics.stdev(vals), 2) if len(vals) > 1 else 0.0
        pass_rate = round((sum(1 for v in vals if v >= passing_pct) / len(vals)) * 100, 1)
        subject_means[subj] = mean_val
        subject_benchmarks.append({
            "subject_name": subj,
            "samples": len(vals),
            "mean_pct": mean_val,
            "median_pct": med_val,
            "std_dev": stdev_val,
            "min_pct": round(min(vals), 1),
            "max_pct": round(max(vals), 1),
            "pass_rate_pct": pass_rate,
        })
    subject_benchmarks.sort(key=lambda x: x["mean_pct"], reverse=True)

    improving: list[dict[str, Any]] = []
    declining: list[dict[str, Any]] = []
    steady: list[dict[str, Any]] = []
    needs_attention: list[dict[str, Any]] = []
    all_profiles: list[dict[str, Any]] = []

    for stu in students:
        sid = int(stu["student_id"])
        att_pct = float(stu.get("attendance_percentage", 0.0))
        total_days = int(stu.get("total_days", 0))

        # Order exams chronologically by exam_start_date
        ex_entries = []
        for ex_id, pct_list in student_exam_map.get(sid, {}).items():
            ex_date, ex_name = exam_meta[ex_id]
            ex_entries.append((ex_date, ex_id, ex_name, round(statistics.mean(pct_list), 2)))
        ex_entries.sort(key=lambda x: (x[0], x[1]))

        exam_avgs = [x[3] for x in ex_entries]
        slope = linear_regression_slope(exam_avgs)
        overall_avg = round(statistics.mean(exam_avgs), 2) if exam_avgs else 0.0
        first_avg = exam_avgs[0] if exam_avgs else 0.0
        latest_avg = exam_avgs[-1] if exam_avgs else 0.0
        delta = round(latest_avg - first_avg, 2) if len(exam_avgs) >= 2 else 0.0

        if len(exam_avgs) >= 2 and slope >= 4.0 and delta >= 5.0:
            trend = "improving"
        elif len(exam_avgs) >= 2 and slope <= -4.0 and delta <= -5.0:
            trend = "declining"
        else:
            trend = "steady"

        # Weakest subject compared to cohort mean
        weak_subjects = []
        for subj, s_vals in student_subject_latest.get(sid, {}).items():
            s_avg = statistics.mean(s_vals)
            cohort_avg = subject_means.get(subj, 70.0)
            if s_avg < 50.0 or (cohort_avg - s_avg) >= 15.0:
                weak_subjects.append(f"{subj} ({s_avg:.1f}% vs {cohort_avg:.1f}% avg)")

        # Explainable Risk Score (0-100)
        risk_score = 0.0
        reasons: list[str] = []

        if total_days > 0 and att_pct < threshold:
            att_risk = min(40.0, (threshold - att_pct) * 1.6)
            risk_score += att_risk
            reasons.append(f"Attendance {att_pct:.1f}% is below {threshold:.0f}% threshold")

        if exam_avgs and latest_avg < 55.0:
            score_risk = min(35.0, (55.0 - latest_avg) * 1.25)
            risk_score += score_risk
            reasons.append(f"Latest exam average is {latest_avg:.1f}% (< 55%)")

        if trend == "declining":
            trend_risk = min(25.0, abs(slope) * 1.7)
            risk_score += trend_risk
            reasons.append(f"Score declined by {abs(delta):.1f}% across recent exams (slope {slope:+.1f}/exam)")

        if weak_subjects and risk_score < 20:
            risk_score += 10.0

        risk_score = round(min(100.0, risk_score), 1)
        if risk_score >= 50:
            risk_level = "High"
        elif risk_score >= 25:
            risk_level = "Medium"
        else:
            risk_level = "Low"

        profile = {
            "student_id": sid,
            "admission_no": stu.get("admission_no", ""),
            "full_name": stu.get("full_name", ""),
            "class_name": stu.get("class_name", ""),
            "section_name": stu.get("section_name", ""),
            "attendance_percentage": round(att_pct, 1),
            "exam_history": [{"exam_name": x[2], "avg_pct": x[3]} for x in ex_entries],
            "overall_avg_pct": overall_avg,
            "first_exam_pct": first_avg,
            "latest_exam_pct": latest_avg,
            "delta_pct": delta,
            "trend_slope": slope,
            "trend_label": trend,
            "risk_score": risk_score,
            "risk_level": risk_level,
            "weak_subjects": weak_subjects,
            "attention_reasons": reasons,
        }
        all_profiles.append(profile)

        if trend == "improving":
            improving.append(profile)
        elif trend == "declining":
            declining.append(profile)
        else:
            steady.append(profile)

        if risk_score >= 25.0 or (total_days > 0 and att_pct < threshold):
            needs_attention.append(profile)

    improving.sort(key=lambda x: x["delta_pct"], reverse=True)
    declining.sort(key=lambda x: x["delta_pct"])
    needs_attention.sort(key=lambda x: x["risk_score"], reverse=True)

    return {
        "generated_at": datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
        "engine": f"Python {sys.version.split()[0]} Statistical Analytics Engine",
        "parameters": {
            "attendance_threshold": threshold,
            "passing_percentage": passing_pct,
        },
        "summary": {
            "total_students_analyzed": len(all_profiles),
            "improving_count": len(improving),
            "declining_count": len(declining),
            "steady_count": len(steady),
            "attention_count": len(needs_attention),
            "cohort_avg_score": round(statistics.mean([p["overall_avg_pct"] for p in all_profiles if p["exam_history"]]) if any(p["exam_history"] for p in all_profiles) else 0.0, 2),
            "cohort_avg_attendance": round(statistics.mean([p["attendance_percentage"] for p in all_profiles]) if all_profiles else 0.0, 2),
        },
        "improving_students": improving,
        "declining_students": declining,
        "needs_attention": needs_attention,
        "subject_benchmarks": subject_benchmarks,
        "all_students": sorted(all_profiles, key=lambda x: x["overall_avg_pct"], reverse=True),
    }


def export_reports(result: dict[str, Any], export_dir: Path) -> dict[str, str]:
    export_dir.mkdir(parents=True, exist_ok=True)
    stamp = datetime.now().strftime("%Y%m%d_%H%M%S")
    csv_path = export_dir / f"eduvance_analytics_{stamp}.csv"
    html_path = export_dir / f"eduvance_analytics_{stamp}.html"

    with csv_path.open("w", newline="", encoding="utf-8") as f:
        writer = csv.writer(f)
        writer.writerow([
            "Admission No", "Student Name", "Class", "Section",
            "Attendance %", "First Exam %", "Latest Exam %", "Overall Avg %",
            "Change %", "Trend Slope", "Trajectory", "Risk Score", "Risk Level", "Attention Reasons"
        ])
        for s in result["all_students"]:
            writer.writerow([
                s["admission_no"], s["full_name"], s["class_name"], s["section_name"],
                s["attendance_percentage"], s["first_exam_pct"], s["latest_exam_pct"], s["overall_avg_pct"],
                s["delta_pct"], s["trend_slope"], s["trend_label"].title(), s["risk_score"], s["risk_level"],
                "; ".join(s["attention_reasons"]) or "On track"
            ])

    summary = result["summary"]
    rows_html = []
    for s in result["all_students"]:
        badge_color = "#16a34a" if s["trend_label"] == "improving" else ("#dc2626" if s["trend_label"] == "declining" else "#2563eb")
        rows_html.append(
            f"<tr>"
            f"<td>{html.escape(str(s['admission_no']))}</td>"
            f"<td><strong>{html.escape(str(s['full_name']))}</strong></td>"
            f"<td>{html.escape(str(s['class_name']))} {html.escape(str(s['section_name']))}</td>"
            f"<td>{s['attendance_percentage']}%</td>"
            f"<td>{s['overall_avg_pct']}%</td>"
            f"<td>{s['delta_pct']:+.1f}%</td>"
            f"<td><span style='color:{badge_color};font-weight:700'>{html.escape(s['trend_label'].title())}</span></td>"
            f"<td>{s['risk_score']} ({html.escape(s['risk_level'])})</td>"
            f"<td>{html.escape('; '.join(s['attention_reasons']) or 'On track')}</td>"
            f"</tr>"
        )

    report_html = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>EDUVANCE Python Analytics Report</title>
<style>
  body {{ font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; margin: 32px; color: #1e293b; }}
  h1 {{ color: #0f2547; margin-bottom: 4px; }}
  .meta {{ color: #64748b; margin-bottom: 24px; font-size: 14px; }}
  .grid {{ display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 24px; }}
  .card {{ background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; }}
  .card strong {{ display: block; font-size: 22px; color: #0f2547; }}
  table {{ width: 100%; border-collapse: collapse; font-size: 13px; }}
  th, td {{ border: 1px solid #e2e8f0; padding: 8px 10px; text-align: left; }}
  th {{ background: #0f2547; color: #fff; }}
  tr:nth-child(even) {{ background: #f8fafc; }}
</style>
</head>
<body>
  <h1>EDUVANCE – Smart Student Performance Analytics Report</h1>
  <div class="meta">Generated on {html.escape(result['generated_at'])} &bull; Engine: {html.escape(result['engine'])}</div>
  <div class="grid">
    <div class="card"><span>Students Analyzed</span><strong>{summary['total_students_analyzed']}</strong></div>
    <div class="card"><span>Improving Trajectory</span><strong style="color:#0d9488">{summary['improving_count']}</strong></div>
    <div class="card"><span>Declining Trajectory</span><strong style="color:#dc2626">{summary['declining_count']}</strong></div>
    <div class="card"><span>Needs Attention</span><strong style="color:#d97706">{summary['attention_count']}</strong></div>
  </div>
  <table>
    <thead>
      <tr>
        <th>Adm No</th><th>Student</th><th>Class</th><th>Attendance</th>
        <th>Overall Avg</th><th>Trend Delta</th><th>Trajectory</th><th>Risk Score</th><th>Explainable Factors</th>
      </tr>
    </thead>
    <tbody>
      {''.join(rows_html)}
    </tbody>
  </table>
</body>
</html>"""
    html_path.write_text(report_html, encoding="utf-8")
    return {"csv": csv_path.name, "html": html_path.name}


def load_from_mysql() -> dict[str, Any]:
    """Optional standalone DB mode using mysql-connector-python if installed."""
    try:
        import mysql.connector  # type: ignore
    except ImportError as exc:
        raise RuntimeError(
            "mysql-connector-python is not installed. Run `pip install -r python/requirements.txt` "
            "or use `--stdin` mode invoked automatically by EDUVANCE PHP."
        ) from exc

    conn = mysql.connector.connect(
        host=os.environ.get("EDUVANCE_DB_HOST", "127.0.0.1"),
        port=int(os.environ.get("EDUVANCE_DB_PORT", "3306")),
        user=os.environ.get("EDUVANCE_DB_USER", "root"),
        password=os.environ.get("EDUVANCE_DB_PASS", ""),
        database=os.environ.get("EDUVANCE_DB_NAME", "eduvance_db"),
    )
    cur = conn.cursor(dictionary=True)
    cur.execute("SELECT setting_value FROM system_settings WHERE setting_key='attendance_alert_threshold'")
    row = cur.fetchone()
    threshold = float(row["setting_value"]) if row else 75.0

    cur.execute(
        """SELECT vp.student_id, vp.admission_no, vp.full_name, vp.class_name, vp.section_name,
                  COALESCE(vas.total_days, 0) AS total_days,
                  COALESCE(vas.attendance_percentage, 0) AS attendance_percentage
           FROM v_student_profiles vp
           LEFT JOIN v_attendance_summary vas ON vas.enrollment_id = vp.enrollment_id
           WHERE vp.student_status = 'active'"""
    )
    students = cur.fetchall()

    cur.execute(
        """SELECT student_id, examination_id, exam_name, exam_start_date,
                  subject_name, subject_code, percentage
           FROM v_exam_results_summary"""
    )
    scores = cur.fetchall()
    cur.close()
    conn.close()
    return {"attendance_threshold": threshold, "students": students, "exam_scores": scores}


def main() -> int:
    parser = argparse.ArgumentParser(description="EDUVANCE Python Analytics Engine")
    parser.add_argument("--stdin", action="store_true", help="Read JSON payload from stdin")
    parser.add_argument("--from-db", action="store_true", help="Read directly from MySQL")
    parser.add_argument("--export-dir", type=str, default="", help="Optional directory to write CSV/HTML reports")
    args = parser.parse_args()

    if args.from_db:
        payload = load_from_mysql()
    else:
        raw = sys.stdin.read()
        if not raw.strip():
            print(json.dumps({"success": False, "error": "Empty stdin payload"}))
            return 1
        payload = json.loads(raw)

    result = analyze_payload(payload)
    if args.export_dir:
        files = export_reports(result, Path(args.export_dir))
        result["exported_files"] = files

    result["success"] = True
    print(json.dumps(result, default=str))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
