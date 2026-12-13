import { useEffect, useRef, useState } from 'react'
import { CalendarDays, Camera, CheckCircle2, Clock, ShieldCheck, Timer, Trash2 } from 'lucide-react'
import { api, qs } from '../api.js'
import { captureAverage, loadFace, runBlinkChallenge, startCamera } from '../face.js'
import { REMOTE_TYPES } from './RemoteAttendance.jsx'
import { fmtDuration } from '../components/EmployeeAttendanceStats.jsx'
import { Empty, Field, fmtDate, fmtTime, PageHead, Pager, Spinner, StatusBadge, useLoad, useToast } from '../ui.jsx'

/** Kamera + status model. Mengembalikan ref video, f (face-api) dan status siap. */
function useFaceCamera() {
  const videoRef = useRef(null)
  const [state, setState] = useState({ ready: false, error: null })
  const lib = useRef(null)
  useEffect(() => {
    let stop = () => {}
    let dead = false
    ;(async () => {
      try {
        lib.current = await loadFace()
        stop = await startCamera(videoRef.current)
        if (!dead) setState({ ready: true, error: null })
      } catch (e) {
        if (!dead) setState({ ready: false, error: e.name === 'NotAllowedError' ? 'Izin kamera ditolak. Aktifkan izin kamera pada peramban.' : e.name === 'NotFoundError' ? 'Kamera tidak ditemukan.' : e.message })
      }
    })()
    return () => { dead = true; stop() }
  }, [])
  return { videoRef, lib, ...state }
}

function CameraView({ videoRef, hint, ready, error }) {
  return (
    <>
      {error && <div className="alert bad" style={{ marginBottom: 12 }}>{error} Hubungi HRD untuk prosedur alternatif bila kamera tidak dapat digunakan.</div>}
      <div className="cam">
        <video ref={videoRef} playsInline muted />
        <div className="ring" />
        <div className="hint">{!ready && !error ? 'Memuat kamera dan model wajah…' : hint}</div>
      </div>
    </>
  )
}

export function FaceRegister() {
  const toast = useToast()
  const { data: me, loading, error, reload } = useLoad(() => api.get('/employee/me'))
  const cam = useFaceCamera()
  const [hint, setHint] = useState('Setujui pernyataan privasi di sebelah kanan, lalu mulai.')
  const [consent, setConsent] = useState(false)
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  if (loading) return <Spinner />
  if (error) return <div className="alert bad">{error}</div>

  const start = async () => {
    setBusy(true)
    try {
      const live = await runBlinkChallenge(cam.lib.current, cam.videoRef.current, setHint)
      if (!live.passed) throw new Error('Pemeriksaan keaslian gagal. Coba lagi dan kedipkan mata.')
      const avg = await captureAverage(cam.lib.current, cam.videoRef.current, setHint)
      if (!avg) throw new Error('Wajah tidak tertangkap dengan jelas. Coba lagi dengan pencahayaan lebih baik.')
      setHint('Menyimpan…')
      const r = await api.post('/employee/face', { descriptor: avg, consent: true, password })
      toast(r.message); setPassword(''); reload()
    } catch (e) { toast(e.message, 'bad') } finally { setBusy(false); setHint('Setujui pernyataan privasi di sebelah kanan, lalu mulai.') }
  }
  const remove = async () => {
    if (!confirm('Hapus data wajah Anda? Anda tidak dapat absen sampai mendaftar ulang.')) return
    try { const r = await api.del('/employee/face'); toast(r.message); reload() } catch (e) { toast(e.message, 'bad') }
  }
  return (
    <>
      <PageHead
        title="Registrasi Wajah"
        subtitle={me.face_registered ? `Terdaftar sejak ${fmtDate(me.face_registered_at)}. Anda dapat memperbarui atau menghapusnya.` : 'Daftarkan wajah Anda satu kali untuk verifikasi biometrik.'}
      >
        {me.face_registered && <span className="badge ok">Sudah Terdaftar</span>}
      </PageHead>

      <div className="steps-guide" style={{ marginBottom: 16 }}>
        <div className="step-pill"><span className="step-num">1</span><div><b className="small">Setujui Privasi</b><div className="muted small">Centang persetujuan biometrik</div></div></div>
        <div className="step-pill"><span className="step-num">2</span><div><b className="small">Isi Kata Sandi</b><div className="muted small">Konfirmasi akun Anda</div></div></div>
        <div className="step-pill"><span className="step-num">3</span><div><b className="small">Kedipkan Mata</b><div className="muted small">Hadap kamera dengan cahaya cukup</div></div></div>
      </div>

      <div className="grid g2" style={{ alignItems: 'start' }}>
        <div className="card"><CameraView videoRef={cam.videoRef} hint={hint} ready={cam.ready} error={cam.error} /></div>
        <div className="card stack">
          <div className="alert">
            <ShieldCheck size={18} style={{ flex: 'none', marginTop: 2 }} />
            <span>Wajah adalah data biometrik yang sensitif. Sistem hanya menyimpan template numerik terenkripsi, bukan foto. Data hanya dipakai untuk verifikasi dan dapat Anda hapus kapan saja.</span>
          </div>
          <label className="check">
            <input type="checkbox" checked={consent} onChange={(e) => setConsent(e.target.checked)} />
            <span>Saya memahami dan menyetujui pemrosesan data wajah saya untuk verifikasi.</span>
          </label>
          <Field label="Konfirmasi kata sandi" hint="Diperlukan untuk mendaftarkan atau memperbarui wajah">
            <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} placeholder="Masukkan kata sandi akun" />
          </Field>
          <div className="row">
            <button className="btn primary" disabled={!consent || !password || busy || !cam.ready} onClick={start}>
              <Camera size={16} /> {me.face_registered ? 'Perbarui wajah' : 'Mulai registrasi'}
            </button>
            {me.face_registered && <button className="btn danger" onClick={remove}><Trash2 size={15} /> Hapus data wajah</button>}
            {busy && <span className="spin" />}
          </div>
          <p className="muted small">Saat diminta, kedipkan mata satu kali, lalu tetap menghadap kamera selama beberapa detik.</p>
        </div>
      </div>
    </>
  )
}

const CHECK_IN_BADGE = {
  on_time: ['Tepat waktu', 'ok'],
  tolerance: ['Toleransi', 'warn'],
  late: ['Terlambat', 'bad'],
}
const CHECK_OUT_BADGE = {
  normal: ['Normal', 'ok'],
  early_leave: ['Pulang cepat', 'warn'],
}

function durationMinutes(r) {
  if (!r.check_in_at || !r.check_out_at) return null
  const diff = Math.floor((new Date(r.check_out_at) - new Date(r.check_in_at)) / 60000)
  return diff > 0 ? diff : null
}

export function AttendHistory() {
  const [filter, setFilter] = useState({ month: '', status: '', page: 1 })
  const stats = useLoad(
    () => api.get('/employee/attendance/stats' + qs(filter.month ? { month: filter.month } : { month: 'all' })),
    [filter.month]
  )
  const { data, loading, error } = useLoad(
    () => api.get('/employee/attendance' + qs(filter)),
    [filter.month, filter.status, filter.page]
  )

  const sum = stats.data?.summary
  const months = stats.data?.available_months || []

  return (
    <>
      <PageHead title="Riwayat & Statistik Absensi" subtitle="Rekap kehadiran harian, ketepatan waktu, dan durasi kerja Anda." />

      {sum && (
        <div className="grid g4" style={{ marginBottom: 16 }}>
          <div className="card stat-card">
            <div className="stat">
              <div className="stat-top"><div className="ico"><CalendarDays size={19} /></div></div>
              <b>{sum.total_records} hari</b>
              <span>{sum.completed} selesai · {sum.checked_in_only} belum keluar</span>
            </div>
          </div>
          <div className="card stat-card">
            <div className="stat">
              <div className="stat-top"><div className="ico ok"><CheckCircle2 size={19} /></div><span className="badge ok">{sum.on_time_rate}%</span></div>
              <b>{sum.on_time} tepat waktu</b>
              <span>{sum.tolerance} toleransi · {sum.late} terlambat</span>
            </div>
          </div>
          <div className="card stat-card">
            <div className="stat">
              <div className="stat-top"><div className="ico"><Clock size={19} /></div><span className="badge">WIB</span></div>
              <b className="tabular">{sum.avg_check_in || '-'}</b>
              <span>Rata-rata masuk · Pulang {sum.avg_check_out || '-'}</span>
            </div>
          </div>
          <div className="card stat-card">
            <div className="stat">
              <div className="stat-top"><div className="ico gold"><Timer size={19} /></div></div>
              <b>{fmtDuration(sum.total_work_minutes)}</b>
              <span>Rata-rata {fmtDuration(sum.avg_work_minutes)} / hari</span>
            </div>
          </div>
        </div>
      )}

      <div className="card filter-bar">
        <select
          aria-label="Filter bulan"
          style={{ width: 220 }}
          value={filter.month}
          onChange={(e) => setFilter({ ...filter, month: e.target.value, page: 1 })}
        >
          <option value="">Semua bulan</option>
          {months.map((m) => (
            <option key={m.value} value={m.value}>{m.label} ({m.count} hari)</option>
          ))}
        </select>
        <select
          aria-label="Filter status"
          style={{ width: 190 }}
          value={filter.status}
          onChange={(e) => setFilter({ ...filter, status: e.target.value, page: 1 })}
        >
          <option value="">Semua status</option>
          <option value="completed">Selesai</option>
          <option value="checked_in">Sudah check-in</option>
          <option value="remote">Luar kantor</option>
        </select>
      </div>

      <div className="card flush"><div className="table-wrap">
        {loading ? <Spinner /> : error ? <div className="alert bad">{error}</div> : !data.data.length ? <Empty>Belum ada riwayat absensi pada filter ini.</Empty> : (
          <table>
            <thead><tr><th>Tanggal</th><th>Lokasi / Keterangan</th><th>Check-in</th><th>Check-out</th><th>Durasi</th><th>Status</th></tr></thead>
            <tbody>
              {data.data.map((r) => {
                const inPill = CHECK_IN_BADGE[r.check_in_status]
                const outPill = CHECK_OUT_BADGE[r.check_out_status]
                const dur = durationMinutes(r)
                return (
                  <tr key={r.id}>
                    <td><b>{fmtDate(r.attendance_date)}</b></td>
                    <td>
                      {r.location?.location_name || (r.remote_request ? `${REMOTE_TYPES[r.remote_request.attendance_type] || 'Luar kantor'}${r.remote_request.destination ? ' - ' + r.remote_request.destination : ''}` : '-')}
                      {r.notes && <div className="muted small">{r.notes}</div>}
                    </td>
                    <td>
                      <div className="row" style={{ gap: 6 }}>
                        <span className="tabular">{fmtTime(r.check_in_at)}</span>
                        {inPill && <span className={`badge ${inPill[1]}`}>{inPill[0]}</span>}
                      </div>
                    </td>
                    <td>
                      <div className="row" style={{ gap: 6 }}>
                        <span className="tabular">{fmtTime(r.check_out_at)}</span>
                        {outPill && <span className={`badge ${outPill[1]}`}>{outPill[0]}</span>}
                      </div>
                    </td>
                    <td className="tabular">{fmtDuration(dur)}</td>
                    <td><StatusBadge value={r.attendance_status} /></td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        )}
      </div>{data && <Pager meta={data} onPage={(p) => setFilter({ ...filter, page: p })} />}</div>
    </>
  )
}
