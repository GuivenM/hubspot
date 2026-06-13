import { useState, useEffect, useCallback } from 'react'
import { api } from '../api'
import { useApp } from '../AppContext'
import { Empty, Loading, FormGroup } from '../components/ui'

const fmtDate = d => d ? new Date(d).toLocaleDateString('fr-FR', { weekday: 'long', day: '2-digit', month: 'long' }) : '—'

export default function Rapports() {
  const { toast, isAdmin, user } = useApp()
  const [rapports, setRapports]  = useState([])
  const [hebdo, setHebdo]        = useState([])
  const [loading, setLoading]    = useState(true)
  const [tab, setTab]            = useState(isAdmin ? 'hebdo' : 'mes-rapports')
  const [modal, setModal]        = useState(false)
  const [selected, setSelected]  = useState(null)

  const load = useCallback(() => {
    setLoading(true)
    const calls = [api.get('/rapports')]
    if (isAdmin) calls.push(api.get('/rapports/hebdo'))
    Promise.all(calls)
      .then(([r, h]) => {
        setRapports(r.data || [])
        if (h) setHebdo(h.data || [])
      })
      .catch(e => toast(e.message, 'error'))
      .finally(() => setLoading(false))
  }, [isAdmin])

  useEffect(() => { load() }, [load])

  async function soumettre(id) {
    if (!confirm('Soumettre ce rapport ? Il ne pourra plus être modifié.')) return
    try { await api.put(`/rapports/${id}`, {}); toast('Rapport soumis', 'success'); load() }
    catch (e) { toast(e.message, 'error') }
  }

  // Grouper le rapport hebdo par technicien
  const parTech = hebdo.reduce((acc, r) => {
    const key = r.technicien_nom || 'Inconnu'
    if (!acc[key]) acc[key] = []
    acc[key].push(r)
    return acc
  }, {})

  return (
    <div className="content">
      {/* Tabs */}
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 16 }}>
        <div className="tabs" style={{ marginBottom: 0, borderBottom: 'none' }}>
          {!isAdmin && (
            <div className={`tab${tab === 'mes-rapports' ? ' active' : ''}`} onClick={() => setTab('mes-rapports')}>
              <i className="ti ti-report" style={{ marginRight: 5 }} />Mes rapports
            </div>
          )}
          {isAdmin && (
            <>
              <div className={`tab${tab === 'hebdo' ? ' active' : ''}`} onClick={() => setTab('hebdo')}>
                <i className="ti ti-calendar-week" style={{ marginRight: 5 }} />Rapport hebdomadaire
              </div>
              <div className={`tab${tab === 'tous' ? ' active' : ''}`} onClick={() => setTab('tous')}>
                <i className="ti ti-list" style={{ marginRight: 5 }} />Tous les rapports
              </div>
            </>
          )}
        </div>
        {!isAdmin && (
          <button className="btn primary" onClick={() => setModal(true)}>
            <i className="ti ti-plus" /> Rapport du jour
          </button>
        )}
      </div>

      {loading ? <Loading /> : (
        <>
          {/* Vue technicien — ses rapports */}
          {tab === 'mes-rapports' && (
            <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
              {rapports.length === 0
                ? <Empty icon="report-off" message="Aucun rapport — rédigez votre premier rapport du jour !" />
                : rapports.map(r => (
                  <div key={r.id} style={{ background: 'var(--bg)', border: '1px solid var(--border)', borderLeft: `4px solid ${r.statut === 'soumis' ? 'var(--success)' : 'var(--warning)'}`, borderRadius: 'var(--radius)', padding: '14px 16px' }}>
                    <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 8 }}>
                      <div>
                        <strong style={{ fontSize: 14 }}>{fmtDate(r.date_rapport)}</strong>
                        <span style={{ marginLeft: 10, fontSize: 11, fontWeight: 600, padding: '2px 8px', borderRadius: 10, background: r.statut === 'soumis' ? '#e8f5e9' : '#fff8e1', color: r.statut === 'soumis' ? '#2e7d32' : '#e65100' }}>
                          {r.statut === 'soumis' ? '✓ Soumis' : '✏ Brouillon'}
                        </span>
                      </div>
                      <div style={{ display: 'flex', gap: 6 }}>
                        {r.statut === 'brouillon' && (
                          <>
                            <button className="btn sm" onClick={() => { setSelected(r); setModal(true) }}>
                              <i className="ti ti-edit" /> Modifier
                            </button>
                            <button className="btn sm primary" onClick={() => soumettre(r.id)}>
                              <i className="ti ti-send" /> Soumettre
                            </button>
                          </>
                        )}
                      </div>
                    </div>
                    <div style={{ fontSize: 13, color: 'var(--text2)', lineHeight: 1.7 }}>
                      <strong>Activités :</strong> {r.contenu}
                    </div>
                    {r.interventions && (
                      <div style={{ fontSize: 13, color: 'var(--text2)', marginTop: 6 }}>
                        <strong>Interventions :</strong> {r.interventions}
                      </div>
                    )}
                    {r.problemes && (
                      <div style={{ fontSize: 13, color: 'var(--danger)', marginTop: 6 }}>
                        <strong>Problèmes :</strong> {r.problemes}
                      </div>
                    )}
                  </div>
                ))
              }
            </div>
          )}

          {/* Vue admin — rapport hebdo consolidé */}
          {tab === 'hebdo' && (
            <div>
              <div style={{ background: 'var(--primary-light)', border: '1px solid var(--g100)', borderRadius: 'var(--radius)', padding: '10px 16px', marginBottom: 16, fontSize: 13, color: 'var(--primary)' }}>
                <i className="ti ti-calendar-week" style={{ marginRight: 6 }} />
                Rapports soumis cette semaine — {hebdo.length} rapport(s) de {Object.keys(parTech).length} technicien(s)
              </div>

              {Object.keys(parTech).length === 0
                ? <Empty icon="report-off" message="Aucun rapport soumis cette semaine" />
                : Object.entries(parTech).map(([nom, raps]) => (
                  <div key={nom} className="card" style={{ marginBottom: 14 }}>
                    <div className="card-title">
                      <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                        <div style={{ width: 32, height: 32, borderRadius: '50%', background: '#f3e5f5', color: '#6a1b9a', display: 'flex', alignItems: 'center', justifyContent: 'center', fontWeight: 700, fontSize: 12 }}>
                          {nom.split(' ').map(w => w[0]).join('').toUpperCase().slice(0, 2)}
                        </div>
                        <span>{nom}</span>
                        <span style={{ fontSize: 12, color: 'var(--text3)' }}>— {raps.length} jour(s)</span>
                      </div>
                    </div>
                    {raps.map(r => (
                      <div key={r.id} style={{ borderTop: '1px solid var(--border)', padding: '10px 0' }}>
                        <div style={{ fontSize: 12, fontWeight: 600, color: 'var(--text3)', marginBottom: 6 }}>
                          {fmtDate(r.date_rapport)}
                        </div>
                        <p style={{ fontSize: 13, color: 'var(--text2)', marginBottom: r.interventions || r.problemes ? 4 : 0 }}>
                          {r.contenu}
                        </p>
                        {r.interventions && <p style={{ fontSize: 12, color: 'var(--text2)' }}><strong>Interventions :</strong> {r.interventions}</p>}
                        {r.problemes    && <p style={{ fontSize: 12, color: 'var(--danger)' }}><strong>Problèmes :</strong> {r.problemes}</p>}
                      </div>
                    ))}
                  </div>
                ))
              }
            </div>
          )}

          {/* Vue admin — tous les rapports */}
          {tab === 'tous' && (
            <div className="card" style={{ padding: 0 }}>
              {rapports.length === 0
                ? <Empty icon="report-off" message="Aucun rapport" />
                : (
                  <div className="table-wrap">
                    <table>
                      <thead>
                        <tr>
                          <th>Technicien</th><th>Date</th><th>Statut</th><th>Aperçu</th>
                        </tr>
                      </thead>
                      <tbody>
                        {rapports.map(r => (
                          <tr key={r.id}>
                            <td><strong>{r.technicien_nom || '—'}</strong></td>
                            <td>{fmtDate(r.date_rapport)}</td>
                            <td>
                              <span style={{ fontSize: 11, fontWeight: 600, padding: '2px 8px', borderRadius: 10, background: r.statut === 'soumis' ? '#e8f5e9' : '#fff8e1', color: r.statut === 'soumis' ? '#2e7d32' : '#e65100' }}>
                                {r.statut === 'soumis' ? '✓ Soumis' : '✏ Brouillon'}
                              </span>
                            </td>
                            <td style={{ color: 'var(--text2)', fontSize: 12, maxWidth: 300, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                              {r.contenu}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )
              }
            </div>
          )}
        </>
      )}

      {/* Modal rédaction rapport */}
      {modal && (
        <RapportModal
          rapport={selected}
          onClose={() => { setModal(false); setSelected(null) }}
          onSaved={() => { setModal(false); setSelected(null); load(); toast('Rapport sauvegardé', 'success') }}
        />
      )}
    </div>
  )
}

function RapportModal({ rapport, onClose, onSaved }) {
  const { toast } = useApp()
  const [form, setForm] = useState({
    contenu:       rapport?.contenu       || '',
    interventions: rapport?.interventions || '',
    problemes:     rapport?.problemes     || '',
    date_rapport:  rapport?.date_rapport  || new Date().toISOString().split('T')[0],
  })
  const [saving, setSaving] = useState(false)
  const f = k => e => setForm(p => ({ ...p, [k]: e.target.value }))

  async function save(e) {
    e.preventDefault(); setSaving(true)
    try { await api.post('/rapports', form); onSaved() }
    catch (err) { toast(err.message, 'error') }
    finally { setSaving(false) }
  }

  return (
    <div className="overlay" onClick={e => e.target === e.currentTarget && onClose()}>
      <div className="modal" style={{ maxWidth: 580 }}>
        <div className="modal-header">
          <span className="modal-title">
            {rapport ? 'Modifier le rapport' : 'Rapport du jour'}
          </span>
          <button className="btn sm icon" onClick={onClose}><i className="ti ti-x" /></button>
        </div>
        <form onSubmit={save}>
          <div className="modal-body">
            <FormGroup label="Date">
              <input type="date" className="form-control" value={form.date_rapport} onChange={f('date_rapport')} />
            </FormGroup>
            <FormGroup label="Activités réalisées" required>
              <textarea className="form-control" rows={4} value={form.contenu} onChange={f('contenu')}
                placeholder="Décrivez les tâches effectuées aujourd'hui…" required />
            </FormGroup>
            <FormGroup label="Interventions terrain">
              <textarea className="form-control" rows={3} value={form.interventions} onChange={f('interventions')}
                placeholder="Clients visités, installations effectuées…" />
            </FormGroup>
            <FormGroup label="Problèmes rencontrés">
              <textarea className="form-control" rows={2} value={form.problemes} onChange={f('problemes')}
                placeholder="Difficultés, blocages, points d'attention…" />
            </FormGroup>
          </div>
          <div className="modal-footer">
            <button type="button" className="btn" onClick={onClose}>Annuler</button>
            <button type="submit" className="btn primary" disabled={saving}>{saving ? '…' : 'Sauvegarder'}</button>
          </div>
        </form>
      </div>
    </div>
  )
}