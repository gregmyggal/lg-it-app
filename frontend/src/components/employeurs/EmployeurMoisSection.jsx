import { useState } from 'react';
import AdminButton from '../AdminButton';
import Banner from '../ui/Banner';
import { LoadingBlock, ErrorBlock } from '../ui/DataStates';
import { Table, Th, Td, Tr } from '../ui/Table';
import DefinirEmployeurModal from './DefinirEmployeurModal';
import { useEmployeursMois, useHistoriqueEmployeurs } from '../../hooks/useEmployeurs';
import { useToast } from '../../hooks/useToast';
import { NOMS_MOIS_COURTS, SOURCES_EMPLOYEUR, TON_EMPLOYEUR } from '../../utils/employeurs';
import { MOIS_LONGS, formatDateHeure } from '../../utils/dates';
import { ADMIN_COLORS, ADMIN_RADIUS, ADMIN_SPACING, ADMIN_TONES } from '../../styles/AdminDesignSystem';

const estHerite = (m) => m.source === 'herite' || m.source === 'defaut';
const tonDe = (employeur) => ADMIN_TONES[TON_EMPLOYEUR[employeur?.couleur_badge]] || ADMIN_TONES.neutral;
const libelleMoisLong = (n) => MOIS_LONGS[n - 1].charAt(0).toUpperCase() + MOIS_LONGS[n - 1].slice(1);

/** Regroupe les mois consécutifs de même employeur, même état (hérité ou non) et même verrou en « périodes ». */
function periodes(mois) {
  const res = [];
  for (const m of mois) {
    const cle = `${m.employeur?.id}|${estHerite(m)}|${m.verrouille ? 1 : 0}`;
    const derniere = res[res.length - 1];
    if (derniere && derniere.cle === cle) derniere.mois.push(m);
    else res.push({ cle, mois: [m] });
  }
  return res;
}

function libellePeriode(p, annee) {
  const a = p.mois[0].mois;
  const b = p.mois[p.mois.length - 1].mois;
  return a === b ? `${libelleMoisLong(a)} ${annee}` : `${libelleMoisLong(a)} → ${libelleMoisLong(b)} ${annee}`;
}

/** Pastille d'état d'une période : le texte porte l'information (la couleur ne la porte jamais seule). */
function EtatPeriode({ m }) {
  if (m.verrouille) return <span style={{ fontSize: 12, color: 'var(--c-text-2)' }}><span role="img" aria-label="Mois verrouillé">🔒</span> {m.raison_verrou || 'verrouillé'}</span>;
  if (estHerite(m)) return <span style={{ fontSize: 12, border: '1px dashed var(--c-text-2)', borderRadius: 9999, padding: '1px 8px', color: 'var(--c-text-2)' }}>{SOURCES_EMPLOYEUR[m.source]}</span>;
  return null;
}

/**
 * Employeur par mois d'un animateur (EMP-01, mock-up C) : frise des 12 mois (clic = éditer ; Maj+clic = sélectionner
 * plusieurs mois) et historique des changements. Staff uniquement ; le serveur décide des droits et des verrous.
 *
 * @param {object} props
 * @param {number} props.professeurId
 * @param {string} props.professeurNom
 * @param {number} [props.anneeInitiale]
 * @param {() => void} [props.onChange] rechargement des vues parentes après un changement
 */
export default function EmployeurMoisSection({ professeurId, professeurNom, anneeInitiale, onChange }) {
  const toast = useToast();
  const [annee, setAnnee] = useState(anneeInitiale || new Date().getFullYear());
  const frise = useEmployeursMois(professeurId, annee);
  const historique = useHistoriqueEmployeurs(professeurId, annee);
  const [selection, setSelection] = useState(new Set());
  const [edition, setEdition] = useState(null); // liste de numéros de mois à éditer
  const [recap, setRecap] = useState(null);

  const mois = frise.data?.mois || [];
  const parNumero = new Map(mois.map((m) => [m.mois, m]));
  const groupes = periodes(mois);
  const maintenant = annee === new Date().getFullYear() ? parNumero.get(new Date().getMonth() + 1) : null;
  const legende = [...mois.reduce((acc, m) => {
    const e = acc.get(m.employeur?.id) || { employeur: m.employeur || { id: 0, nom: '—' }, n: 0 };
    e.n += 1;
    return acc.set(m.employeur?.id, e);
  }, new Map()).values()];

  function cliquer(m, e) {
    if (e.shiftKey || e.ctrlKey || e.metaKey) {
      setSelection((prev) => {
        const n = new Set(prev);
        if (n.has(m.mois)) n.delete(m.mois);
        else n.add(m.mois);
        return n;
      });
      return;
    }
    setSelection(new Set());
    setEdition([m.mois]);
  }

  const cibles = (edition || []).map((n) => ({
    professeur_id: professeurId,
    professeur: edition.length > 1 ? `${NOMS_MOIS_COURTS[n - 1]} ${annee}` : professeurNom,
    ...(edition.length > 1 ? { mois: n } : {}),
    vue: parNumero.get(n),
  }));

  function apres({ message, ignores }) {
    setEdition(null);
    setSelection(new Set());
    setRecap(ignores.length ? ignores : null);
    toast.success(message);
    frise.reload();
    historique.reload();
    onChange?.();
  }

  return (
    <section aria-label="Employeur par mois" style={{ border: '1px solid var(--c-border)', borderRadius: 8, background: 'var(--c-card)', padding: 16, marginBottom: ADMIN_SPACING.lg }}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', gap: ADMIN_SPACING.md }}>
        <h3 style={{ margin: 0 }}>Employeur par mois</h3>
        <div style={{ display: 'flex', alignItems: 'center', gap: ADMIN_SPACING.md }}>
          <AdminButton variant="secondary" size="sm" onClick={() => setAnnee(annee - 1)} aria-label="Année précédente">‹</AdminButton>
          <strong aria-live="polite">{annee}</strong>
          <AdminButton variant="secondary" size="sm" onClick={() => setAnnee(annee + 1)} aria-label="Année suivante">›</AdminButton>
        </div>
      </div>
      {frise.loading && !frise.data && <LoadingBlock message="Chargement des employeurs…" lignes={2} />}
      {frise.error && <ErrorBlock message="Impossible de charger les employeurs." onRetry={frise.reload} />}
      {recap && (
        <Banner tone="warning">
          Ignoré(s) : {recap.map((r) => `${r.professeur} (${r.raison})`).join(' · ')}
        </Banner>
      )}

      {frise.data && (
        <>
          {maintenant && (
            <div style={{ display: 'flex', gap: ADMIN_SPACING.md, alignItems: 'center', flexWrap: 'wrap', background: 'var(--c-hover, var(--c-bg))', border: `1px solid ${ADMIN_COLORS.border}`, borderRadius: ADMIN_RADIUS.md, padding: ADMIN_SPACING.md, margin: `${ADMIN_SPACING.md} 0` }}>
              <span aria-hidden="true" style={{ width: 12, height: 12, borderRadius: '50%', background: tonDe(maintenant.employeur).fg, flex: 'none' }} />
              <div style={{ minWidth: 0 }}>
                <strong>{libelleMoisLong(maintenant.mois)} {annee} : {maintenant.employeur?.nom || '—'}</strong>
                <div style={{ fontSize: 13, color: 'var(--c-text-2)' }}>
                  {maintenant.source === 'defaut' ? 'Employeur par défaut, pas encore défini' : estHerite(maintenant) ? 'Hérité du mois précédent, pas encore confirmé' : 'Confirmé'}
                </div>
              </div>
              {estHerite(maintenant) && maintenant.modifiable && (
                <AdminButton size="sm" style={{ marginLeft: 'auto', minHeight: 44 }} onClick={() => setEdition([maintenant.mois])}>Confirmer</AdminButton>
              )}
            </div>
          )}

          <div role="group" aria-label={`Employeur de chaque mois de ${annee}`} style={{ display: 'grid', gridTemplateColumns: 'repeat(12, 1fr)', gap: 3, marginTop: ADMIN_SPACING.md }}>
            {mois.map((m) => {
              const ton = tonDe(m.employeur);
              const sel = selection.has(m.mois);
              return (
                <button
                  key={m.mois}
                  type="button"
                  onClick={(e) => cliquer(m, e)}
                  aria-pressed={sel}
                  aria-label={`${libelleMoisLong(m.mois)} : ${m.employeur?.nom || '—'}${estHerite(m) ? ` (${SOURCES_EMPLOYEUR[m.source]})` : ''}${m.verrouille ? ', verrouillé' : ''}`}
                  title={m.raison_verrou || `${m.employeur?.nom || '—'}${estHerite(m) ? ` · ${SOURCES_EMPLOYEUR[m.source]}` : ''}`}
                  style={{
                    height: 34, borderRadius: 5, cursor: 'pointer', font: 'inherit', fontSize: 12, fontWeight: 700, padding: 0,
                    background: ton.bg, color: ton.fg, border: `1px solid ${ton.border}`,
                    backgroundImage: estHerite(m) ? 'repeating-linear-gradient(135deg, rgba(128,128,128,.35) 0 4px, transparent 4px 8px)' : 'none',
                    outline: sel ? `2px solid ${ADMIN_COLORS.primary}` : 'none', outlineOffset: 1,
                  }}
                >
                  {m.verrouille ? '🔒' : NOMS_MOIS_COURTS[m.mois - 1].charAt(0)}
                </button>
              );
            })}
          </div>
          <div aria-hidden="true" style={{ display: 'grid', gridTemplateColumns: 'repeat(12, 1fr)', gap: 3, fontSize: 11, color: 'var(--c-text-2)', textAlign: 'center' }}>
            {NOMS_MOIS_COURTS.map((n) => <span key={n} className="employeur-mois-court">{n}</span>)}
          </div>

          <ul style={{ listStyle: 'none', display: 'flex', gap: ADMIN_SPACING.lg, flexWrap: 'wrap', margin: `${ADMIN_SPACING.md} 0`, padding: 0, fontSize: 13 }}>
            {legende.map((l) => (
              <li key={l.employeur.id}>
                <span aria-hidden="true" style={{ display: 'inline-block', width: 10, height: 10, borderRadius: '50%', background: tonDe(l.employeur).fg, marginRight: 6 }} />
                {l.employeur.nom} · {l.n} mois
              </li>
            ))}
            <li style={{ color: 'var(--c-text-2)' }}>Hachuré = hérité, pas encore confirmé</li>
          </ul>

          {selection.size > 0 && (
            <div style={{ display: 'flex', gap: ADMIN_SPACING.sm, alignItems: 'center', flexWrap: 'wrap', border: `1px solid ${ADMIN_COLORS.primary}`, borderRadius: ADMIN_RADIUS.md, padding: ADMIN_SPACING.sm, marginBottom: ADMIN_SPACING.md }}>
              <strong>{selection.size} mois sélectionné(s)</strong>
              <AdminButton size="sm" style={{ marginLeft: 'auto' }} onClick={() => setEdition([...selection].sort((x, y) => x - y))}>Définir l’employeur…</AdminButton>
              <AdminButton size="sm" variant="secondary" onClick={() => setSelection(new Set())}>Annuler</AdminButton>
            </div>
          )}

          <h4 style={{ margin: `${ADMIN_SPACING.md} 0 ${ADMIN_SPACING.xs}` }}>Périodes</h4>
          <ul style={{ listStyle: 'none', margin: 0, padding: 0 }}>
            {groupes.map((p) => {
              const m = p.mois[0];
              return (
                <li key={m.mois} style={{ display: 'grid', gridTemplateColumns: 'auto 1fr auto', gap: ADMIN_SPACING.md, alignItems: 'center', padding: `${ADMIN_SPACING.sm} 0`, borderTop: `1px solid ${ADMIN_COLORS.border}` }}>
                  <span aria-hidden="true" style={{ width: 12, height: 12, borderRadius: '50%', background: tonDe(m.employeur).fg }} />
                  <div style={{ minWidth: 0 }}>
                    <strong>{libellePeriode(p, annee)}</strong>
                    <div style={{ fontSize: 13, color: 'var(--c-text-2)', overflowWrap: 'anywhere' }}>
                      {m.employeur?.nom || '—'} <EtatPeriode m={m} />
                    </div>
                  </div>
                  <AdminButton size="sm" variant="secondary" style={{ minHeight: 44 }} disabled={!m.modifiable} title={m.raison_verrou || undefined} onClick={() => setEdition(p.mois.map((x) => x.mois))}>
                    {m.modifiable ? 'Modifier' : 'Verrouillé'}
                  </AdminButton>
                </li>
              );
            })}
          </ul>
          <p style={{ fontSize: 12, color: 'var(--c-text-2)', margin: `${ADMIN_SPACING.sm} 0 0` }}>
            Clic sur un mois pour l’éditer ; Maj+clic pour en sélectionner plusieurs.
          </p>
        </>
      )}

      <details style={{ marginTop: ADMIN_SPACING.lg }}>
      <summary style={{ cursor: 'pointer', color: 'var(--c-text-2)' }}>Historique {annee}{historique.data ? ` (${historique.data.length} changement${historique.data.length > 1 ? 's' : ''})` : ''}</summary>
      {historique.loading && !historique.data && <LoadingBlock message="Chargement de l’historique…" lignes={2} />}
      {historique.error && <ErrorBlock message="Impossible de charger l’historique." onRetry={historique.reload} />}
      {historique.data && (historique.data.length === 0 ? (
        <p style={{ fontSize: 13, color: 'var(--c-text-2)', margin: 0 }}>Aucun changement enregistré en {annee}.</p>
      ) : (
        <Table caption={`Historique des changements d’employeur en ${annee}`} minWidth="560px" cards>
          <thead><tr><Th>Date</Th><Th>Mois</Th><Th>Changement</Th><Th>Par</Th><Th>Motif</Th></tr></thead>
          <tbody>
            {historique.data.map((h) => (
              <Tr key={h.id}>
                <Td label="Date">{formatDateHeure(h.created_at)}</Td>
                <Td label="Mois">{NOMS_MOIS_COURTS[h.mois - 1]} {h.annee}</Td>
                <Td label="Changement">{h.employeur_avant ? `${h.employeur_avant.nom} → ` : '→ '}{h.employeur_apres.nom}</Td>
                <Td label="Par">{h.auteur}</Td>
                <Td label="Motif">{h.motif || '—'}</Td>
              </Tr>
            ))}
          </tbody>
        </Table>
      ))}
      </details>

      {edition && frise.data && (
        <DefinirEmployeurModal annee={annee} mois={edition[0]} cibles={cibles} onClose={() => setEdition(null)} onDone={apres} />
      )}
    </section>
  );
}
