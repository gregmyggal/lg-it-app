import { useState } from 'react';
import { Link } from 'react-router-dom';
import AdminButton from '../AdminButton';
import Banner from '../ui/Banner';
import { EmptyBlock, ErrorBlock, LoadingBlock } from '../ui/DataStates';
import { telechargerPdf } from '../../hooks/useTimesheets';
import { telechargerZipAnnuel, useDocumentsPaie } from '../../hooks/useDocumentsPaie';
import { useToast } from '../../hooks/useToast';
import { enregistrerBlob } from '../../utils/telechargement';
import { MOIS_LONGS, formatDate } from '../../utils/dates';
import { ADMIN_COLORS, ADMIN_RADIUS, ADMIN_SPACING } from '../../styles/AdminDesignSystem';

const euro = (v) => (v == null ? '—' : `${Number(v).toLocaleString('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} €`);
const libelleMois = (m) => MOIS_LONGS[m - 1].charAt(0).toUpperCase() + MOIS_LONGS[m - 1].slice(1);

const STATUTS = {
  signee: (d) => ({ texte: `Signée le ${formatDate(d.signe_le)}`, fond: 'var(--tone-success-bg)', couleur: 'var(--tone-success-fg)' }),
  a_signer: () => ({ texte: 'À signer', fond: 'var(--tone-warning-bg)', couleur: 'var(--tone-warning-fg)' }),
  fiche_en_attente: () => ({ texte: 'Signée · fiche pas encore générée', fond: 'var(--tone-info-bg)', couleur: 'var(--tone-info-fg)' }),
};

function BadgeStatut({ doc }) {
  const s = STATUTS[doc.statut](doc);
  return (
    <span style={{ background: s.fond, color: s.couleur, borderRadius: 9999, padding: '2px 10px', fontSize: 13, fontWeight: 700, whiteSpace: 'nowrap' }}>
      {s.texte}
    </span>
  );
}

/**
 * Liste consolidée des documents de paie (année → mois). `professeurId` absent = « Mes documents » (professeur) ;
 * présent = dossier staff (avec le zip annuel).
 */
export default function DocumentsPaieListe({ professeurId = null }) {
  const [annee, setAnnee] = useState(null);
  const { data, loading, error, recharger } = useDocumentsPaie(professeurId, annee);
  const [enCours, setEnCours] = useState(null);
  const toast = useToast();
  const staff = professeurId != null;

  async function telecharger(pdfId, nom) {
    setEnCours(pdfId);
    try {
      enregistrerBlob(await telechargerPdf(pdfId), nom);
    } catch (err) {
      toast.error(err.response?.status === 404 ? 'Fichier introuvable, contactez la direction.' : 'Téléchargement impossible.');
    } finally {
      setEnCours(null);
    }
  }

  async function zip() {
    setEnCours('zip');
    try {
      enregistrerBlob(await telechargerZipAnnuel(professeurId, data.annee), `dossier-paie-${data.annee}.zip`);
    } catch {
      toast.error('Export impossible.');
    } finally {
      setEnCours(null);
    }
  }

  if (loading && !data) return <LoadingBlock message="Chargement des documents…" lignes={4} />;
  if (error && !data) return <ErrorBlock message={error} onRetry={recharger} />;

  const aSigner = data.documents.filter((d) => d.statut === 'a_signer');

  return (
    <div style={{ display: 'grid', gap: ADMIN_SPACING.lg }}>
      <div style={{ display: 'flex', gap: ADMIN_SPACING.md, alignItems: 'center', flexWrap: 'wrap' }}>
        {data.annees.length > 0 && (
          <label>
            Année{' '}
            <select value={data.annee} onChange={(e) => setAnnee(Number(e.target.value))} style={{ minHeight: 44, padding: '0 8px' }}>
              {data.annees.map((a) => (
                <option key={a} value={a}>{a}</option>
              ))}
            </select>
          </label>
        )}
        <span style={{ color: ADMIN_COLORS.textSecondary }}>
          {data.documents.filter((d) => d.statut === 'signee').length} fiche(s) signée(s) en {data.annee}
        </span>
        {staff && data.documents.some((d) => d.pdf_id) && (
          <AdminButton style={{ marginLeft: 'auto' }} disabled={enCours === 'zip'} onClick={zip}>
            Zip de l'année {data.annee}
          </AdminButton>
        )}
      </div>

      {!staff && aSigner.length > 0 && (
        <Banner tone="warning">
          {aSigner.length} fiche(s) à signer ({aSigner.map((d) => libelleMois(d.mois).toLowerCase()).join(', ')}).{' '}
          <Link to="/timesheets">Aller à Mon mois</Link>
        </Banner>
      )}

      {data.documents.length === 0 ? (
        <EmptyBlock icon="📄" title="Aucun document">
          {staff
            ? `Aucune fiche générée pour ${data.annee}.`
            : 'Vos fiches de défraiement signées apparaîtront ici après la validation de votre premier mois.'}
        </EmptyBlock>
      ) : (
        <ul style={{ listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: ADMIN_SPACING.md }}>
          {data.documents.map((d) => (
            <li
              key={`${d.annee}-${d.mois}`}
              style={{ background: ADMIN_COLORS.cardBg, border: `1px solid ${ADMIN_COLORS.border}`, borderRadius: ADMIN_RADIUS.md, padding: ADMIN_SPACING.lg }}
            >
              <div style={{ display: 'flex', gap: ADMIN_SPACING.md, flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between' }}>
                <div>
                  <strong>{libelleMois(d.mois)} {d.annee}</strong> <BadgeStatut doc={d} />
                  <div style={{ color: ADMIN_COLORS.textSecondary, fontSize: 13 }}>
                    {[d.employeur, euro(d.total_eur), d.version ? `v${d.version}` : null].filter(Boolean).join(' · ')}
                  </div>
                </div>
                {d.pdf_id && (
                  <AdminButton
                    style={{ minHeight: 44 }}
                    disabled={enCours === d.pdf_id}
                    onClick={() => telecharger(d.pdf_id, d.nom_fichier)}
                    aria-label={`Télécharger la fiche de ${libelleMois(d.mois)} ${d.annee}`}
                  >
                    Télécharger
                  </AdminButton>
                )}
              </div>
              {d.versions_precedentes.length > 0 && (
                <details style={{ marginTop: ADMIN_SPACING.sm }}>
                  <summary style={{ cursor: 'pointer', color: ADMIN_COLORS.textSecondary, fontSize: 13 }}>
                    {d.versions_precedentes.length} version(s) précédente(s)
                  </summary>
                  <ul style={{ margin: '8px 0 0', paddingLeft: 18 }}>
                    {d.versions_precedentes.map((v) => (
                      <li key={v.pdf_id} style={{ fontSize: 13 }}>
                        v{v.version} · générée le {formatDate(v.genere_le)}{' '}
                        <button type="button" style={{ background: 'none', border: 0, padding: 0, color: ADMIN_COLORS.primary, textDecoration: 'underline', cursor: 'pointer' }} onClick={() => telecharger(v.pdf_id, v.nom_fichier)}>Télécharger</button>
                      </li>
                    ))}
                  </ul>
                </details>
              )}
            </li>
          ))}
        </ul>
      )}
      {!staff && (
        <p style={{ fontSize: 13, color: ADMIN_COLORS.textSecondary }}>
          Pour vérifier l'authenticité d'une signature, utilisez le lien ou le QR code imprimé sur la fiche.
        </p>
      )}
    </div>
  );
}
