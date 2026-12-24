import { useState } from 'react';
import AdminButton from '../AdminButton';
import AdminModal from '../AdminModal';
import { ADMIN_SPACING } from '../../styles/AdminDesignSystem';

/**
 * DEP-04 — Confirme le choix « Qui est-ce ? » d'un fichier déposé par un enfant hors liste :
 * rattacher (enfant de la liste ou ajouté), ou vérifier sans rattacher (visiteur).
 * Un choix fait par erreur ne change rien tant qu'il n'est pas confirmé.
 */
export default function RattacherModal({ demande, onClose, onRattacher, onVisiteur }) {
  const { fichier, enfant, prenom, autres } = demande;
  const [avecAutres, setAvecAutres] = useState(true);
  const [enCours, setEnCours] = useState(false);
  const visiteur = demande.type === 'visiteur';

  async function confirmer() {
    setEnCours(true);
    const aussi = avecAutres ? autres.map((f) => f.id) : [];
    const ok = visiteur
      ? await onVisiteur(fichier)
      : await onRattacher(fichier, { ...(enfant ? { enfant_id: enfant.id } : { nouveau_prenom: prenom }), aussi });
    setEnCours(false);
    if (ok) onClose();
  }

  return (
    <AdminModal
      isOpen
      title={visiteur ? 'Vérifier sans rattacher ?' : `Ce travail est celui de ${enfant ? enfant.prenom : prenom} ?`}
      size="sm"
      onClose={onClose}
      footer={
        <>
          <AdminButton variant="secondary" onClick={onClose}>Annuler</AdminButton>
          <AdminButton loading={enCours} onClick={confirmer}>
            {visiteur ? 'Vérifier sans rattacher' : fichier.valide ? 'Rattacher' : 'Rattacher et vérifier'}
          </AdminButton>
        </>
      }
    >
      <p style={{ marginTop: 0, overflowWrap: 'anywhere' }}>
        <strong>{fichier.nom}</strong>
      </p>
      <p>{visiteur ? "Vous pourrez l'envoyer au parent, mais il ne sera dans aucun casier." : 'Il apparaîtra dans son casier.'}</p>
      {!visiteur && autres.length > 0 && (
        <label style={{ display: 'flex', gap: ADMIN_SPACING.sm, overflowWrap: 'anywhere' }}>
          <input type="checkbox" checked={avecAutres} onChange={(e) => setAvecAutres(e.target.checked)} />
          <span>
            Aussi {autres.length > 1 ? `les ${autres.length} autres fichiers` : "l'autre fichier"} « {fichier.libelle} » : {autres.map((f) => f.nom).join(', ')}
          </span>
        </label>
      )}
    </AdminModal>
  );
}
