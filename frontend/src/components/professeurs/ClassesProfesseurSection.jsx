import { useState } from 'react';
import AdminButton from '../AdminButton';
import { Table, Th, Td, Tr } from '../ui/Table';
import StatutBadge from '../ui/StatutBadge';
import { Section } from '../ui/Card';
import { EmptyBlock, ErrorBlock, LoadingBlock } from '../ui/DataStates';
import LinkButton from '../ui/LinkButton';
import AssignerProfesseurModal from './AssignerProfesseurModal';
import TerminerAssignationModal from './TerminerAssignationModal';
import { useAssignationsProfesseur } from '../../hooks/useProfesseursClasses';
import { useClasses } from '../../hooks/useClasses';
import { useToast } from '../../hooks/useToast';
import { ROLES_PROFESSEUR, STATUTS_ASSIGNATION, STATUTS_CLASSE, estClasseArchivee, statutAssignation } from '../../utils/statuts';
import { formatDate, libelleClasse } from '../../utils/dates';
import PeriodeBadge from '../classes/PeriodeBadge';
import { resumePeriodes } from '../../utils/classes';

/**
 * Section « Classes » de la fiche professeur (mock-up 04) : classes assignées avec co-professeurs, ajout d'une classe
 * avec le même aperçu de propagation que depuis la classe, fin d'assignation. Remplace l'assignation de cours.
 *
 * @param {object} props
 * @param {{id: number, prenom: string, nom: string}} props.professeur
 */
export default function ClassesProfesseurSection({ professeur }) {
  const toast = useToast();
  const assignations = useAssignationsProfesseur(professeur.id);
  const classes = useClasses({ statut: 'active' });
  const [ajout, setAjout] = useState(false);
  const [fin, setFin] = useState(null);
  const [historique, setHistorique] = useState(false);
  const nom = `${professeur.prenom} ${professeur.nom}`.trim();

  const dejaActives = new Set((assignations.data || []).filter((a) => a.actif).map((a) => a.classe_id));
  const options = (classes.data || [])
    .filter((c) => !dejaActives.has(c.id))
    .map((c) => ({ value: String(c.id), label: `${libelleClasse(c)} (${c.annee_scolaire?.libelle}${resumePeriodes(c) ? `, ${resumePeriodes(c)}` : ''})` }));

  // CLS-09 : classes en cours par défaut ; assignations terminées et classes archivées sur demande.
  const toutes = assignations.data || [];
  const enCours = toutes.filter((a) => a.actif && !estClasseArchivee(a.classe?.statut));
  const nbHistorique = toutes.length - enCours.length;
  const affichees = historique ? toutes : enCours;

  function termine(message) {
    toast.success(message);
    assignations.reload();
  }

  return (
    <Section
      title="Classes"
      subtitle="Les classes où ce professeur enseigne : il est assigné à leurs sessions à venir"
      bodyPadding={false}
      actions={
        <AdminButton size="sm" onClick={() => setAjout(true)} disabled={classes.loading}>
          ＋ Ajouter une classe
        </AdminButton>
      }
    >
      {assignations.loading && <LoadingBlock message="Chargement des classes…" lignes={2} />}
      {assignations.error && <ErrorBlock message={assignations.error} onRetry={assignations.reload} />}
      {assignations.data?.length === 0 && (
        <EmptyBlock icon="🏫" title="Aucune classe assignée">
          Ajoutez une classe : {nom} la retrouvera dans « Mes classes » avec toutes ses sessions à venir.
        </EmptyBlock>
      )}
      {nbHistorique > 0 && enCours.length === 0 && !historique && (
        <EmptyBlock icon="🏫" title="Aucune classe en cours">
          Les classes terminées ou archivées de {nom} restent dans l'historique.
        </EmptyBlock>
      )}
      {affichees.length > 0 && (
        <Table caption={`Classes de ${nom}`} minWidth="760px" cards>
          <thead>
            <tr>
              <Th>Classe</Th>
              <Th>Périodes</Th>
              <Th>Rôle (indicatif)</Th>
              <Th>Co-professeurs</Th>
              <Th>Depuis</Th>
              <Th>Statut</Th>
              <Th>Actions</Th>
            </tr>
          </thead>
          <tbody>
            {affichees.map((a) => (
              <Tr key={a.id}>
                <Td label="Classe">
                  <strong>{libelleClasse(a.classe)}</strong>
                  <div style={{ fontSize: '13px' }}>{a.nb_sessions_assignees} session{a.nb_sessions_assignees > 1 ? 's' : ''}</div>
                </Td>
                <Td label="Périodes">
                  {(a.classe?.periodes || []).length === 0 ? (
                    '—'
                  ) : (
                    <div style={{ display: 'grid', gap: '4px', fontSize: '13px' }}>
                      {a.classe.periodes.map((p) => (
                        <span key={p.id}>
                          <PeriodeBadge numero={p.numero} /> {p.cours?.titre}
                        </span>
                      ))}
                    </div>
                  )}
                </Td>
                <Td label="Rôle">
                  <StatutBadge table={ROLES_PROFESSEUR} valeur={a.role} />
                </Td>
                <Td label="Co-professeurs">{a.co_professeurs?.length ? a.co_professeurs.map((p) => p.nom).join(', ') : '—'}</Td>
                <Td label="Depuis">
                  {formatDate(a.date_debut)}
                  {a.date_fin ? ` → ${formatDate(a.date_fin)}` : ''}
                </Td>
                <Td label="Statut">
                  <StatutBadge table={STATUTS_ASSIGNATION} valeur={statutAssignation(a.actif)} />
                  {estClasseArchivee(a.classe?.statut) && <StatutBadge table={STATUTS_CLASSE} valeur={a.classe.statut} />}
                </Td>
                <Td label="Actions">
                  <div style={{ display: 'flex', gap: '6px', flexWrap: 'wrap' }}>
                    <LinkButton to={`/admin/classes/${a.classe_id}`} size="sm">
                      Voir la classe
                    </LinkButton>
                    {a.can?.delete && (
                      <AdminButton size="sm" variant="secondary" onClick={() => setFin(a)}>
                        Terminer
                      </AdminButton>
                    )}
                  </div>
                </Td>
              </Tr>
            ))}
          </tbody>
        </Table>
      )}

      {nbHistorique > 0 && (
        <div style={{ padding: '12px 16px' }}>
          <AdminButton size="sm" variant="secondary" onClick={() => setHistorique((h) => !h)} aria-expanded={historique}>
            {historique ? "Masquer l'historique" : `Voir l'historique (${nbHistorique})`}
          </AdminButton>
        </div>
      )}

      {ajout && (
        <AssignerProfesseurModal
          cote="professeur"
          fixeId={professeur.id}
          fixeNom={nom}
          options={options}
          onClose={() => setAjout(false)}
          onDone={(message) => {
            setAjout(false);
            termine(message);
          }}
        />
      )}
      {fin && (
        <TerminerAssignationModal
          ctx={{ cote: 'professeur', classeId: fin.classe_id, professeurId: professeur.id }}
          nomProfesseur={nom}
          nomClasse={libelleClasse(fin.classe)}
          onClose={() => setFin(null)}
          onDone={(message) => {
            setFin(null);
            termine(message);
          }}
        />
      )}
    </Section>
  );
}
