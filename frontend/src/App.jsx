import { useState } from "react";
import {
  Link,
  NavLink,
  Navigate,
  Outlet,
  Route,
  Routes,
  useLocation,
  useNavigate,
} from "react-router-dom";
import {
  Briefcase,
  Building2,
  ClipboardList,
  LayoutDashboard,
  LogOut,
  Menu,
  MapPin,
  ScanFace,
  ScrollText,
  Settings2,
  ShieldCheck,
  UserCircle,
  Users,
  History,
  FileText,
  Laptop,
  FileCheck,
  X,
} from "lucide-react";
import { useAuth } from "./auth.jsx";
import { BrandLogo, ROLE, Spinner } from "./ui.jsx";
import Home, { VacancyDetail } from "./pages/Home.jsx";
import { Login, Register } from "./pages/Auth.jsx";
import Dashboard from "./pages/Dashboard.jsx";
import {
  Profile,
  MyApplications,
  MyApplicationDetail,
  Apply,
} from "./pages/Applicant.jsx";
import HrdVacancies from "./pages/HrdVacancies.jsx";
import {
  HrdApplications,
  HrdApplicationDetail,
} from "./pages/HrdApplications.jsx";
import HrdEmployees from "./pages/HrdEmployees.jsx";
import HrdMaster from "./pages/HrdMaster.jsx";
import HrdLocations from "./pages/HrdLocations.jsx";
import { AdminUsers, AdminCompany, AdminAudit } from "./pages/Admin.jsx";
import { FaceRegister, AttendHistory } from "./pages/Employee.jsx";
import { RemoteAttend, HrdRemote } from "./pages/RemoteAttendance.jsx";

const NAV = {
  pelamar: [
    ["/app", "Dashboard", LayoutDashboard, true],
    ["/", "Lowongan", Briefcase],
    ["/app/profil", "Profil Saya", UserCircle],
    ["/app/lamaran", "Lamaran Saya", FileText],
  ],
  hrd: [
    ["/app", "Dashboard", LayoutDashboard, true],
    ["/app/hrd/lowongan", "Lowongan", Briefcase],
    ["/app/hrd/lamaran", "Lamaran Masuk", ClipboardList],
    ["/app/hrd/karyawan", "Karyawan", Users],
    ["/app/hrd/master", "Data Master", Building2],
    ["/app/hrd/lokasi", "Lokasi Absensi", MapPin],
    ["/app/hrd/luar-kantor", "Absensi Luar Kantor", FileCheck],
  ],
  admin: [
    ["/app", "Dashboard", LayoutDashboard, true],
    ["/app/admin/pengguna", "Pengguna & Role", ShieldCheck],
    ["/app/admin/perusahaan", "Profil Perusahaan", Settings2],
    ["/app/admin/audit", "Log Aktivitas", ScrollText],
  ],
  karyawan: [
    ["/app", "Dashboard", LayoutDashboard, true],
    ["/app/luar-kantor", "Absensi Luar Kantor", Laptop],
    ["/app/wajah", "Registrasi Wajah", ScanFace],
    ["/app/riwayat", "Riwayat Absensi", History],
  ],
};

function initials(name = "") {
  return (
    name
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((w) => w[0]?.toUpperCase())
      .join("") || "U"
  );
}

function Shell() {
  const { user, logout } = useAuth();
  const [open, setOpen] = useState(false);
  const loc = useLocation();
  const nav = useNavigate();
  const items = NAV[user.role] || [];
  return (
    <div className="shell">
      <div className="topbar">
        <div className="row" style={{ gap: 10 }}>
          <button
            className="btn sm"
            onClick={() => setOpen(!open)}
            aria-label="Menu"
          >
            <Menu size={18} />
          </button>
          <Link to="/" className="brand">
            <BrandLogo variant="icon" height={28} />
          </Link>
        </div>
        <span className="badge prim">{ROLE[user.role]}</span>
      </div>
      <div
        className={`side-backdrop ${open ? "open" : ""}`}
        onClick={() => setOpen(false)}
      />
      <aside className={`side ${open ? "open" : ""}`}>
        <div className="side-brand">
          <div className="row between" style={{ flexWrap: "nowrap" }}>
            <Link to="/" className="brand" onClick={() => setOpen(false)}>
              <BrandLogo variant="full" height={36} />
            </Link>
            {open && (
              <button
                className="btn ghost sm"
                onClick={() => setOpen(false)}
                aria-label="Tutup menu"
                style={{ padding: 6 }}
              >
                <X size={17} />
              </button>
            )}
          </div>
          <span className="brand-sub">PT Citra Abadi Raya</span>
        </div>
        <span className="nav-label">Menu {ROLE[user.role]}</span>
        <nav className="nav" onClick={() => setOpen(false)}>
          {items.map(([to, label, Icon, end]) => (
            <NavLink
              key={to}
              to={to}
              end={end ?? false}
              className={({ isActive }) =>
                isActive && !(to === "/") ? "active" : ""
              }
            >
              <Icon size={18} strokeWidth={1.85} />
              <span>{label}</span>
            </NavLink>
          ))}
        </nav>
        <div className="me">
          <div className="user-chip">
            <div className="user-avatar">{initials(user.name)}</div>
            <div className="user-meta">
              <b>{user.name}</b>
              <span>
                {ROLE[user.role]} · {user.email}
              </span>
            </div>
          </div>
          <button
            className="btn sm block"
            onClick={async () => {
              await logout();
              nav("/");
            }}
          >
            <LogOut size={15} /> Keluar
          </button>
        </div>
      </aside>
      <main className="main" key={loc.pathname}>
        <Outlet />
      </main>
    </div>
  );
}

function Protected({ roles }) {
  const { user, ready } = useAuth();
  const loc = useLocation();
  if (!ready) return <Spinner />;
  if (!user)
    return <Navigate to="/login" state={{ from: loc.pathname }} replace />;
  if (roles && !roles.includes(user.role))
    return <Navigate to="/app" replace />;
  return <Shell />;
}

export default function App() {
  return (
    <Routes>
      <Route path="/" element={<Home />} />
      <Route path="/lowongan/:id" element={<VacancyDetail />} />
      <Route path="/login" element={<Login />} />
      <Route path="/register" element={<Register />} />

      <Route element={<Protected />}>
        <Route path="/app" element={<Dashboard />} />
      </Route>
      <Route element={<Protected roles={["pelamar"]} />}>
        <Route path="/app/profil" element={<Profile />} />
        <Route path="/app/lamaran" element={<MyApplications />} />
        <Route path="/app/lamaran/:id" element={<MyApplicationDetail />} />
        <Route path="/app/lamar/:vacancyId" element={<Apply />} />
      </Route>
      <Route element={<Protected roles={["hrd"]} />}>
        <Route path="/app/hrd/lowongan" element={<HrdVacancies />} />
        <Route path="/app/hrd/lamaran" element={<HrdApplications />} />
        <Route path="/app/hrd/lamaran/:id" element={<HrdApplicationDetail />} />
        <Route path="/app/hrd/karyawan" element={<HrdEmployees />} />
        <Route path="/app/hrd/master" element={<HrdMaster />} />
        <Route path="/app/hrd/lokasi" element={<HrdLocations />} />
        <Route path="/app/hrd/luar-kantor" element={<HrdRemote />} />
      </Route>
      <Route element={<Protected roles={["admin"]} />}>
        <Route path="/app/admin/pengguna" element={<AdminUsers />} />
        <Route path="/app/admin/perusahaan" element={<AdminCompany />} />
        <Route path="/app/admin/audit" element={<AdminAudit />} />
      </Route>
      <Route element={<Protected roles={["karyawan"]} />}>
        <Route path="/app/luar-kantor" element={<RemoteAttend />} />
        <Route path="/app/wajah" element={<FaceRegister />} />
        <Route path="/app/riwayat" element={<AttendHistory />} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
