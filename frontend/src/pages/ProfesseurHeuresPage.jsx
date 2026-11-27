import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import client from '../api/client';
import { AdminPageHeader, AdminPageContent } from '../components/AdminPageLayout';
import ProfesseurOnglets from '../components/professeurs/ProfesseurOnglets';
import { EmptyBlock, ErrorBlock, LoadingBlock } from '../components/ui/DataStates';
import { formatDate } from '../utils/dates';
import { ADMIN_COLORS, ADMIN_RADIUS, ADMIN_SPACING } from '../styles/AdminDesignSystem';

const moisCourant = () => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};

/** PAIE-01 : onglet « Heures / mois » du dossier d'un professeur (staff) ; l'encodage se poursuit dans Timesheets. */
export default function ProfesseurHeuresPage() {
  const { id } = useParams();
  const [mois, setMois] = useState(moisCourant());
  const [professeur, setProfesseur] = useState(null);
  const [detail, setDetail] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  useEffect(() => {
    client.get(`/professeurs/${id}`).then((res) => setProfesseur(res.data)).catch(() => setProfesseur(null));
  }, [id]);

  async function charger() {
    setLoading(true);
    try {
      const [annee, m] = mois.split('-').map(Number);
      const res = await client.get(`/professeurs/${id}/timesheets-mois`, { params: { annee, mois: m } });
      setDetail(res.data);
      setError(null);
    } catch {
      setError('Impossible de charger les heures du mois.');
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    charger();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id, mois]);

  const lignes = detail?.lignes ?? [];
  const total = lignes.reduce((s, l) => s + Number(l.nombre_heures || 0), 0);

  return (
    <>
      <AdminPageHeader
        icon="👨‍🏫"
        title={professeur ? `${professeur.prenom} ${professeur.nom}` : 'Dossier du professeur'}
        description="Heures par mois"
      />
      <AdminPageContent>
        <ProfesseurOnglets id={id} />
        <div style={{ display: 'flex', gap: ADMIN_SPACING.md, alignItems: 'center', flexWrap: 'wrap', marginBottom: ADMIN_SPACING.lg }}>
          <label>
            Mois{' '}
            <input type="month" value={mois} onChange={(e) => e.target.value && setMois(e.target.value)} style={{ minHeight: 44, padding: '0 8px' }} />
          </label>
          <Link to={`/admin/timesheets?professeur=${id}&mois=${mois}`} style={{ marginLeft: 'auto' }}>
            Ouvrir l'encodage du mois dans Timesheets →
          </Link>
        </div>

        {loading && !detail ? (
          <LoadingBlock message="Chargement des heures…" lignes={4} />
        ) : error ? (
          <ErrorBlock message={error} onRetry={charger} />
        ) : lignes.length === 0 ? (
          <EmptyBlock icon="🕐" title="Aucune heure sur ce mois">Aucune saisie pour ce professeur sur la période choisie.</EmptyBlock>
        ) : (
          <>
            <p style={{ color: ADMIN_COLORS.textSecondary }}>
              {lignes.length} saisie(s) · {total.toLocaleString('fr-BE')} h
            </p>
            <ul style={{ listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: ADMIN_SPACING.sm }}>
              {lignes.map((l) => (
                <li
                  key={l.id}
                  style={{ background: ADMIN_COLORS.cardBg, border: `1px solid ${ADMIN_COLORS.border}`, borderRadius: ADMIN_RADIUS.md, padding: ADMIN_SPACING.md, display: 'flex', justifyContent: 'space-between', gap: ADMIN_SPACING.md, flexWrap: 'wrap' }}
                >
                  <span>{formatDate(l.date_prestation)} · {l.type_activite}</span>
                  <span>{Number(l.nombre_heures).toLocaleString('fr-BE')} h · {l.statut_validation}</span>
                </li>
              ))}
            </ul>
          </>
        )}
      </AdminPageContent>
    </>
  );
}
