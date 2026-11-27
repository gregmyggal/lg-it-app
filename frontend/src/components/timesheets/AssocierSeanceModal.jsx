import { useState } from 'react';
import AdminModal from '../AdminModal';
import AdminButton from '../AdminButton';
import { AdminFormField, AdminTextarea } from '../AdminFormField';
import Banner from '../ui/Banner';
import { associerSeanceDirection } from '../../hooks/useTimesheets';
import { getErrorMessage } from '../../api/errors';
import { formatDateCourte } from '../../utils/dates';
import { formatHeures } from '../../utils/format';
import { TYPES_ACTIVITE } from '../../utils/statuts';

const MOTIF_DEFAUT = 'Heures libres rattachées à la séance';

function Choix({ name, checked, disabled, onChange, children }) {
  return (
    <label style={{ display: 'flex', gap: 10, alignItems: 'flex-start', padding: '10px 12px', minHeight: 44, border: '1px solid var(--c-border)', borderRadius: 8, marginBottom: 6, opacity: disabled ? 0.5 : 1, cursor: disabled ? 'not-allowed' : 'pointer' }}>
      <input type="radio" name={name} checked={checked} disabled={disabled} onChange={onChange} style={{ marginTop: 3 }} />
      <span style={{ fontSize: 13 }}>{children}</span>
    </label>
  );
}

/**
 * TS-10 : rattacher une ligne d'heures libres à une séance allouée sans heures. Les deux listes se limitent
 * mutuellement (le serveur indique les séances possibles par ligne) ; le serveur reste l'autorité.
 *
 * @param {object} props
 * @param {object} props.etat `encodage_seances` du détail
 * @param {object} props.association `association_seances` du détail
 * @param {number|null} props.seanceId séance présélectionnée
 * @param {number|null} props.timesheetId ligne présélectionnée
 */
export default function AssocierSeanceModal({ professeurId, prenom, annee, mois, etat, association, seanceId, timesheetId, onClose, onDone }) {
  const suggestion = association.suggestions.find((s) => (seanceId && s.course_session_id === seanceId) || (timesheetId && s.timesheet_id === timesheetId));
  const [seance, setSeance] = useState(seanceId ?? suggestion?.course_session_id ?? null);
  const [ligne, setLigne] = useState(timesheetId ?? suggestion?.timesheet_id ?? null);
  const [heures, setHeures] = useState('conserver');
  const [motif, setMotif] = useState(MOTIF_DEFAUT);
  const [message, setMessage] = useState(null);
  const [envoi, setEnvoi] = useState(false);

  const l = association.lignes_libres.find((x) => x.id === ligne);
  const s = etat.seances.find((x) => x.id === seance);
  const ligneOk = (x) => !s || x.seances_possibles.includes(s.id);
  const seanceOk = (x) => !l || l.seances_possibles.includes(x.id);
  const choixHeures = l && s && l.statut_validation === 'brouillon' && Number(l.nombre_heures) !== Number(s.duree_par_defaut);
  const valide = l && s && ligneOk(l) && seanceOk(s) && motif.trim().length >= 3;
  const heuresApres = l && s ? (choixHeures && heures === 'seance' ? s.duree_par_defaut : l.nombre_heures) : null;

  async function soumettre(e) {
    e.preventDefault();
    if (!valide) return;
    setEnvoi(true);
    setMessage(null);
    try {
      await associerSeanceDirection(professeurId, { annee, mois, timesheet_id: l.id, course_session_id: s.id, motif: motif.trim(), heures: choixHeures ? heures : 'conserver' });
      onDone(`Séance rattachée aux heures libres de ${prenom}.`);
    } catch (err) {
      setMessage(getErrorMessage(err));
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <AdminModal
      isOpen
      title={`Associer une séance à des heures libres — ${prenom}`}
      onClose={onClose}
      closeOnBackdrop={false}
      footer={
        <>
          <AdminButton variant="secondary" onClick={onClose}>Annuler</AdminButton>
          <AdminButton type="submit" form="form-associer-seance" disabled={!valide || envoi} loading={envoi}>Associer</AdminButton>
        </>
      }
    >
      <form id="form-associer-seance" onSubmit={soumettre} noValidate>
        {message && <Banner tone="error" role="alert">{message}</Banner>}
        <p style={{ marginTop: 0, fontSize: 13 }}>La ligne d'heures libres devient une saisie de la séance : sa date et son cours sont alignés sur la séance, son type devient « Animation ». Aucune ligne n'est créée.</p>

        <fieldset style={{ border: 0, padding: 0, margin: '0 0 12px' }}>
          <legend style={{ fontWeight: 600, fontSize: 13, marginBottom: 6 }}>Séance sans heures</legend>
          {etat.seances.length === 0 && <p style={{ fontSize: 13 }}>Aucune séance sans heures.</p>}
          {etat.seances.map((x) => (
            <Choix key={x.id} name="seance" checked={seance === x.id} disabled={!x.encodable || !seanceOk(x)} onChange={() => setSeance(x.id)}>
              {formatDateCourte(x.date)} · {x.heure_debut}–{x.heure_fin} — {x.libelle_complet} <span style={{ color: 'var(--c-text-2)' }}>({formatHeures(x.duree_par_defaut)})</span>
            </Choix>
          ))}
        </fieldset>

        <fieldset style={{ border: 0, padding: 0, margin: '0 0 12px' }}>
          <legend style={{ fontWeight: 600, fontSize: 13, marginBottom: 6 }}>Heures libres du professeur</legend>
          {association.lignes_libres.length === 0 && <p style={{ fontSize: 13 }}>Aucune heure libre à rattacher.</p>}
          {association.lignes_libres.map((x) => (
            <Choix key={x.id} name="ligne" checked={ligne === x.id} disabled={!ligneOk(x)} onChange={() => setLigne(x.id)}>
              {formatDateCourte(x.date_prestation)} · {formatHeures(x.nombre_heures)} · {TYPES_ACTIVITE[x.type_activite]?.label || x.type_activite}
              {x.statut_validation === 'soumis' && ' · soumise'}
              {x.statut_validation === 'confirme' && ' · confirmée (signature conservée)'}
              {x.commentaire && <span style={{ display: 'block', color: 'var(--c-text-2)' }}>« {x.commentaire} »</span>}
              {suggestion?.timesheet_id === x.id && suggestion.course_session_id === seance && <span style={{ marginLeft: 6 }}>✓ suggestion</span>}
            </Choix>
          ))}
          {s && association.lignes_libres.some((x) => !ligneOk(x)) && (
            <p style={{ fontSize: 12, color: 'var(--c-text-2)' }}>Les lignes grisées ne peuvent pas être rattachées à cette séance (mois soumis ou confirmé : heures identiques à celles de la séance requises, et même date pour une ligne confirmée ; sinon remettez le mois en brouillon).</p>
          )}
        </fieldset>

        {l && s && (
          <div aria-live="polite" style={{ fontSize: 13, marginBottom: 12 }}>
            <strong>Aperçu</strong>
            <ul style={{ margin: '4px 0 0', paddingLeft: 18 }}>
              <li>Séance : Heures libres → <strong>{s.libelle_complet}</strong></li>
              {l.statut_validation === 'confirme' ? (
                <li>Lien pur : date, type, heures et montant inchangés. <strong>La signature est conservée.</strong></li>
              ) : (
                <>
                  <li>Date : <s>{formatDateCourte(l.date_prestation)}</s> → <strong>{formatDateCourte(s.date)}</strong></li>
                  <li>Type : {TYPES_ACTIVITE[l.type_activite]?.label || l.type_activite} → <strong>Animation</strong></li>
                  <li>Heures : {formatHeures(l.nombre_heures)} → <strong>{formatHeures(heuresApres)}</strong></li>
                </>
              )}
            </ul>
          </div>
        )}

        {choixHeures && (
          <fieldset style={{ border: 0, padding: 0, margin: '0 0 12px' }}>
            <legend style={{ fontWeight: 600, fontSize: 13, marginBottom: 6 }}>Heures</legend>
            <Choix name="heures" checked={heures === 'conserver'} onChange={() => setHeures('conserver')}>Conserver les heures du professeur ({formatHeures(l.nombre_heures)})</Choix>
            <Choix name="heures" checked={heures === 'seance'} onChange={() => setHeures('seance')}>Utiliser les heures de la séance ({formatHeures(s.duree_par_defaut)})</Choix>
          </fieldset>
        )}

        <AdminFormField label="Motif (obligatoire)" htmlFor="assoc-motif" required description={`${motif.length}/500`}>
          <AdminTextarea id="assoc-motif" rows={2} maxLength={500} value={motif} onChange={(e) => setMotif(e.target.value)} />
        </AdminFormField>
      </form>
    </AdminModal>
  );
}
