import { useState } from 'react';
import AdminModal from '../AdminModal';
import AdminButton from '../AdminButton';
import { AdminFormField, AdminTextarea } from '../AdminFormField';
import Banner from '../ui/Banner';
import { supprimerSaisieDirection } from '../../hooks/useTimesheets';
import { getErrorMessage } from '../../api/errors';
import { formatDateCourte } from '../../utils/dates';
import { formatHeures } from '../../utils/format';

/** TS-09 : suppression d'une ligne en brouillon par la direction/admin. Motif obligatoire, repris dans l'historique du mois. */
export default function SupprimerSaisieModal({ saisie, onClose, onDone }) {
  const [motif, setMotif] = useState('');
  const [erreur, setErreur] = useState(null);
  const [envoi, setEnvoi] = useState(false);
  const valide = motif.trim().length >= 3 && motif.trim().length <= 1000;

  async function supprimer() {
    setEnvoi(true);
    setErreur(null);
    try {
      await supprimerSaisieDirection(saisie.id, motif.trim());
      onDone('Ligne supprimée. La suppression est tracée dans l’historique du mois.');
    } catch (err) {
      setErreur(getErrorMessage(err, 'Suppression impossible'));
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <AdminModal
      isOpen
      title={`Supprimer la ligne du ${formatDateCourte(saisie.date_prestation)}`}
      size="sm"
      onClose={onClose}
      closeOnBackdrop={false}
      footer={
        <>
          <AdminButton variant="secondary" onClick={onClose}>Annuler</AdminButton>
          <AdminButton variant="danger" onClick={supprimer} disabled={!valide} loading={envoi}>Supprimer la ligne</AdminButton>
        </>
      }
    >
      {erreur && <Banner tone="error" role="alert">{erreur}</Banner>}
      <p style={{ marginTop: 0 }}>
        {formatHeures(saisie.nombre_heures)} ({saisie.type_activite}) seront supprimées du brouillon du professeur. Si la ligne est liée à une séance, celle-ci redevient « à encoder ».
      </p>
      <AdminFormField label="Motif (obligatoire)" htmlFor="suppr-motif">
        <AdminTextarea id="suppr-motif" rows={2} maxLength={1000} value={motif} onChange={(e) => setMotif(e.target.value)} />
      </AdminFormField>
    </AdminModal>
  );
}
