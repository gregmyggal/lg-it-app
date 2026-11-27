import { useMemo, useState } from 'react';
import AdminButton from '../AdminButton';
import AdminModal from '../AdminModal';
import { AdminCheckbox, AdminFormField, AdminTextarea } from '../AdminFormField';
import Banner from '../ui/Banner';
import StatutBadge from '../ui/StatutBadge';
import { Table, Th, Td, Tr } from '../ui/Table';
import HeuresStepper from './HeuresStepper';
import { encoderSeancesDirection } from '../../hooks/useTimesheets';
import { getErrorMessage } from '../../api/errors';
import { formatDateCourte } from '../../utils/dates';
import { formatHeures } from '../../utils/format';

const MOTIF_DEFAUT = 'Séance non encodée par le professeur';
const MAX_MOTIF = 500;
const heuresValides = (h) => Number(h) >= 0.5 && Number(h) <= 24 && (Number(h) * 4) % 1 === 0;

const pluriel = (n, mot) => `${n} ${mot}${n > 1 ? 's' : ''}`;

/** Modale « Encoder pour {prénom} » : durée modifiable par séance, motif commun obligatoire (recopié sur chaque ligne). */
function EncoderPourModal({ professeurId, prenom, annee, mois, seances, onClose, onDone }) {
  const [heures, setHeures] = useState(() => Object.fromEntries(seances.map((s) => [s.id, String(s.duree_par_defaut)])));
  const [motif, setMotif] = useState(MOTIF_DEFAUT);
  const [message, setMessage] = useState(null);
  const [envoi, setEnvoi] = useState(false);

  const valide = seances.every((s) => heuresValides(heures[s.id])) && motif.trim().length >= 3 && motif.length <= MAX_MOTIF;
  const total = seances.reduce((t, s) => t + (heuresValides(heures[s.id]) ? Number(heures[s.id]) : 0), 0);

  async function soumettre(e) {
    e.preventDefault();
    if (!valide) return;
    setEnvoi(true);
    setMessage(null);
    try {
      const res = await encoderSeancesDirection(professeurId, {
        annee,
        mois,
        motif: motif.trim(),
        seances: seances.map((s) => ({ course_session_id: s.id, nombre_heures: Number(heures[s.id]) })),
      });
      const ecartees = res.rejetees.length > 0 ? ` ${pluriel(res.rejetees.length, 'séance')} non encodée${res.rejetees.length > 1 ? 's' : ''} (déjà encodée${res.rejetees.length > 1 ? 's' : ''} ou modifiée${res.rejetees.length > 1 ? 's' : ''} entre-temps).` : '';
      onDone(`${pluriel(res.lignes.length, 'séance')} encodée${res.lignes.length > 1 ? 's' : ''} pour ${prenom}, qui a été prévenu(e).${ecartees}`);
    } catch (err) {
      setMessage(getErrorMessage(err));
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <AdminModal
      isOpen
      title={`Encoder pour ${prenom}`}
      onClose={onClose}
      closeOnBackdrop={false}
      footer={
        <>
          <AdminButton variant="secondary" onClick={onClose}>Annuler</AdminButton>
          <AdminButton type="submit" form="form-encoder-seances" disabled={!valide || envoi} loading={envoi}>
            Encoder {pluriel(seances.length, 'séance')} ({formatHeures(total)})
          </AdminButton>
        </>
      }
    >
      <form id="form-encoder-seances" onSubmit={soumettre} noValidate>
        {message && <Banner tone="error" role="alert">{message}</Banner>}
        <p style={{ marginTop: 0, fontSize: 13 }}>
          Les heures sont créées en brouillon au nom de {prenom}, avec le badge « Ajoutée par la direction » et votre motif. {prenom} peut les modifier avant de soumettre son mois.
        </p>
        {seances.map((s) => (
          <fieldset key={s.id} style={{ border: '1px solid var(--c-border)', borderRadius: 8, padding: 12, margin: '0 0 10px' }}>
            <legend style={{ fontSize: 13, fontWeight: 600 }}>{formatDateCourte(s.date)} · {s.heure_debut}–{s.heure_fin}</legend>
            <div style={{ fontSize: 13, marginBottom: 6 }}>
              {s.libelle_complet} {s.est_a_venir && <StatutBadge label="À venir" tone="info" />}
            </div>
            {s.est_a_venir && <p style={{ fontSize: 12, margin: '0 0 6px', color: 'var(--tone-warning-fg)' }}>Cette séance n'a pas encore eu lieu.</p>}
            <AdminFormField
              label="Heures"
              htmlFor={`enc-h-${s.id}`}
              required
              description={`Durée par défaut : ${formatHeures(s.duree_par_defaut)}.`}
              error={heures[s.id] !== '' && !heuresValides(heures[s.id]) ? 'Entre 0,5 et 24 h, par pas de 15 min.' : undefined}
            >
              <HeuresStepper id={`enc-h-${s.id}`} aria-label={`Heures du ${formatDateCourte(s.date)}`} value={heures[s.id]} onChange={(v) => setHeures((h) => ({ ...h, [s.id]: v }))} />
            </AdminFormField>
          </fieldset>
        ))}
        <AdminFormField label="Motif (obligatoire, visible par le professeur)" htmlFor="enc-motif" required description={`${motif.length}/${MAX_MOTIF}`}>
          <AdminTextarea id="enc-motif" rows={2} maxLength={MAX_MOTIF} value={motif} onChange={(e) => setMotif(e.target.value)} />
        </AdminFormField>
      </form>
    </AdminModal>
  );
}

/**
 * TS-08 : séances allouées au professeur sans aucune heure encodée, passées ou à venir (mois courant). La direction
 * ou l'admin les encode à sa place. Le serveur reste l'autorité (mois non soumis, séance allouée, doublon).
 *
 * @param {object} props
 * @param {object} props.etat `encodage_seances` du détail du mois
 * @param {object} [props.association] `association_seances` du détail (TS-10)
 * @param {(seanceId: number) => void} [props.onAssocier] ouvre la modale d'association (séance → ligne libre)
 * @param {(message: string) => void} props.onDone
 */
export default function SeancesAEncoder({ professeurId, prenom, annee, mois, etat, association, onAssocier, onDone }) {
  const encodables = useMemo(() => (etat?.seances || []).filter((s) => s.encodable), [etat]);
  const [selection, setSelection] = useState(null); // null = toutes les séances encodables
  const [modal, setModal] = useState(null); // null = fermé, sinon liste des séances à encoder

  if (!etat) return null;
  const { seances, remplacees, annulees_masquees: annulees, possible } = etat;

  if (seances.length === 0) {
    return (
      <section id="seances-sans-heures" aria-label="Séances sans heures" style={{ fontSize: 13, color: 'var(--c-text-2)', margin: '0 0 12px' }}>
        Toutes les séances allouées à {prenom} ont des heures.
        {annulees > 0 && ` ${pluriel(annulees, 'séance')} annulée${annulees > 1 ? 's' : ''} masquée${annulees > 1 ? 's' : ''}.`}
        {remplacees.length > 0 && ` ${pluriel(remplacees.length, 'séance')} remplacée${remplacees.length > 1 ? 's' : ''}.`}
      </section>
    );
  }

  const choisies = selection ?? new Set(encodables.map((s) => s.id));
  const lesChoisies = encodables.filter((s) => choisies.has(s.id));
  const bascule = (id) => {
    const suivante = new Set(choisies);
    if (suivante.has(id)) suivante.delete(id); else suivante.add(id);
    setSelection(suivante);
  };
  // TS-10 : séances pour lesquelles au moins une ligne libre peut être rattachée, et suggestions (même date ou proche).
  const associables = new Set((association?.lignes_libres || []).flatMap((l) => l.seances_possibles));
  const suggerees = new Map((association?.suggestions || []).map((x) => [x.course_session_id, (association.lignes_libres || []).find((l) => l.id === x.timesheet_id)]));
  const toutes = encodables.length > 0 && lesChoisies.length === encodables.length;

  return (
    <section id="seances-sans-heures" aria-label="Séances sans heures" style={{ margin: '0 0 16px' }}>
      <h3 style={{ margin: '0 0 8px' }}>Séances sans heures ({seances.length})</h3>
      {possible ? (
        <Banner tone="warning">
          {pluriel(seances.length, 'séance')} allouée{seances.length > 1 ? 's' : ''} à {prenom} n'{seances.length > 1 ? 'ont' : 'a'} aucune heure encodée. Vous pouvez les encoder à sa place.
        </Banner>
      ) : (
        <Banner tone="info">Mois soumis : remettez-le en brouillon pour encoder des séances à la place du professeur. Vous pouvez tout de même rattacher des heures libres soumises de type animation dont les heures sont identiques à celles de la séance.</Banner>
      )}
      <Table caption="Séances sans heures" minWidth="560px" cards>
        <thead>
          <tr>
            <Th>{possible && <AdminCheckbox aria-label="Tout sélectionner" checked={toutes} disabled={encodables.length === 0} onChange={() => setSelection(toutes ? new Set() : new Set(encodables.map((s) => s.id)))} />}</Th>
            <Th>Date</Th><Th>Séance</Th><Th>Durée proposée</Th><Th srOnly>Actions</Th>
          </tr>
        </thead>
        <tbody>
          {seances.map((s) => (
            <Tr key={s.id}>
              <Td label="Sélection">
                {possible && s.encodable && <AdminCheckbox aria-label={`Sélectionner la séance du ${formatDateCourte(s.date)}`} checked={choisies.has(s.id)} onChange={() => bascule(s.id)} />}
              </Td>
              <Td label="Date">{formatDateCourte(s.date)} · {s.heure_debut}–{s.heure_fin} {s.est_a_venir && <StatutBadge label="À venir" tone="info" />}</Td>
              <Td label="Séance">
                {s.libelle_complet}
                {suggerees.get(s.id) && (
                  <span style={{ display: 'block', fontSize: 12 }}>
                    <StatutBadge label={`Heures libres probables : ${formatHeures(suggerees.get(s.id).nombre_heures)} le ${formatDateCourte(suggerees.get(s.id).date_prestation)}`} tone="info" />
                  </span>
                )}
              </Td>
              <Td label="Durée proposée">{formatHeures(s.duree_par_defaut)}</Td>
              <Td label="Actions">
                <span style={{ display: 'inline-flex', flexWrap: 'wrap', gap: 6 }}>
                  {possible && s.encodable && <AdminButton variant="secondary" size="sm" onClick={() => setModal([s])}>Encoder</AdminButton>}
                  {onAssocier && associables.has(s.id) && <AdminButton variant="secondary" size="sm" onClick={() => onAssocier(s.id)}>Associer</AdminButton>}
                </span>
                {possible && !s.encodable && <span style={{ fontSize: 12 }}>Après la fin du mois en cours</span>}
              </Td>
            </Tr>
          ))}
        </tbody>
      </Table>
      {possible && (
        <div style={{ marginTop: 8 }}>
          <AdminButton disabled={lesChoisies.length === 0} onClick={() => setModal(lesChoisies)}>
            Encoder pour {prenom}… ({lesChoisies.length})
          </AdminButton>
        </div>
      )}
      {(annulees > 0 || remplacees.length > 0) && (
        <p style={{ fontSize: 12, color: 'var(--c-text-2)', marginBottom: 0 }}>
          {annulees > 0 && `${pluriel(annulees, 'séance')} annulée${annulees > 1 ? 's' : ''} masquée${annulees > 1 ? 's' : ''}. `}
          {remplacees.map((r) => `${formatDateCourte(r.date)} remplacée${r.remplace_par ? ` par ${r.remplace_par.nom}` : ''}.`).join(' ')}
        </p>
      )}
      {modal && (
        <EncoderPourModal
          professeurId={professeurId}
          prenom={prenom}
          annee={annee}
          mois={mois}
          seances={modal}
          onClose={() => setModal(null)}
          onDone={(message) => { setModal(null); setSelection(null); onDone(message); }}
        />
      )}
    </section>
  );
}
