import { useRef, useState } from 'react'
import { Check, Download, MapPin, Paperclip, Search, X } from 'lucide-react'
import { api, qs } from '../api.js'
import { getPosition } from '../face.js'
import { Empty, Field, fmtDate, fmtDateTime, fmtSize, Modal, PageHead, Pager, Spinner, StatusBadge, useForm, useLoad, useToast } from '../ui.jsx'

export const REMOTE_TYPES = { wfh: 'WFH', kunjungan_klien: 'Kunjungan Klien', lainnya: 'Lainnya (luar kantor)' }
const MAX_DOCS = 5
const MAX_MB = 2

// Tanggal lokal perangkat dalam format YYYY-MM-DD (input type=date)
const localISO = (d = new Date()) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10)

function Docs({ docs, base, toast }) {
  return (
    <div style={{ marginTop: 8 }}>
      {docs.map((d) => (
        <div key={d.id} className="doc-row">
          <span className="row" style={{ gap: 8 }}>
            <Paperclip size={14} style={{ color: 'var(--primary)' }} />
            <span>{d.original_name}</span>
            <span className="muted small">({fmtSize(d.size)})</span>
          </span>
          <button className="btn sm" onClick={() => api.download(`${base}/${d.id}`, d.original_name).catch((e) => toast(e.message, 'bad'))}>
            <Download size={14} /> Unduh
          </button>
        </div>
      ))}
    </div>
  )
}

/** Karyawan: ajukan absensi luar kantor (WFH / kunjungan klien) dengan dokumen pendukung. */
export function RemoteAttend() {
  const toast = useToast()
  const [page, setPage] = useState(1)
  const list = useLoad(() => api.get('/employee/remote-attendance' + qs({ page })), [page])
  const f = useForm({ attendance_type: 'wfh', attendance_date: localISO(), start_time: '08:00', end_time: '17:00', destination: '', description: '' })
  const [files, setFiles] = useState([])
  const [pos, setPos] = useState(null)
  const [busy, setBusy] = useState(false)
  const [open, setOpen] = useState(null)
  const fileRef = useRef(null)
  const v = f.values
  const minDate = localISO(new Date(Date.now() - 3 * 864e5))

  const addFiles = (e) => {
    const picked = [...e.target.files]
    e.target.value = ''
    const next = [...files]
    for (const file of picked) {
      if (file.size > MAX_MB * 1048576) { toast(`${file.name} melebihi ${MAX_MB} MB.`, 'bad'); continue }
      if (next.length >= MAX_DOCS) { toast(`Maksimal ${MAX_DOCS} dokumen.`, 'bad'); break }
      next.push(file)
    }
    setFiles(next)
  }
  const locate = async () => {
    const p = await getPosition()
    if (p.error) { toast(p.error, 'bad'); return }
    setPos(p)
  }
  const submit = async (e) => {
    e.preventDefault()
    if (!files.length) { toast('Lampirkan minimal satu dokumen pendukung.', 'bad'); return }
    setBusy(true); f.setErrors({})
    try {
      const fd = new FormData()
      Object.entries(v).forEach(([k, val]) => val !== '' && fd.append(k, val))
      if (pos) { fd.append('latitude', pos.latitude); fd.append('longitude', pos.longitude); fd.append('accuracy', pos.accuracy) }
      files.forEach((file) => fd.append('documents[]', file))
      await api.post('/employee/remote-attendance', fd)
      toast('Pengajuan terkirim. Menunggu persetujuan HRD.')
      f.setValues({ ...v, destination: '', description: '' }); setFiles([]); setPos(null)
      setPage(1); list.reload()
    } catch (err) { f.setErrors(err.errors || {}); toast(err.message, 'bad') } finally { setBusy(false) }
  }
  const cancel = async (id) => {
    if (!confirm('Batalkan pengajuan ini?')) return
    try { const r = await api.post(`/employee/remote-attendance/${id}/cancel`); toast(r.message); setOpen(null); list.reload() } catch (err) { toast(err.message, 'bad') }
  }
  const err = (k) => f.errors[k]?.[0]

  return (
    <>
      <PageHead title="Absensi Luar Kantor" subtitle="Untuk WFH atau kunjungan klien. Lampirkan dokumen pendukung; kehadiran tercatat setelah disetujui HRD." />
      <div className="grid g2" style={{ alignItems: 'start' }}>
        <form className="card stack" onSubmit={submit}>
          <h2 style={{ margin: 0 }}>Ajukan Absensi</h2>
          <div className="grid g2">
            <Field label="Jenis" error={err('attendance_type')}>
              <select value={v.attendance_type} onChange={f.set('attendance_type')}>{Object.entries(REMOTE_TYPES).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
            </Field>
            <Field label="Tanggal" error={err('attendance_date')} hint="Maksimal 3 hari ke belakang">
              <input type="date" min={minDate} max={localISO()} value={v.attendance_date} onChange={f.set('attendance_date')} required />
            </Field>
            <Field label="Jam mulai" error={err('start_time')}><input type="time" value={v.start_time} onChange={f.set('start_time')} required /></Field>
            <Field label="Jam selesai" error={err('end_time')}><input type="time" value={v.end_time} onChange={f.set('end_time')} required /></Field>
          </div>
          <Field label={v.attendance_type === 'kunjungan_klien' ? 'Nama klien / lokasi kunjungan' : 'Lokasi / keterangan tempat (opsional)'} error={err('destination')}>
            <input value={v.destination} onChange={f.set('destination')} maxLength={200} required={v.attendance_type === 'kunjungan_klien'} />
          </Field>
          <Field label="Kegiatan / keperluan" error={err('description')} hint="Jelaskan pekerjaan yang dilakukan (min. 10 karakter)">
            <textarea value={v.description} onChange={f.set('description')} maxLength={2000} required />
          </Field>
          <Field label="Dokumen pendukung (wajib)" error={err('documents') || err('documents.0')} hint={`Surat tugas, bukti kunjungan, screenshot pekerjaan, dll. PDF/JPG/PNG, maks ${MAX_MB} MB, hingga ${MAX_DOCS} file.`}>
            <input ref={fileRef} type="file" accept=".pdf,.jpg,.jpeg,.png" multiple onChange={addFiles} />
          </Field>
          {files.length > 0 && (
            <div className="stack" style={{ gap: 6 }}>
              {files.map((file, i) => (
                <div key={i} className="doc-row small">
                  <span className="row" style={{ gap: 6 }}><Paperclip size={14} /> {file.name} <span className="muted">({fmtSize(file.size)})</span></span>
                  <button type="button" className="btn sm ghost" aria-label="Hapus" onClick={() => setFiles(files.filter((_, j) => j !== i))}><X size={14} /></button>
                </div>
              ))}
            </div>
          )}
          <div className="row">
            <button type="button" className="btn sm" onClick={locate}><MapPin size={14} /> Sertakan lokasi saya</button>
            {pos && <span className="badge ok">Lokasi terlampir (±{Math.round(pos.accuracy)} m)</span>}
          </div>
          <p className="muted small">Lokasi bersifat opsional dan hanya menjadi informasi tambahan bagi HRD.</p>
          <div><button className="btn primary" disabled={busy}><Check size={16} /> Kirim pengajuan</button> {busy && <span className="spin" />}</div>
        </form>

        <div className="card flush">
          <div className="card-head">
            <h2>Pengajuan Saya</h2>
            <span className="muted small">Klik baris untuk detail</span>
          </div>
          <div className="table-wrap">
            {list.loading ? <Spinner /> : list.error ? <div className="alert bad">{list.error}</div> : !list.data.data.length ? <Empty>Belum ada pengajuan.</Empty> : (
              <table><thead><tr><th>Tanggal</th><th>Jenis</th><th>Jam</th><th>Status</th></tr></thead>
                <tbody>{list.data.data.map((r) => (
                  <tr key={r.id} style={{ cursor: 'pointer' }} onClick={() => setOpen(r)}>
                    <td><b>{fmtDate(r.attendance_date)}</b></td>
                    <td>{r.type_label}{r.destination && <div className="muted small">{r.destination}</div>}</td>
                    <td>{r.start_time}–{r.end_time}</td>
                    <td><StatusBadge value={r.status} /></td>
                  </tr>
                ))}</tbody></table>
            )}
          </div>
          {list.data && <Pager meta={list.data} onPage={setPage} />}
        </div>
      </div>
      {open && (
        <Modal title="Detail Pengajuan" onClose={() => setOpen(null)}>
          <Detail r={open} docBase={`/employee/remote-attendance/${open.id}/documents`} toast={toast} />
          {open.status === 'pending' && <div style={{ marginTop: 16 }}><button className="btn danger" onClick={() => cancel(open.id)}>Batalkan pengajuan</button></div>}
        </Modal>
      )}
    </>
  )
}

function Detail({ r, docBase, toast }) {
  return (
    <div className="stack">
      <dl className="kv">
        {r.employee && <><dt>Karyawan</dt><dd><b>{r.employee.full_name}</b> <span className="muted small">({r.employee.employee_number})</span></dd></>}
        <dt>Jenis</dt><dd>{r.type_label}</dd>
        <dt>Tanggal & Jam</dt><dd>{fmtDate(r.attendance_date)}, {r.start_time}–{r.end_time}</dd>
        <dt>Tujuan</dt><dd>{r.destination || '-'}</dd>
        <dt>Kegiatan</dt><dd className="prewrap">{r.description}</dd>
        <dt>Lokasi</dt><dd>{r.latitude != null ? <a href={`https://www.google.com/maps?q=${r.latitude},${r.longitude}`} target="_blank" rel="noreferrer">{Number(r.latitude).toFixed(5)}, {Number(r.longitude).toFixed(5)}</a> : 'Tidak dilampirkan'}{r.accuracy_meters != null && <span className="muted small"> (±{r.accuracy_meters} m)</span>}</dd>
        <dt>Diajukan</dt><dd>{fmtDateTime(r.created_at)}</dd>
        <dt>Status</dt><dd><StatusBadge value={r.status} /></dd>
        {r.reviewed_at && <><dt>Diproses</dt><dd>{fmtDateTime(r.reviewed_at)} oleh {r.reviewer || '-'}</dd></>}
        {r.review_notes && <><dt>Catatan HRD</dt><dd className="prewrap">{r.review_notes}</dd></>}
      </dl>
      <div><b>Dokumen pendukung</b><Docs docs={r.documents} base={docBase} toast={toast} /></div>
    </div>
  )
}

/** HRD: tinjau pengajuan absensi luar kantor beserta dokumen, lalu setujui atau tolak. */
export function HrdRemote() {
  const toast = useToast()
  const [f, setF] = useState({ status: 'pending', attendance_type: '', q: '', from: '', to: '', page: 1 })
  const list = useLoad(() => api.get('/hrd/remote-attendance' + qs(f)), [JSON.stringify(f)])
  const [open, setOpen] = useState(null)
  const [notes, setNotes] = useState('')
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value, page: 1 })
  const close = () => { setOpen(null); setNotes('') }

  const act = async (kind) => {
    if (kind === 'reject' && !notes.trim()) { toast('Isi alasan penolakan.', 'bad'); return }
    setBusy(true)
    try {
      await api.post(`/hrd/remote-attendance/${open.id}/${kind}`, { notes })
      toast(kind === 'approve' ? 'Pengajuan disetujui dan masuk rekap absensi.' : 'Pengajuan ditolak.')
      close(); list.reload()
    } catch (e) { toast(e.message, 'bad') } finally { setBusy(false) }
  }

  return (
    <>
      <PageHead title="Persetujuan Absensi Luar Kantor" subtitle="Periksa dokumen pendukung WFH / kunjungan klien sebelum menyetujui." />
      <div className="tabs">
        {[['pending', 'Menunggu'], ['approved', 'Disetujui'], ['rejected', 'Ditolak'], ['cancelled', 'Dibatalkan'], ['', 'Semua']].map(([k, l]) => (
          <button key={k} className={f.status === k ? 'on' : ''} onClick={() => setF({ ...f, status: k, page: 1 })}>{l}</button>
        ))}
      </div>
      <div className="card filter-bar">
        <div className="input-icon">
          <Search size={16} />
          <input placeholder="Cari nama / no. karyawan…" value={f.q} onChange={set('q')} />
        </div>
        <select style={{ width: 190 }} value={f.attendance_type} onChange={set('attendance_type')}>
          <option value="">Semua jenis</option>
          {Object.entries(REMOTE_TYPES).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
        </select>
        <label className="date-pill">Dari <input type="date" value={f.from} onChange={set('from')} /></label>
        <label className="date-pill">Sampai <input type="date" value={f.to} onChange={set('to')} /></label>
      </div>
      <div className="card flush"><div className="table-wrap">
        {list.loading ? <Spinner /> : list.error ? <div className="alert bad">{list.error}</div> : !list.data.data.length ? <Empty>Tidak ada pengajuan.</Empty> : (
          <table><thead><tr><th>Tanggal</th><th>Karyawan</th><th>Jenis</th><th>Jam</th><th>Dokumen</th><th>Status</th><th /></tr></thead>
            <tbody>{list.data.data.map((r) => (
              <tr key={r.id}>
                <td>{fmtDate(r.attendance_date)}</td>
                <td><b>{r.employee?.full_name}</b><div className="muted small">{r.employee?.employee_number}</div></td>
                <td>{r.type_label}{r.destination && <div className="muted small">{r.destination}</div>}</td>
                <td>{r.start_time}–{r.end_time}</td>
                <td><span className="badge">{r.documents.length} file</span></td>
                <td><StatusBadge value={r.status} /></td>
                <td className="right"><button className="btn sm" onClick={() => setOpen(r)}>{r.status === 'pending' ? 'Tinjau' : 'Detail'}</button></td>
              </tr>
            ))}</tbody></table>
        )}
      </div>{list.data && <Pager meta={list.data} onPage={(p) => setF({ ...f, page: p })} />}</div>

      {open && (
        <Modal title="Tinjau Pengajuan" onClose={close} wide>
          <Detail r={open} docBase={`/hrd/remote-attendance/${open.id}/documents`} toast={toast} />
          {open.status === 'pending' && (
            <div className="stack" style={{ marginTop: 18, paddingTop: 16, borderTop: '1px solid var(--line)' }}>
              <Field label="Catatan (wajib bila menolak)">
                <textarea value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={1000} />
              </Field>
              <div className="row">
                <button className="btn primary" disabled={busy} onClick={() => act('approve')}><Check size={16} /> Setujui</button>
                <button className="btn danger" disabled={busy} onClick={() => act('reject')}><X size={16} /> Tolak</button>
                {busy && <span className="spin" />}
              </div>
            </div>
          )}
        </Modal>
      )}
    </>
  )
}
