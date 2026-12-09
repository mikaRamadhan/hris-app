import { Link, useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft, ArrowRight, Briefcase, Building2, CalendarClock, LayoutDashboard, Mail, MapPin, Phone, Users } from 'lucide-react'
import { api } from '../api.js'
import { useAuth } from '../auth.jsx'
import carionIcon from '../assets/carion-icon.png'
import { BrandLogo, Empty, fmtDate, Spinner, useLoad } from '../ui.jsx'

function PubNav() {
  const { user, logout } = useAuth()
  const nav = useNavigate()
  return (
    <header className="pub-nav">
      <div className="in">
        <Link to="/" className="brand" style={{ padding: 0 }}>
          <BrandLogo variant="full" height={38} />
        </Link>
        <div className="row">
          {user ? (
            <>
              <Link className="btn primary sm" to="/app">
                <LayoutDashboard size={15} /> Buka Dashboard
              </Link>
              <button className="btn sm" onClick={async () => { await logout(); nav('/') }}>Keluar</button>
            </>
          ) : (
            <>
              <Link className="btn sm" to="/login">Masuk</Link>
              <Link className="btn primary sm" to="/register">Daftar Pelamar</Link>
            </>
          )}
        </div>
      </div>
    </header>
  )
}

function PubFooter() {
  return (
    <footer className="pub-footer">
      <div className="in">
        <span>© {new Date().getFullYear()} <b>PT Citra Abadi Raya</b> · CARION (Citra Abadi Raya Integrated Organizational Network)</span>
        <span>Portal Rekrutmen & HRIS Terpadu</span>
      </div>
    </footer>
  )
}

export default function Home() {
  const company = useLoad(() => api.get('/public/company'))
  const jobs = useLoad(() => api.get('/public/vacancies'))
  const c = company.data || {}
  const openCount = jobs.data?.length ?? 0

  return (
    <>
      <PubNav />
      <section className="hero">
        <div className="in">
          <div>
            <div className="hero-badge">
              <span className="gold-dot" />
              <span>PT Citra Abadi Raya · Portal Karier Resmi</span>
            </div>
            <h1>{c.company_name || 'Karier bersama PT Citra Abadi Raya'}</h1>
            <p>
              {c.company_tagline || 'CARION — Connecting People, Integrating Organizations. Temukan peluang karier terbaik dan pantau proses seleksi Anda secara transparan.'}
            </p>
            <div className="row" style={{ marginTop: 22 }}>
              <a href="#lowongan" className="btn primary lg" style={{ background: '#ffffff', color: '#0a2140', borderColor: '#ffffff' }}>
                Lihat Lowongan <ArrowRight size={16} />
              </a>
              <Link to="/login" className="btn lg" style={{ background: 'rgba(255,255,255,0.12)', color: '#ffffff', borderColor: 'rgba(255,255,255,0.24)' }}>
                Masuk ke CARION
              </Link>
            </div>
          </div>

          <div className="hero-card">
            <div className="hero-card-row">
              <div className="hero-emblem">
                <img src={carionIcon} alt="Logo CARION" />
              </div>
              <div>
                <div style={{ fontWeight: 800, fontSize: '1.05rem', color: '#ffffff' }}>CARION HRIS</div>
                <div style={{ fontSize: '0.82rem', color: 'rgba(226, 237, 255, 0.8)' }}>
                  Citra Abadi Raya Integrated Organizational Network
                </div>
              </div>
            </div>
            <div className="hero-metrics">
              <div>
                <b className="tabular">{jobs.loading ? '…' : openCount}</b>
                <span>Lowongan aktif saat ini</span>
              </div>
              <div>
                <b>100% Daring</b>
                <span>Lamar & pantau seleksi</span>
              </div>
            </div>
          </div>
        </div>
      </section>

      <div className="container stack" id="lowongan">
        {c.company_about && (
          <div className="card stack" style={{ gap: 12 }}>
            <div className="row" style={{ gap: 8 }}>
              <Building2 size={18} style={{ color: 'var(--primary)' }} />
              <h2 style={{ margin: 0 }}>Tentang Perusahaan</h2>
            </div>
            <p className="prewrap muted" style={{ maxWidth: '72ch' }}>{c.company_about}</p>
            {(c.company_address || c.company_email || c.company_phone) && (
              <div className="row" style={{ gap: '8px 20px', paddingTop: 10, borderTop: '1px solid var(--line)', fontSize: '0.86rem' }}>
                {c.company_address && <span className="row muted" style={{ gap: 6 }}><MapPin size={14} />{c.company_address}</span>}
                {c.company_email && <span className="row muted" style={{ gap: 6 }}><Mail size={14} />{c.company_email}</span>}
                {c.company_phone && <span className="row muted" style={{ gap: 6 }}><Phone size={14} />{c.company_phone}</span>}
              </div>
            )}
          </div>
        )}

        <div className="row between">
          <div>
            <h2>Lowongan Dibuka</h2>
            <p className="muted small" style={{ marginTop: 2 }}>Pilih posisi yang sesuai dengan keahlian dan minat Anda.</p>
          </div>
          {!jobs.loading && !jobs.error && (
            <span className="badge prim">{openCount} posisi tersedia</span>
          )}
        </div>

        {jobs.loading ? (
          <Spinner />
        ) : jobs.error ? (
          <div className="alert bad">{jobs.error}</div>
        ) : !jobs.data.length ? (
          <div className="card"><Empty>Belum ada lowongan yang dibuka saat ini.</Empty></div>
        ) : (
          <div className="grid g3">
            {jobs.data.map((j) => (
              <Link key={j.id} to={`/lowongan/${j.id}`} className="card job" style={{ color: 'inherit' }}>
                <div className="row between">
                  {j.unit ? <span className="badge prim">{j.unit}</span> : <span className="badge">Umum</span>}
                  <span className="badge ok">Dibuka</span>
                </div>
                <h3>{j.title}</h3>
                <div className="meta">
                  {j.location && <span><MapPin size={14} />{j.location}</span>}
                  <span><Users size={14} />{j.quota} posisi</span>
                  <span><CalendarClock size={14} />s.d. {fmtDate(j.close_at)}</span>
                </div>
                <p className="muted small" style={{ display: '-webkit-box', WebkitLineClamp: 3, WebkitBoxOrient: 'vertical', overflow: 'hidden' }}>
                  {j.description}
                </p>
                <div className="job-foot">
                  <span>Lihat detail & lamar</span>
                  <ArrowRight size={15} />
                </div>
              </Link>
            ))}
          </div>
        )}
      </div>
      <PubFooter />
    </>
  )
}

export function VacancyDetail() {
  const { id } = useParams()
  const { user } = useAuth()
  const { data: j, loading, error } = useLoad(() => api.get(`/public/vacancies/${id}`), [id])
  return (
    <>
      <PubNav />
      <div className="container" style={{ maxWidth: 860 }}>
        <Link to="/" className="btn ghost sm" style={{ paddingLeft: 6, marginBottom: 14 }}>
          <ArrowLeft size={15} /> Semua lowongan
        </Link>
        {loading ? (
          <Spinner />
        ) : error ? (
          <div className="alert bad">{error}</div>
        ) : (
          <div className="stack">
            <div className="card stack">
              <div className="row between">
                <div className="row" style={{ gap: 8 }}>
                  {j.unit && <span className="badge prim"><Briefcase size={13} />{j.unit}</span>}
                  <span className="badge ok">Dibuka</span>
                </div>
                <span className="small muted">Batas akhir: <b>{fmtDate(j.close_at)}</b></span>
              </div>
              <h1 style={{ fontSize: 'clamp(1.4rem, 2.5vw, 1.9rem)' }}>{j.title}</h1>
              <div className="job">
                <div className="meta">
                  {j.location && <span><MapPin size={15} />{j.location}</span>}
                  <span><Users size={15} />Kuota {j.quota} posisi</span>
                  <span><CalendarClock size={15} />Dibuka s.d. {fmtDate(j.close_at)}</span>
                </div>
              </div>
            </div>

            <div className="card stack">
              <div>
                <h2 style={{ marginBottom: 8 }}>Deskripsi Pekerjaan</h2>
                <p className="prewrap muted">{j.description}</p>
              </div>
              <div style={{ paddingTop: 16, borderTop: '1px solid var(--line)' }}>
                <h2 style={{ marginBottom: 8 }}>Persyaratan</h2>
                <p className="prewrap muted">{j.requirements}</p>
              </div>
            </div>

            {!user ? (
              <div className="card row between" style={{ background: 'var(--primary-soft)', borderColor: 'color-mix(in srgb, var(--primary) 24%, var(--line))' }}>
                <div>
                  <b>Tertarik dengan posisi ini?</b>
                  <p className="muted small" style={{ marginTop: 2 }}>Masuk atau daftar akun pelamar untuk mengirim lamaran dan CV Anda.</p>
                </div>
                <div className="row">
                  <Link className="btn" to="/login" state={{ from: `/app/lamar/${j.id}` }}>Masuk</Link>
                  <Link className="btn primary" to="/register">Daftar & Lamar</Link>
                </div>
              </div>
            ) : user.role === 'pelamar' ? (
              <div className="card row between">
                <div>
                  <b>Siap melamar posisi ini?</b>
                  <p className="muted small" style={{ marginTop: 2 }}>Pastikan profil dan dokumen CV Anda sudah siap.</p>
                </div>
                <Link className="btn primary lg" to={`/app/lamar/${j.id}`}>
                  Lamar Sekarang <ArrowRight size={16} />
                </Link>
              </div>
            ) : (
              <div className="alert warn">Hanya akun pelamar yang dapat mengirim lamaran.</div>
            )}
          </div>
        )}
      </div>
      <PubFooter />
    </>
  )
}
