import { useMemo, useState } from "react";
import { Link } from "react-router-dom";
import {
  Activity,
  ArrowRight,
  CalendarDays,
  CheckCircle2,
  Clock,
  LogIn,
  LogOut,
  MapPin,
  Timer,
  TrendingUp,
} from "lucide-react";
import { api, qs } from "../api.js";
import { Empty, Spinner, StatusBadge, fmtDate, useLoad } from "../ui.jsx";

const IN_STATUS_META = {
  on_time: { label: "Tepat waktu", tone: "ok", color: "#0d7a53" },
  tolerance: { label: "Toleransi", tone: "warn", color: "#c68b2c" },
  late: { label: "Terlambat", tone: "bad", color: "#c02f26" },
  none: { label: "Tanpa scan masuk", tone: "prim", color: "#14539a" },
};

const OUT_STATUS_META = {
  normal: { label: "Normal", tone: "ok" },
  early_leave: { label: "Pulang cepat", tone: "warn" },
};

export function fmtDuration(minutes) {
  if (!minutes || minutes <= 0) return "-";
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  if (h === 0) return `${m}m`;
  if (m === 0) return `${h}j`;
  return `${h}j ${m}m`;
}

function DonutChart({ segments, total, centerLabel = "Hari Hadir" }) {
  const size = 168;
  const stroke = 18;
  const radius = (size - stroke) / 2;
  const circumference = 2 * Math.PI * radius;

  const nonZero = segments.filter((s) => s.value > 0);
  let offset = 0;

  return (
    <div className="att-donut-wrap">
      <svg
        width={size}
        height={size}
        viewBox={`0 0 ${size} ${size}`}
        className="att-donut-svg"
        role="img"
        aria-label="Distribusi ketepatan waktu kehadiran"
      >
        <circle
          cx={size / 2}
          cy={size / 2}
          r={radius}
          fill="none"
          stroke="var(--line)"
          strokeWidth={stroke}
        />
        {total > 0 &&
          nonZero.map((seg) => {
            const len = (seg.value / total) * circumference;
            const gap = nonZero.length > 1 ? 3 : 0;
            const dash = Math.max(0, len - gap);
            const curOffset = offset;
            offset += len;
            return (
              <circle
                key={seg.key}
                cx={size / 2}
                cy={size / 2}
                r={radius}
                fill="none"
                stroke={seg.color}
                strokeWidth={stroke}
                strokeDasharray={`${dash} ${circumference - dash}`}
                strokeDashoffset={-curOffset}
                strokeLinecap="round"
                transform={`rotate(-90 ${size / 2} ${size / 2})`}
                style={{ transition: "stroke-dasharray 0.35s ease" }}
              />
            );
          })}
      </svg>
      <div className="att-donut-center">
        <b className="tabular">{total}</b>
        <span>{centerLabel}</span>
      </div>
    </div>
  );
}

function DailyBarChart({ daily, selectedDate, onSelect }) {
  const [hovered, setHovered] = useState(null);
  const active = useMemo(
    () =>
      daily.find((d) => d.date === hovered) ||
      daily.find((d) => d.date === selectedDate) ||
      daily[daily.length - 1],
    [daily, hovered, selectedDate]
  );

  if (!daily.length) {
    return (
      <Empty>Belum ada data kehadiran untuk ditampilkan pada periode ini.</Empty>
    );
  }

  const maxWork = Math.max(
    600,
    ...daily.map((d) => d.work_minutes || (d.check_in ? 240 : 180))
  );
  const maxHours = Math.ceil(maxWork / 60);
  const chartHeight = 196;
  const padTop = 18;
  const padBottom = 28;
  const usableH = chartHeight - padTop - padBottom;
  const barSlot = Math.max(22, Math.min(34, Math.floor(620 / daily.length)));
  const chartWidth = Math.max(360, daily.length * barSlot + 44);

  return (
    <div className="stack" style={{ gap: 12 }}>
      <div className="att-chart-scroll">
        <svg
          width="100%"
          height={chartHeight}
          viewBox={`0 0 ${chartWidth} ${chartHeight}`}
          className="att-bar-svg"
          role="img"
          aria-label="Grafik durasi kerja harian"
        >
          {[0, 0.5, 1].map((ratio) => {
            const y = padTop + usableH * (1 - ratio);
            const hrs = Math.round(maxHours * ratio);
            return (
              <g key={ratio}>
                <line
                  x1={34}
                  x2={chartWidth - 8}
                  y1={y}
                  y2={y}
                  stroke="var(--line)"
                  strokeDasharray={ratio === 0 ? undefined : "3 4"}
                />
                <text
                  x={28}
                  y={y + 4}
                  textAnchor="end"
                  fontSize="10"
                  fill="var(--muted)"
                >
                  {hrs}j
                </text>
              </g>
            );
          })}

          {daily.map((d, i) => {
            const valMins = d.work_minutes || (d.check_in ? 240 : 180);
            const h = Math.max(
              14,
              Math.round((valMins / (maxHours * 60)) * usableH)
            );
            const x = 40 + i * barSlot;
            const barW = Math.max(10, barSlot - 9);
            const y = padTop + usableH - h;
            const statusKey = d.check_in_status || "none";
            const color = IN_STATUS_META[statusKey]?.color || "#14539a";
            const isIncomplete = !d.work_minutes;
            const isSelected = active?.date === d.date;

            return (
              <g
                key={d.date}
                className="att-bar-col"
                onMouseEnter={() => setHovered(d.date)}
                onMouseLeave={() => setHovered(null)}
                onClick={() => onSelect(d)}
                style={{ cursor: "pointer" }}
              >
                {isSelected && (
                  <rect
                    x={x - 3}
                    y={padTop - 4}
                    width={barW + 6}
                    height={usableH + 8}
                    rx={6}
                    fill="var(--primary-soft)"
                  />
                )}
                <rect
                  x={x}
                  y={y}
                  width={barW}
                  height={h}
                  rx={5}
                  fill={color}
                  fillOpacity={isIncomplete ? 0.42 : isSelected ? 1 : 0.85}
                  stroke={isIncomplete ? color : "none"}
                  strokeDasharray={isIncomplete ? "3 2" : undefined}
                  strokeWidth={isIncomplete ? 1.2 : 0}
                />
                <text
                  x={x + barW / 2}
                  y={chartHeight - 9}
                  textAnchor="middle"
                  fontSize="10"
                  fontWeight={isSelected ? "700" : "500"}
                  fill={isSelected ? "var(--primary)" : "var(--muted)"}
                >
                  {d.day_num}
                </text>
              </g>
            );
          })}
        </svg>
      </div>

      <div className="att-chart-legend">
        <span>
          <i style={{ background: IN_STATUS_META.on_time.color }} /> Tepat waktu
        </span>
        <span>
          <i style={{ background: IN_STATUS_META.tolerance.color }} /> Toleransi
        </span>
        <span>
          <i style={{ background: IN_STATUS_META.late.color }} /> Terlambat
        </span>
        <span>
          <i className="dashed" style={{ borderColor: "#14539a" }} /> Belum scan
          lengkap
        </span>
      </div>

      {active && <SelectedDayStrip day={active} />}
    </div>
  );
}

function CalendarView({ calendar, daily, selectedDate, onSelect }) {
  if (!calendar) {
    return (
      <Empty>
        Pilih bulan spesifik di atas untuk melihat tampilan kalender bulanan.
      </Empty>
    );
  }

  const byDate = useMemo(() => {
    const map = {};
    for (const d of daily) map[d.date] = d;
    return map;
  }, [daily]);

  const leadingBlanks = calendar.first_weekday - 1;
  const cells = [];
  for (let i = 0; i < leadingBlanks; i++) cells.push(null);
  for (let day = 1; day <= calendar.days_in_month; day++) {
    const mm = String(calendar.month).padStart(2, "0");
    const dd = String(day).padStart(2, "0");
    const dateStr = `${calendar.year}-${mm}-${dd}`;
    const colIdx = (leadingBlanks + day - 1) % 7;
    cells.push({
      day,
      date: dateStr,
      isWeekend: colIdx >= 5,
      record: byDate[dateStr] || null,
    });
  }

  const selectedRecord =
    daily.find((d) => d.date === selectedDate) || daily[daily.length - 1] || null;

  return (
    <div className="stack" style={{ gap: 14 }}>
      <div className="att-cal-grid">
        {["Sen", "Sel", "Rab", "Kam", "Jum", "Sab", "Min"].map((w) => (
          <div key={w} className="att-cal-head">
            {w}
          </div>
        ))}
        {cells.map((c, idx) => {
          if (!c) return <div key={`b-${idx}`} className="att-cal-blank" />;
          const r = c.record;
          const statusKey = r ? r.check_in_status || "none" : null;
          const isSelected = selectedRecord?.date === c.date;
          return (
            <button
              type="button"
              key={c.date}
              disabled={!r}
              onClick={() => r && onSelect(r)}
              title={
                r
                  ? `${fmtDate(r.date)} · Masuk ${r.check_in || "-"} · Pulang ${r.check_out || "-"}`
                  : `${c.day} ${calendar.label}`
              }
              className={[
                "att-cal-cell",
                c.isWeekend ? "weekend" : "",
                r ? `has-rec st-${statusKey}` : "no-rec",
                isSelected ? "selected" : "",
              ]
                .filter(Boolean)
                .join(" ")}
            >
              <span className="att-cal-num">{c.day}</span>
              {r ? (
                <span className="att-cal-time">
                  {r.check_in || r.check_out || "Hadir"}
                </span>
              ) : (
                <span className="att-cal-dot-empty">
                  {c.isWeekend ? "Libur" : "-"}
                </span>
              )}
            </button>
          );
        })}
      </div>

      <div className="att-chart-legend">
        <span>
          <i style={{ background: IN_STATUS_META.on_time.color }} /> Tepat waktu
          (≤ 09:00)
        </span>
        <span>
          <i style={{ background: IN_STATUS_META.tolerance.color }} /> Toleransi
          (09:01–09:29)
        </span>
        <span>
          <i style={{ background: IN_STATUS_META.late.color }} /> Terlambat (≥
          09:30)
        </span>
        <span>
          <i style={{ background: IN_STATUS_META.none.color }} /> Tanpa scan
          masuk
        </span>
      </div>

      {selectedRecord && <SelectedDayStrip day={selectedRecord} />}
    </div>
  );
}

function SelectedDayStrip({ day }) {
  const inMeta = day.check_in_status ? IN_STATUS_META[day.check_in_status] : null;
  const outMeta = day.check_out_status
    ? OUT_STATUS_META[day.check_out_status]
    : null;

  return (
    <div className="att-day-strip">
      <div className="row between" style={{ marginBottom: 8 }}>
        <div className="row" style={{ gap: 8 }}>
          <b style={{ fontSize: "0.92rem" }}>
            {day.day}, {fmtDate(day.date)}
          </b>
          <span className="muted small row" style={{ gap: 4 }}>
            <MapPin size={13} /> {day.location}
          </span>
        </div>
        <StatusBadge value={day.attendance_status} />
      </div>
      <div className="att-day-metrics">
        <div>
          <span className="muted small">Check-in</span>
          <div className="row" style={{ gap: 6 }}>
            <b className="tabular">{day.check_in_sec || day.check_in || "-"}</b>
            {inMeta && <span className={`badge ${inMeta.tone}`}>{inMeta.label}</span>}
          </div>
        </div>
        <div>
          <span className="muted small">Check-out</span>
          <div className="row" style={{ gap: 6 }}>
            <b className="tabular">{day.check_out_sec || day.check_out || "-"}</b>
            {outMeta && (
              <span className={`badge ${outMeta.tone}`}>{outMeta.label}</span>
            )}
          </div>
        </div>
        <div>
          <span className="muted small">Durasi Kerja</span>
          <b className="tabular">{fmtDuration(day.work_minutes)}</b>
        </div>
      </div>
    </div>
  );
}

export default function EmployeeAttendanceStats() {
  const [month, setMonth] = useState("");
  const [view, setView] = useState("calendar");
  const [selectedDate, setSelectedDate] = useState(null);

  const { data, loading, error } = useLoad(
    () => api.get("/employee/attendance/stats" + qs(month ? { month } : {})),
    [month]
  );

  if (loading && !data) {
    return (
      <div className="card">
        <Spinner />
      </div>
    );
  }
  if (error) return <div className="alert bad">{error}</div>;
  if (!data) return null;

  const s = data.summary;
  const activeMonth = month || data.selected_month;
  const canCalendar = activeMonth !== "all" && Boolean(data.calendar);
  const effectiveView = canCalendar ? view : "chart";

  const donutSegments = [
    { key: "on_time", label: "Tepat waktu", value: s.on_time, color: "#0d7a53" },
    { key: "tolerance", label: "Toleransi", value: s.tolerance, color: "#c68b2c" },
    { key: "late", label: "Terlambat", value: s.late, color: "#c02f26" },
    {
      key: "none",
      label: "Tanpa scan masuk",
      value: s.no_check_in,
      color: "#14539a",
    },
  ];

  const periodLabel =
    activeMonth === "all"
      ? "Semua Periode"
      : data.calendar?.label ||
        data.available_months.find((m) => m.value === activeMonth)?.label ||
        activeMonth;

  return (
    <section className="stack">
      <div className="att-stats-head">
        <div>
          <h2 style={{ fontSize: "1.18rem", margin: 0 }}>Statistik Kehadiran</h2>
          <p className="muted small" style={{ marginTop: 3 }}>
            Ringkasan kedisiplinan, jam kerja, dan pola absensi Anda ·{" "}
            <b>{periodLabel}</b>
          </p>
        </div>
        <div className="row" style={{ gap: 10 }}>
          <select
            aria-label="Pilih periode statistik"
            className="att-period-select"
            value={activeMonth}
            onChange={(e) => {
              setMonth(e.target.value);
              setSelectedDate(null);
            }}
          >
            {data.available_months.map((m) => (
              <option key={m.value} value={m.value}>
                {m.label} ({m.count} hari)
              </option>
            ))}
            <option value="all">Semua Periode</option>
          </select>
          <Link className="btn sm" to="/app/riwayat">
            Riwayat Lengkap <ArrowRight size={14} />
          </Link>
        </div>
      </div>

      {/* 4 KPI Cards */}
      <div className="grid g4">
        <div className="card stat-card">
          <div className="stat">
            <div className="stat-top">
              <div className="ico">
                <CalendarDays size={20} strokeWidth={1.85} />
              </div>
              {s.attendance_rate !== null && (
                <span className="badge prim">{s.attendance_rate}% hadir</span>
              )}
            </div>
            <b>{s.total_records} hari</b>
            <span>
              {s.work_days_elapsed
                ? `Dari ${s.work_days_elapsed} hari kerja`
                : `${s.completed} selesai · ${s.checked_in_only} belum keluar`}
            </span>
          </div>
        </div>

        <div className="card stat-card">
          <div className="stat">
            <div className="stat-top">
              <div className="ico ok">
                <CheckCircle2 size={20} strokeWidth={1.85} />
              </div>
              <span className="badge ok">≤ 09:00</span>
            </div>
            <b>{s.on_time_rate}%</b>
            <span>
              {s.on_time} tepat waktu · {s.tolerance} toleransi · {s.late}{" "}
              terlambat
            </span>
          </div>
        </div>

        <div className="card stat-card">
          <div className="stat">
            <div className="stat-top">
              <div className="ico">
                <Clock size={20} strokeWidth={1.85} />
              </div>
              <span className="badge">WIB</span>
            </div>
            <b className="tabular">{s.avg_check_in || "-"}</b>
            <span>
              Rata-rata masuk · Pulang {s.avg_check_out || "-"}
            </span>
          </div>
        </div>

        <div className="card stat-card">
          <div className="stat">
            <div className="stat-top">
              <div className="ico gold">
                <Timer size={20} strokeWidth={1.85} />
              </div>
              <span className="badge gold">{s.completion_rate}% lengkap</span>
            </div>
            <b>{fmtDuration(s.total_work_minutes)}</b>
            <span>
              {s.work_days_with_duration > 0
                ? `Rata-rata ${fmtDuration(s.avg_work_minutes)} / hari (${s.work_days_with_duration} hari)`
                : "Butuh scan masuk & pulang"}
            </span>
          </div>
        </div>
      </div>

      {/* Charts & Breakdown */}
      <div className="att-analytics-grid">
        <div className="card stack">
          <div className="row between">
            <div>
              <h3 style={{ margin: 0 }}>
                {effectiveView === "calendar"
                  ? `Kalender Kehadiran · ${periodLabel}`
                  : `Tren Harian · ${periodLabel}`}
              </h3>
              <p className="muted small" style={{ marginTop: 2 }}>
                Klik salah satu hari untuk melihat detail jam masuk, pulang, dan
                durasi kerja.
              </p>
            </div>
            {canCalendar && (
              <div className="tabs" style={{ marginBottom: 0 }}>
                <button
                  type="button"
                  className={effectiveView === "calendar" ? "on" : ""}
                  onClick={() => setView("calendar")}
                >
                  <CalendarDays
                    size={14}
                    style={{ verticalAlign: "-2px", marginRight: 5 }}
                  />
                  Kalender
                </button>
                <button
                  type="button"
                  className={effectiveView === "chart" ? "on" : ""}
                  onClick={() => setView("chart")}
                >
                  <TrendingUp
                    size={14}
                    style={{ verticalAlign: "-2px", marginRight: 5 }}
                  />
                  Grafik
                </button>
              </div>
            )}
          </div>

          {effectiveView === "calendar" ? (
            <CalendarView
              calendar={data.calendar}
              daily={data.daily}
              selectedDate={selectedDate}
              onSelect={(d) => setSelectedDate(d.date)}
            />
          ) : (
            <DailyBarChart
              daily={data.daily}
              selectedDate={selectedDate}
              onSelect={(d) => setSelectedDate(d.date)}
            />
          )}
        </div>

        <div className="card stack" style={{ justifyContent: "space-between" }}>
          <div className="stack">
            <div>
              <h3 style={{ margin: 0 }}>Ringkasan Status Kehadiran</h3>
              <p className="muted small" style={{ marginTop: 2 }}>
                Proporsi ketepatan waktu masuk & kelengkapan scan pulang.
              </p>
            </div>

            <DonutChart segments={donutSegments} total={s.total_records} />

            <div className="att-breakdown-list">
              {donutSegments.map((seg) => {
                const pct =
                  s.total_records > 0
                    ? Math.round((seg.value / s.total_records) * 100)
                    : 0;
                return (
                  <div key={seg.key} className="att-breakdown-row">
                    <div className="row between" style={{ marginBottom: 4 }}>
                      <span className="row" style={{ gap: 7, fontSize: "0.85rem" }}>
                        <i
                          className="att-dot"
                          style={{ background: seg.color }}
                        />
                        <b>{seg.label}</b>
                      </span>
                      <span className="muted small tabular">
                        <b>{seg.value}</b> hari ({pct}%)
                      </span>
                    </div>
                    <div className="att-bar-track">
                      <div
                        className="att-bar-fill"
                        style={{ width: `${pct}%`, background: seg.color }}
                      />
                    </div>
                  </div>
                );
              })}
            </div>
          </div>

          <div className="att-out-summary">
            <div className="row" style={{ gap: 6, marginBottom: 8 }}>
              <Activity size={15} className="muted" />
              <b className="small">Status Kepulangan</b>
            </div>
            <div className="att-out-pills">
              <div>
                <span className="muted small">
                  <LogOut size={12} style={{ verticalAlign: "-1px" }} /> Normal
                </span>
                <b className="tabular" style={{ color: "var(--ok)" }}>
                  {s.normal_out}
                </b>
              </div>
              <div>
                <span className="muted small">
                  <LogIn size={12} style={{ verticalAlign: "-1px" }} /> Pulang Cepat
                </span>
                <b className="tabular" style={{ color: "var(--warn)" }}>
                  {s.early_leave}
                </b>
              </div>
              <div>
                <span className="muted small">Tanpa Scan Pulang</span>
                <b className="tabular" style={{ color: "var(--muted)" }}>
                  {s.no_check_out}
                </b>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  );
}
