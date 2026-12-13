import { Link } from "react-router-dom";
import {
  AlertTriangle,
  ArrowUpRight,
  Briefcase,
  CalendarCheck,
  ClipboardList,
  Laptop,
  MapPin,
  ScanFace,
  ShieldCheck,
  Users,
  UserX,
} from "lucide-react";
import { api } from "../api.js";
import { useAuth } from "../auth.jsx";
import {
  Empty,
  fmtTime,
  PageHead,
  Spinner,
  StatusBadge,
  useLoad,
  ROLE,
} from "../ui.jsx";
import EmployeeAttendanceStats from "../components/EmployeeAttendanceStats.jsx";

const Stat = ({ icon: Icon, value, label, to, tone = "" }) => {
  const body = (
    <div className="stat">
      <div className="stat-top">
        <div className={`ico ${tone}`}>
          <Icon size={20} strokeWidth={1.85} />
        </div>
        {to && <ArrowUpRight size={16} className="muted" />}
      </div>
      <b>{value}</b>
      <span>{label}</span>
    </div>
  );
  return (
    <div className={`card stat-card ${to ? "clickable" : ""}`}>
      {to ?
        <Link to={to} style={{ color: "inherit", display: "block" }}>
          {body}
        </Link>
      : body}
    </div>
  );
};

export default function Dashboard() {
  const { user } = useAuth();
  const { data: d, loading, error } = useLoad(() => api.get("/dashboard"));
  if (loading) return <Spinner />;
  if (error) return <div className="alert bad">{error}</div>;

  const todayText = new Date().toLocaleDateString("id-ID", {
    weekday: "long",
    day: "numeric",
    month: "long",
    year: "numeric",
  });

  return (
    <>
      <PageHead
        title={`Halo, ${user.name.split(" ")[0]}`}
        subtitle={`Dashboard ${ROLE[user.role]} · ${todayText}`}
      >
        <span className="badge gold">CARION · PT Citra Abadi Raya</span>
      </PageHead>

      {d.role === "hrd" && (
        <div className="stack">
          {d.remote_pending > 0 && (
            <div className="alert warn">
              <AlertTriangle size={18} style={{ flex: "none", marginTop: 1 }} />
              <span>
                Ada <b>{d.remote_pending}</b> pengajuan absensi luar kantor
                menunggu persetujuan.{" "}
                <Link to="/app/hrd/luar-kantor">Tinjau sekarang →</Link>
              </span>
            </div>
          )}
          {d.locations === 0 && (
            <div className="alert warn">
              <AlertTriangle size={18} style={{ flex: "none", marginTop: 1 }} />
              <span>
                Belum ada lokasi absensi aktif.{" "}
                <Link to="/app/hrd/lokasi">Tambahkan lokasi</Link> agar karyawan
                dapat melakukan absensi.
              </span>
            </div>
          )}

          <div className="grid g4">
            <Stat
              icon={Briefcase}
              value={d.open_vacancies}
              label="Lowongan aktif"
              to="/app/hrd/lowongan"
            />
            <Stat
              icon={ClipboardList}
              value={d.applications}
              label="Total lamaran"
              to="/app/hrd/lamaran"
              tone="gold"
            />
            <Stat
              icon={Users}
              value={d.employees_active}
              label="Karyawan aktif"
              to="/app/hrd/karyawan"
            />
            <Stat
              icon={CalendarCheck}
              value={`${d.attendance_today}`}
              label={`Absensi hari ini (${d.completed_today} selesai)`}
              tone="ok"
            />
          </div>

          <div className="card">
            <div className="row between" style={{ marginBottom: 14 }}>
              <div>
                <h2 style={{ margin: 0 }}>Ringkasan Hasil Seleksi</h2>
                <p className="muted small" style={{ marginTop: 2 }}>
                  Distribusi status seluruh lamaran yang masuk
                </p>
              </div>
              <Link className="btn sm" to="/app/hrd/lamaran">
                Kelola lamaran
              </Link>
            </div>
            <div className="pipeline-grid">
              {[
                "submitted",
                "reviewing",
                "interview",
                "accepted",
                "rejected",
              ].map((s) => (
                <div key={s} className="pipeline-item">
                  <StatusBadge value={s} />
                  <b>{d.applications_by_status[s] ?? 0}</b>
                </div>
              ))}
            </div>
          </div>

          <div className="card">
            <h2>Akses Cepat HRD</h2>
            <div className="row">
              <Link className="btn primary" to="/app/hrd/lowongan">
                <Briefcase size={16} /> Kelola Lowongan
              </Link>
              <Link className="btn" to="/app/hrd/lamaran">
                <ClipboardList size={16} /> Tinjau Lamaran
              </Link>
              <Link className="btn" to="/app/hrd/luar-kantor">
                <Laptop size={16} /> Absensi Luar Kantor
              </Link>
              <Link className="btn" to="/app/hrd/karyawan">
                <Users size={16} /> Data Karyawan
              </Link>
            </div>
          </div>
        </div>
      )}

      {d.role === "admin" && (
        <div className="stack">
          {!d.company_configured && (
            <div className="alert warn">
              <AlertTriangle size={18} style={{ flex: "none", marginTop: 1 }} />
              <span>
                Profil perusahaan belum diisi.{" "}
                <Link to="/app/admin/perusahaan">Lengkapi sekarang →</Link>
              </span>
            </div>
          )}
          <div className="grid g4">
            {Object.entries(d.users_by_role).map(([r, n]) => (
              <Stat
                key={r}
                icon={ShieldCheck}
                value={n}
                label={`Akun ${ROLE[r] || r}`}
                to="/app/admin/pengguna"
              />
            ))}
            <Stat
              icon={UserX}
              value={d.inactive_users}
              label="Akun nonaktif"
              to="/app/admin/pengguna"
              tone="gold"
            />
            <Stat
              icon={MapPin}
              value={d.locations}
              label="Lokasi absensi aktif"
              tone="ok"
            />
          </div>
        </div>
      )}

      {d.role === "pelamar" && (
        <div className="stack">
          {!d.profile_complete && (
            <div className="alert warn">
              <AlertTriangle size={18} style={{ flex: "none", marginTop: 1 }} />
              <span>
                Profil Anda belum lengkap.{" "}
                <Link to="/app/profil">Lengkapi profil terlebih dahulu</Link>{" "}
                sebelum mengirim lamaran.
              </span>
            </div>
          )}

          <div className="steps-guide">
            <div className="step-pill">
              <span className="step-num">1</span>
              <div>
                <b className="small">Lengkapi Profil</b>
                <div className="muted small">Isi biodata & pendidikan Anda</div>
              </div>
            </div>
            <div className="step-pill">
              <span className="step-num">2</span>
              <div>
                <b className="small">Pilih & Lamar</b>
                <div className="muted small">Unggah CV pada lowongan aktif</div>
              </div>
            </div>
            <div className="step-pill">
              <span className="step-num">3</span>
              <div>
                <b className="small">Pantau Hasil</b>
                <div className="muted small">
                  Cek progres seleksi secara daring
                </div>
              </div>
            </div>
          </div>

          <div className="grid g2">
            <Stat
              icon={Briefcase}
              value={d.open_vacancies}
              label="Lowongan tersedia"
              to="/"
            />
            <Stat
              icon={ClipboardList}
              value={d.applications.length}
              label="Lamaran dikirim"
              to="/app/lamaran"
              tone="gold"
            />
          </div>

          <div className="card flush">
            <div className="card-head">
              <h2>Status Lamaran Terbaru</h2>
              <Link className="btn sm" to="/">
                Cari lowongan
              </Link>
            </div>
            {!d.applications.length ?
              <Empty>
                Anda belum mengirim lamaran.{" "}
                <Link to="/">Lihat lowongan tersedia</Link>
              </Empty>
            : <table>
                <tbody>
                  {d.applications.map((a) => (
                    <tr key={a.id}>
                      <td>
                        <Link
                          to={`/app/lamaran/${a.id}`}
                          style={{ fontWeight: 600 }}
                        >
                          {a.vacancy_title}
                        </Link>
                      </td>
                      <td className="right">
                        <StatusBadge value={a.status} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            }
          </div>
        </div>
      )}

      {d.role === "karyawan" && (
        <div className="stack">
          {!d.face_registered && (
            <div className="alert warn">
              <AlertTriangle size={18} style={{ flex: "none", marginTop: 1 }} />
              <span>
                Wajah Anda belum terdaftar.{" "}
                <Link to="/app/wajah">Daftarkan wajah sekarang →</Link> untuk
                mengaktifkan absensi.
              </span>
            </div>
          )}
          <div className="card stack">
            <div className="row between">
              <div>
                <h2 style={{ margin: 0 }}>Kehadiran Hari Ini</h2>
                <p className="muted small" style={{ marginTop: 2 }}>
                  Status check-in dan check-out harian Anda
                </p>
              </div>
              {d.today ?
                <StatusBadge
                  value={d.today.check_out_at ? "completed" : "checked_in"}
                />
              : <span className="badge">Belum absen</span>}
            </div>

            {d.today ?
              <div className="timeline">
                <div>
                  <span className="muted small">Waktu Check-in</span>
                  <b>{fmtTime(d.today.check_in_at)}</b>
                </div>
                <div>
                  <span className="muted small">Waktu Check-out</span>
                  <b>{fmtTime(d.today.check_out_at)}</b>
                </div>
              </div>
            : <div className="alert">
                Anda belum mencatat kehadiran hari ini.
              </div>
            }

            <div className="row">
              <Link className="btn" to="/app/luar-kantor">
                <Laptop size={16} /> Absensi Luar Kantor
                {d.remote_pending > 0 ? ` (${d.remote_pending} menunggu)` : ""}
              </Link>
              {!d.face_registered && (
                <Link className="btn" to="/app/wajah">
                  <ScanFace size={16} /> Registrasi Wajah
                </Link>
              )}
            </div>
          </div>

          <EmployeeAttendanceStats />
        </div>
      )}
    </>
  );
}
