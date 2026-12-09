import { useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { ArrowLeft, Eye, EyeOff, LogIn, UserPlus } from 'lucide-react'
import { useAuth } from '../auth.jsx'
import { BrandLogo, Field, useForm, useToast } from '../ui.jsx'

function Wrap({ title, subtitle, children }) {
  return (
    <div className="auth-wrap">
      <div className="auth-card stack">
        <div className="auth-brand-box">
          <Link to="/" aria-label="Beranda CARION">
            <BrandLogo variant="full" height={50} />
          </Link>
          <span className="muted small">PT Citra Abadi Raya</span>
        </div>
        <div className="card stack" style={{ padding: '26px 26px 24px' }}>
          <div>
            <h1 style={{ fontSize: '1.45rem' }}>{title}</h1>
            <p className="muted small" style={{ marginTop: 4 }}>{subtitle}</p>
          </div>
          {children}
        </div>
        <div style={{ textAlign: 'center' }}>
          <Link to="/" className="small muted" style={{ display: 'inline-flex', alignItems: 'center', gap: 6 }}>
            <ArrowLeft size={14} /> Kembali ke portal lowongan
          </Link>
        </div>
      </div>
    </div>
  )
}

function PasswordInput({ value, onChange, required, minLength, placeholder }) {
  const [show, setShow] = useState(false)
  return (
    <div className="pw-wrap">
      <input
        type={show ? 'text' : 'password'}
        required={required}
        minLength={minLength}
        value={value}
        onChange={onChange}
        placeholder={placeholder}
      />
      <button
        type="button"
        className="pw-toggle"
        onClick={() => setShow((s) => !s)}
        aria-label={show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'}
      >
        {show ? <EyeOff size={16} /> : <Eye size={16} />}
      </button>
    </div>
  )
}

export function Login() {
  const { login } = useAuth()
  const nav = useNavigate()
  const loc = useLocation()
  const toast = useToast()
  const f = useForm({ email: '', password: '' })
  const [busy, setBusy] = useState(false)
  const submit = async (e) => {
    e.preventDefault(); setBusy(true)
    try { await login(f.values.email, f.values.password); nav(loc.state?.from || '/app', { replace: true }) }
    catch (err) { f.setErrors(err.errors || {}); toast(err.message, 'bad') } finally { setBusy(false) }
  }
  return (
    <Wrap title="Masuk ke CARION" subtitle="Gunakan akun pelamar, karyawan, HRD, atau admin Anda.">
      <form className="stack" onSubmit={submit}>
        <Field label="Email" error={f.errors.email?.[0]}>
          <input type="email" required autoFocus value={f.values.email} onChange={f.set('email')} placeholder="nama@email.com" />
        </Field>
        <Field label="Kata sandi">
          <PasswordInput required value={f.values.password} onChange={f.set('password')} placeholder="Masukkan kata sandi" />
        </Field>
        <button className="btn primary block lg" disabled={busy}>
          <LogIn size={16} /> {busy ? 'Memproses…' : 'Masuk'}
        </button>
      </form>
      <div style={{ paddingTop: 12, borderTop: '1px solid var(--line)', textAlign: 'center' }}>
        <p className="small muted">Belum punya akun pelamar? <Link to="/register" style={{ fontWeight: 700 }}>Daftar di sini</Link></p>
      </div>
    </Wrap>
  )
}

export function Register() {
  const { register } = useAuth()
  const nav = useNavigate()
  const toast = useToast()
  const f = useForm({ name: '', email: '', password: '', password_confirmation: '' })
  const [busy, setBusy] = useState(false)
  const submit = async (e) => {
    e.preventDefault(); setBusy(true)
    try { await register(f.values); toast('Akun berhasil dibuat. Lengkapi profil Anda.'); nav('/app/profil', { replace: true }) }
    catch (err) { f.setErrors(err.errors || {}); toast(err.message, 'bad') } finally { setBusy(false) }
  }
  const E = (k) => f.errors[k]?.[0]
  return (
    <Wrap title="Daftar Akun Pelamar" subtitle="Buat akun untuk melamar lowongan dan memantau hasil seleksi.">
      <form className="stack" onSubmit={submit}>
        <Field label="Nama lengkap" error={E('name')}>
          <input required value={f.values.name} onChange={f.set('name')} placeholder="Sesuai identitas resmi" />
        </Field>
        <Field label="Email" error={E('email')}>
          <input type="email" required value={f.values.email} onChange={f.set('email')} placeholder="nama@email.com" />
        </Field>
        <Field label="Kata sandi" error={E('password')} hint="Minimal 8 karakter">
          <PasswordInput required minLength={8} value={f.values.password} onChange={f.set('password')} placeholder="Minimal 8 karakter" />
        </Field>
        <Field label="Ulangi kata sandi">
          <PasswordInput required value={f.values.password_confirmation} onChange={f.set('password_confirmation')} placeholder="Ketik ulang kata sandi" />
        </Field>
        <button className="btn primary block lg" disabled={busy}>
          <UserPlus size={16} /> {busy ? 'Memproses…' : 'Buat akun'}
        </button>
      </form>
      <div style={{ paddingTop: 12, borderTop: '1px solid var(--line)', textAlign: 'center' }}>
        <p className="small muted">Sudah punya akun? <Link to="/login" style={{ fontWeight: 700 }}>Masuk</Link></p>
      </div>
    </Wrap>
  )
}
