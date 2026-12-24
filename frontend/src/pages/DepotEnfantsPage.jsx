import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import AdminButton from '../components/AdminButton';
import AdminModal from '../components/AdminModal';
import Banner from '../components/ui/Banner';
import { Section } from '../components/ui/Card';
import { ErrorBlock, LoadingBlock } from '../components/ui/DataStates';
import LinkButton from '../components/ui/LinkButton';
import { ajouterEnfants, fermerDepot, nomImage, ouvrirDepot, reinitialiserImages, retirerEnfant, useDepotEnfants } from '../hooks/useCasier';
import { useAuth } from '../auth/AuthContext';
import { useToast } from '../hooks/useToast';
import { getErrorMessage } from '../api/errors';
import { ADMIN_COLORS, ADMIN_SPACING } from '../styles/AdminDesignSystem';

const RAFRAICHIR_MS = 10000;
const ligne = { display: 'flex', gap: ADMIN_SPACING.md, alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', padding: `${ADMIN_SPACING.sm} 0`, borderTop: `1px solid ${ADMIN_COLORS.border}` };

/** DEP-02 — côté adulte : ouvrir le dépôt, projeter le code, gérer la liste des enfants et leurs images secrètes. */
export default function DepotEnfantsPage() {
  const { id } = useParams();
  const { user } = useAuth();
  const etat = useDepotEnfants(id);
  const toast = useToast();
  const [liste, setListe] = useState('');
  const [aReinitialiser, setAReinitialiser] = useState(null);
  const [aRetirer, setARetirer] = useState(null);
  const [images, setImages] = useState([]);
  const [occupe, setOccupe] = useState(false);
  const data = etat.data;
  const { reload } = etat;
  const ouvert = Boolean(data?.code);

  // Suivi en direct pendant que le code est projeté.
  useEffect(() => {
    if (!ouvert) return undefined;
    const minuteur = setInterval(reload, RAFRAICHIR_MS);
    return () => clearInterval(minuteur);
  }, [ouvert, reload]);

  async function agir(action, succes) {
    setOccupe(true);
    try {
      await action();
      if (succes) toast.success(succes);
      reload();
      return true;
    } catch (err) {
      toast.error(getErrorMessage(err));
      return false;
    } finally {
      setOccupe(false);
    }
  }

  function fermerDialogue() {
    setAReinitialiser(null);
    setImages([]);
  }

  async function reinitialiser(paire) {
    if (await agir(() => reinitialiserImages(id, aReinitialiser.id, paire), 'Images réinitialisées.')) fermerDialogue();
  }

  const retour = user?.role === 'professeur' ? `/mes-classes/${id}` : `/admin/classes/${id}`;

  return (
    <div style={{ display: 'grid', gap: ADMIN_SPACING.lg }}>
      <p style={{ margin: 0 }}><LinkButton to={retour} size="sm">Fichiers de la classe</LinkButton></p>
      {etat.loading && !data && <LoadingBlock message="Chargement…" lignes={4} />}
      {etat.error && !data && <ErrorBlock message={etat.error} onRetry={reload} />}

      {data && (
        <>
          <Section title="Dépôt des enfants">
            {data.code ? (
              <div style={{ textAlign: 'center' }}>
                <p style={{ fontSize: 20 }}>Va sur <strong>{window.location.host}/casier</strong> et tape ce code</p>
                <p style={{ fontSize: 'clamp(44px, 12vw, 96px)', fontWeight: 800, letterSpacing: 8, margin: 0 }}>{data.code}</p>
                <p role="status">
                  <strong>{data.nb_deposants} enfant{data.nb_deposants > 1 ? 's' : ''} sur {data.enfants.length}</strong> ont déposé · Fermeture à {data.seance?.heure_fin}
                </p>
                <div style={{ display: 'flex', gap: ADMIN_SPACING.md, justifyContent: 'center', flexWrap: 'wrap' }}>
                  <AdminButton variant="danger" onClick={() => agir(() => fermerDepot(id), 'Dépôt fermé.')} loading={occupe}>Fermer le dépôt</AdminButton>
                  <AdminButton variant="secondary" onClick={() => agir(() => ouvrirDepot(id), 'Nouveau code.')} disabled={occupe}>Nouveau code</AdminButton>
                </div>
              </div>
            ) : data.seance ? (
              <AdminButton onClick={() => agir(() => ouvrirDepot(id))} loading={occupe}>Ouvrir le dépôt (séance {data.seance.seance_numero}, jusqu'à {data.seance.heure_fin})</AdminButton>
            ) : (
              <Banner tone="info">Le dépôt ne s'ouvre que pendant une séance.</Banner>
            )}
          </Section>

          <Section title="Enfants de la classe" subtitle="Prénom ou pseudo, sans nom de famille">
            {data.enfants.length === 0 && <p>Aucun enfant dans la liste. Ajoutez-les, ou ouvrez le dépôt : ils écriront leur prénom.</p>}
            <ul style={{ listStyle: 'none', margin: 0, padding: 0 }}>
              {data.enfants.map((e) => (
                <li key={e.id} style={ligne}>
                  <span>
                    <span aria-hidden="true">{e.avatar}</span> <strong>{e.prenom}</strong>{' '}
                    <span style={{ fontSize: 12, color: ADMIN_COLORS.textSecondary }}>
                      {e.bloque ? '· bloqué après 3 erreurs' : e.images_choisies ? '· images choisies' : '· choisira ses images'}
                    </span>
                  </span>
                  <span style={{ display: 'flex', gap: ADMIN_SPACING.sm }}>
                    <AdminButton size="sm" variant={e.bloque ? 'primary' : 'secondary'} onClick={() => setAReinitialiser(e)} aria-label={`Réinitialiser les images de ${e.prenom}`}>Réinitialiser les images</AdminButton>
                    <AdminButton size="sm" variant="secondary" onClick={() => setARetirer(e)} aria-label={`Retirer ${e.prenom}`}>Retirer</AdminButton>
                  </span>
                </li>
              ))}
            </ul>
            <form
              style={{ marginTop: ADMIN_SPACING.lg, display: 'grid', gap: ADMIN_SPACING.sm }}
              onSubmit={async (ev) => {
                ev.preventDefault();
                if (await agir(() => ajouterEnfants(id, liste.split(/[\n,;]/)), 'Liste mise à jour.')) setListe('');
              }}
            >
              <label htmlFor="enfants-ajout" style={{ fontSize: 12, fontWeight: 600 }}>Ajouter des prénoms (un par ligne)</label>
              <textarea id="enfants-ajout" rows={3} value={liste} onChange={(ev) => setListe(ev.target.value)} />
              <div><AdminButton type="submit" size="sm" loading={occupe} disabled={!liste.trim()}>Ajouter</AdminButton></div>
            </form>
          </Section>
        </>
      )}

      <AdminModal
        isOpen={Boolean(aReinitialiser)}
        title={`Images secrètes de ${aReinitialiser?.prenom || ''}`}
        onClose={fermerDialogue}
        footer={
          <>
            <AdminButton variant="secondary" onClick={() => reinitialiser()} disabled={occupe}>Laisser choisir à la prochaine visite</AdminButton>
            <AdminButton onClick={() => reinitialiser(images)} loading={occupe} disabled={images.length !== 2}>Enregistrer ces 2 images</AdminButton>
          </>
        }
      >
        <p style={{ marginTop: 0 }}>Choisissez 2 images avec l'enfant, ou laissez-le les choisir à sa prochaine visite. Le blocage est levé dans les deux cas.</p>
        <div role="group" aria-label="Images secrètes" style={{ display: 'grid', gridTemplateColumns: 'repeat(4, 1fr)', gap: ADMIN_SPACING.sm }}>
          {Object.entries(data?.images || {}).map(([cle, emoji]) => (
            <button
              key={cle}
              type="button"
              aria-label={nomImage(cle)}
              aria-pressed={images.includes(cle)}
              onClick={() => setImages((prev) => (prev.includes(cle) ? prev.filter((c) => c !== cle) : [...prev, cle].slice(-2)))}
              style={{ fontSize: 30, minHeight: 56, border: images.includes(cle) ? `3px solid ${ADMIN_COLORS.primary || '#2563eb'}` : `1px solid ${ADMIN_COLORS.border}`, borderRadius: 8, background: ADMIN_COLORS.cardBg }}
            >
              {emoji}
            </button>
          ))}
        </div>
      </AdminModal>

      <AdminModal
        isOpen={Boolean(aRetirer)}
        title={`Retirer ${aRetirer?.prenom || ''} de la liste ?`}
        size="sm"
        onClose={() => setARetirer(null)}
        footer={
          <>
            <AdminButton variant="secondary" onClick={() => setARetirer(null)}>Annuler</AdminButton>
            <AdminButton variant="danger" loading={occupe} onClick={async () => { if (await agir(() => retirerEnfant(id, aRetirer.id), 'Enfant retiré de la liste.')) setARetirer(null); }}>Retirer de la liste</AdminButton>
          </>
        }
      >
        <p style={{ margin: 0 }}>Ses fichiers restent dans la classe.</p>
      </AdminModal>
    </div>
  );
}
