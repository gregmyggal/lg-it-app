import { useMemo, useState } from 'react';
import AdminButton from '../AdminButton';
import StatutBadge from '../ui/StatutBadge';
import Banner from '../ui/Banner';
import { Table, Th, Td, Tr } from '../ui/Table';
import { FilterField, FilterSearch } from '../ui/Filters';
import { LoadingBlock, ErrorBlock, EmptyBlock } from '../ui/DataStates';
import ValiderLotModal from './ValiderLotModal';
import SoumettreGroupeModal from './SoumettreGroupeModal';
import CarteProfesseurMois from './CarteProfesseurMois';
import AdminModal from '../AdminModal';
import { useMediaQuery } from '../../hooks/useMediaQuery';
import EmployeurBadge from '../employeurs/EmployeurBadge';
import DefinirEmployeurModal from '../employeurs/DefinirEmployeurModal';
import { useEmployeurs } from '../../hooks/useEmployeurs';
import { genererPdfLot, useListeSaisies, useSyntheseMois } from '../../hooks/useTimesheets';
import { useToast } from '../../hooks/useToast';
import { STATUTS_MOIS_PROF } from '../../utils/statuts';
import { formatDateHeure } from '../../utils/dates';
import { enregistrerBlob } from '../../utils/telechargement';
import { getErrorData, getErrorMessage } from '../../api/errors';
import { formatEuros, formatHeures } from '../../utils/format';
import { ADMIN_COLORS, ADMIN_SPACING } from '../../styles/AdminDesignSystem';

const dernierJour = (annee, mois) => new Date(annee, mois, 0).getDate();
const OPTIONS_STATUT = Object.entries(STATUTS_MOIS_PROF).map(([value, s]) => ({ value, label: s.label }));

function exporterCsv(lignes, annee, mois) {
  const entete = ['Professeur', 'Employeur', 'Statut', 'Heures animation', 'Heures préparation', 'Total EUR', 'Lignes ajustées'];
  const corps = lignes.map((l) => [l.professeur, l.employeur?.employeur.nom, STATUTS_MOIS_PROF[l.statut_mois]?.label, l.heures_animation, l.heures_preparation, l.total_eur, l.lignes_ajustees]);
  const csv = [entete, ...corps].map((r) => r.map((c) => `"${String(c ?? '').replace(/"/g, '""')}"`).join(';')).join('\n');
  const url = URL.createObjectURL(new Blob([`﻿${csv}`], { type: 'text/csv;charset=utf-8' }));
  const a = document.createElement('a');
  a.href = url;
  a.download = `timesheets-${annee}-${String(mois).padStart(2, '0')}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}

/**
 * Validation du mois (TS-01 T2) : un professeur par ligne, statut du mois calculé par le serveur, totaux et alertes.
 * « Valider le mois » valide le mois entier (saisies soumises, avec lissage) des professeurs cochés : jamais de
 * validation partielle (TS-04). Le serveur reste l'autorité (droits, statuts, atomicité).
 *
 * @param {object} props
 * @param {string} props.mois `YYYY-MM`
 * @param {(mois: string) => void} props.onMoisChange
 * @param {(professeurId: number) => void} props.onOuvrir ouvre le détail des saisies du professeur
 * @param {() => void} [props.onChange] rechargement des autres vues après validation
 */
export default function SyntheseValidationMois({ mois, onMoisChange, onOuvrir, onChange }) {
  const toast = useToast();
  const [annee, moisNum] = mois.split('-').map(Number);
  const synthese = useSyntheseMois(annee, moisNum);
  const saisies = useListeSaisies({ date_from: `${mois}-01`, date_to: `${mois}-${String(dernierJour(annee, moisNum)).padStart(2, '0')}` });
  const [recherche, setRecherche] = useState('');
  const [statut, setStatut] = useState('');
  const [aEncoder, setAEncoder] = useState(false); // TS-08 : uniquement les professeurs avec des séances à encoder
  const [employeurFiltre, setEmployeurFiltre] = useState('');
  const employeurs = useEmployeurs();
  const [definition, setDefinition] = useState(null); // null = fermé, sinon 'choisir' | 'reprendre'
  const [recap, setRecap] = useState(null);
  const [selection, setSelection] = useState(new Set());
  const [lot, setLot] = useState(false);
  const [groupe, setGroupe] = useState(false);
  const [pdfEnCours, setPdfEnCours] = useState(false);
  const [bloquants, setBloquants] = useState(null);
  const mobile = useMediaQuery('(max-width: 860px)');
  const [modeSelection, setModeSelection] = useState(false);
  const [actionsOuvertes, setActionsOuvertes] = useState(false);

  const lignes = useMemo(() => (synthese.data?.professeurs || []).filter((l) => (
    (!statut || l.statut_mois === statut)
    && (!aEncoder || l.seances_a_encoder > 0)
    && (!recherche || l.professeur.toLowerCase().includes(recherche.toLowerCase()))
  )), [synthese.data, statut, aEncoder, recherche]);

  const ciblesEmployeur = lignes.filter((l) => selection.has(l.professeur_id) && l.employeur)
    .map((l) => ({ professeur_id: l.professeur_id, professeur: l.professeur, vue: l.employeur }));

  function apresEmployeur({ message, ignores }) {
    setDefinition(null);
    setSelection(new Set());
    setRecap(ignores.length ? ignores : null);
    toast.success(message);
    synthese.reload();
    onChange?.();
  }

  const saisiesChoisies = (saisies.data || []).filter((t) => selection.has(t.professeur_id) && t.statut_validation === 'soumis' && t.can?.validate);

  const choisis = lignes.filter((l) => selection.has(l.professeur_id));
  // TS-05 T2 : estimation d'après la synthèse (brouillon non soumis) ; le serveur décide dans la modale.
  const enBrouillon = (l) => l.alertes?.some((a) => a.code === 'brouillon_non_soumis');
  const forcables = choisis.filter(enBrouillon);
  const pdfPossible = choisis.length > 0 && choisis.every((l) => l.statut_mois === 'pret_pdf');

  async function genererLot() {
    setPdfEnCours(true);
    setBloquants(null);
    try {
      const zip = await genererPdfLot(choisis.map((l) => l.professeur_id), annee, moisNum);
      enregistrerBlob(zip, `fiches-defraiement-${mois}.zip`);
      toast.success(`${choisis.length} fiche(s) générée(s).`);
      setSelection(new Set());
      synthese.reload();
      onChange?.();
    } catch (err) {
      const liste = getErrorData(err)?.bloquants;
      if (liste) setBloquants(liste);
      else toast.error(getErrorMessage(err, 'Génération impossible'));
    } finally {
      setPdfEnCours(false);
    }
  }

  function basculer(id) {
    setSelection((prev) => {
      const n = new Set(prev);
      if (n.has(id)) n.delete(id);
      else n.add(id);
      return n;
    });
  }

  function quitterSelection() {
    setModeSelection(false);
    setSelection(new Set());
  }

  function appuiLong(id) {
    setModeSelection(true);
    setSelection((prev) => new Set(prev).add(id));
  }

  function toutValider() {
    const validables = new Set((saisies.data || []).filter((t) => t.statut_validation === 'soumis' && t.can?.validate).map((t) => t.professeur_id));
    setModeSelection(true);
    setSelection(new Set(lignes.filter((l) => validables.has(l.professeur_id)).map((l) => l.professeur_id)));
  }

  function toutBrouillon() {
    setModeSelection(true);
    setSelection(new Set(lignes.filter(enBrouillon).map((l) => l.professeur_id)));
  }

  function apresSoumissionGroupe(resultats) {
    setGroupe(false);
    // Les professeurs ignorés restent cochés : on peut réessayer ou agir autrement.
    setSelection(new Set(resultats.filter((r) => r.statut === 'ignore').map((r) => r.professeur_id)));
    toast.success(`${resultats.filter((r) => r.statut === 'soumis').length} mois soumis.`);
    synthese.reload();
    saisies.reload();
    onChange?.();
  }

  function decaler(delta) {
    const d = new Date(annee, moisNum - 1 + delta, 1);
    onMoisChange(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`);
    setSelection(new Set());
  }

  function apresValidation(message) {
    setLot(false);
    setSelection(new Set());
    setModeSelection(false);
    toast.success(message);
    synthese.reload();
    saisies.reload();
    onChange?.();
  }

  const kpis = synthese.data?.kpis;
  const libelleMois = new Date(annee, moisNum - 1, 1).toLocaleDateString('fr-BE', { month: 'long', year: 'numeric' });

  return (
    <>
      <div style={{ display: 'flex', alignItems: 'center', gap: ADMIN_SPACING.md, marginBottom: ADMIN_SPACING.lg }}>
        <AdminButton variant="secondary" size="sm" onClick={() => decaler(-1)} aria-label="Mois précédent">‹</AdminButton>
        <strong style={{ textTransform: 'capitalize', minWidth: 140, textAlign: 'center' }} aria-live="polite">{libelleMois}</strong>
        <AdminButton variant="secondary" size="sm" onClick={() => decaler(1)} aria-label="Mois suivant">›</AdminButton>
      </div>

      {synthese.loading && <LoadingBlock message="Chargement de la synthèse…" />}
      {synthese.error && <ErrorBlock message={synthese.error} onRetry={synthese.reload} />}

      {kpis && (
        <>
          {!mobile && (
          <div className="kpi-grid" style={{ marginBottom: ADMIN_SPACING.lg }}>
            {[['Profs ayant soumis', kpis.soumis], ['À valider', kpis.a_valider], ['Attente professeur', kpis.attente_prof], ['Contestés', kpis.conteste], ['Prêts PDF', kpis.pret_pdf], ['Générés', kpis.generes]].map(([titre, v]) => (
              <div key={titre} style={{ border: `1px solid ${ADMIN_COLORS.border}`, borderRadius: 8, padding: 10, background: 'var(--c-card)' }}>
                <div style={{ fontSize: 22, fontWeight: 700 }}>{v}</div>
                <div style={{ fontSize: 12, color: 'var(--c-text-2)' }}>{titre}</div>
              </div>
            ))}
          </div>
          )}

          {!mobile && (
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: ADMIN_SPACING.md, alignItems: 'flex-end', marginBottom: ADMIN_SPACING.md }}>
            <FilterSearch id="synthese-recherche" value={recherche} onChange={setRecherche} placeholder="Nom du professeur" />
            <FilterField label="Statut" value={statut} onChange={setStatut} options={OPTIONS_STATUT} placeholder="Tous les statuts" />
            <FilterField
              label="Séances"
              value={aEncoder ? 'a_encoder' : ''}
              onChange={(v) => setAEncoder(v === 'a_encoder')}
              options={[{ value: 'a_encoder', label: 'Avec séances à encoder' }]}
              placeholder="Toutes"
            />
            <FilterField
              label="Employeur"
              value={employeurFiltre}
              onChange={setEmployeurFiltre}
              options={(employeurs.data || []).map((e) => ({ value: String(e.id), label: e.nom }))}
              placeholder="Tous les employeurs"
            />
            <div className="actions-bar" style={{ marginLeft: 'auto', display: 'flex', flexWrap: 'wrap', gap: ADMIN_SPACING.sm }}>
              <AdminButton variant="secondary" onClick={() => setDefinition('reprendre')} disabled={ciblesEmployeur.length === 0}>Reprendre le mois précédent</AdminButton>
              <AdminButton variant="secondary" onClick={() => setDefinition('choisir')} disabled={ciblesEmployeur.length === 0}>Définir l’employeur…</AdminButton>
              <AdminButton variant="secondary" onClick={() => exporterCsv(lignes, annee, moisNum)} disabled={lignes.length === 0}>Exporter CSV</AdminButton>
              <AdminButton
                variant="secondary"
                onClick={genererLot}
                disabled={!pdfPossible || pdfEnCours}
                title={choisis.length > 0 && !pdfPossible ? 'Tous les professeurs sélectionnés doivent être « Prêt PDF ».' : undefined}
              >
                {pdfEnCours ? 'Génération…' : `Générer les PDF (zip)${pdfPossible ? ` (${choisis.length})` : ''}`}
              </AdminButton>
              <AdminButton variant="secondary" onClick={toutBrouillon} disabled={!lignes.some(enBrouillon)}>Tout ce qui est en brouillon</AdminButton>
              <AdminButton variant="secondary" onClick={() => setGroupe(true)} disabled={forcables.length === 0}>
                Soumettre à leur place ({forcables.length})
              </AdminButton>
              <AdminButton onClick={() => setLot(true)} disabled={saisiesChoisies.length === 0}>
                Valider le mois ({saisiesChoisies.length > 0 ? selection.size : 0})
              </AdminButton>
            </div>
          </div>
          )}

          {mobile && (
            <>
              <div className="pm-outils">
                <FilterSearch id="synthese-recherche-mobile" value={recherche} onChange={setRecherche} placeholder="Nom du professeur" />
              </div>
              <div className="pm-puces" role="group" aria-label="Filtrer par statut">
                <button type="button" className={`pm-puce${statut === '' ? ' pm-puce--on' : ''}`} onClick={() => setStatut('')}>
                  Tous · {synthese.data.professeurs.length}
                </button>
                {synthese.data.professeurs.some((l) => l.seances_a_encoder > 0) && (
                  <button type="button" className={`pm-puce${aEncoder ? ' pm-puce--on' : ''}`} onClick={() => setAEncoder(!aEncoder)}>
                    À encoder · {synthese.data.professeurs.filter((l) => l.seances_a_encoder > 0).length}
                  </button>
                )}
                {OPTIONS_STATUT.map((o) => {
                  const n = synthese.data.professeurs.filter((l) => l.statut_mois === o.value).length;
                  return n > 0 ? (
                    <button key={o.value} type="button" className={`pm-puce${statut === o.value ? ' pm-puce--on' : ''}`} onClick={() => setStatut(statut === o.value ? '' : o.value)}>
                      {o.label} · {n}
                    </button>
                  ) : null;
                })}
              </div>
              <div className="pm-barre">
                <AdminButton variant="secondary" size="sm" onClick={() => (modeSelection ? quitterSelection() : setModeSelection(true))}>
                  {modeSelection ? 'Annuler la sélection' : 'Sélectionner'}
                </AdminButton>
                {modeSelection && (
                  <>
                    <AdminButton variant="secondary" size="sm" onClick={toutValider}>
                      Tout ce qui est à valider
                    </AdminButton>
                    <AdminButton variant="secondary" size="sm" onClick={toutBrouillon}>
                      Tout ce qui est en brouillon
                    </AdminButton>
                  </>
                )}
                <AdminButton variant="secondary" size="sm" onClick={() => setActionsOuvertes(true)}>
                  ⋯ Actions du mois
                </AdminButton>
              </div>
            </>
          )}

          {bloquants && (
            <Banner tone="error" role="alert">
              <strong>Aucun PDF n’a été généré.</strong>
              <ul style={{ margin: '4px 0 0', paddingLeft: 18 }}>
                {bloquants.map((b) => <li key={b.professeur_id}>{b.professeur} : {b.raisons.join(', ')}</li>)}
              </ul>
            </Banner>
          )}
          {recap && (
            <Banner tone="warning">
              <strong>Ignoré(s) :</strong> {recap.map((r) => `${r.professeur} (${r.raison})`).join(' · ')}
            </Banner>
          )}
          {synthese.data.professeurs.length === 0 ? (
            <EmptyBlock icon="📭" title="Aucune timesheet pour ce mois">Aucun professeur n’a encodé ni soumis d’heures sur cette période.</EmptyBlock>
          ) : mobile ? (
            <ul className="pm-liste" aria-label="Professeurs du mois">
              {lignes.map((l) => (
                <CarteProfesseurMois
                  key={l.professeur_id}
                  ligne={l}
                  modeSelection={modeSelection}
                  selectionnee={selection.has(l.professeur_id)}
                  onOuvrir={onOuvrir}
                  onBasculer={basculer}
                  onAppuiLong={appuiLong}
                />
              ))}
            </ul>
          ) : (
            <Table caption="Validation du mois par professeur" minWidth="980px" cards>
              <thead>
                <tr>
                  <Th srOnly>Sélection</Th><Th>Professeur</Th><Th>Employeur</Th><Th>Statut du mois</Th><Th>H. animation</Th><Th xl>H. préparation</Th>
                  <Th>Total</Th><Th>Lignes ajustées</Th><Th>Alertes</Th><Th xl>Dernière action</Th><Th srOnly>Ouvrir</Th>
                </tr>
              </thead>
              <tbody>
                {lignes.map((l) => (
                  <Tr key={l.professeur_id}>
                    <Td label="Sélection">
                      <input
                        type="checkbox"
                        aria-label={`Sélectionner ${l.professeur}`}
                        checked={selection.has(l.professeur_id)}
                        onChange={() => basculer(l.professeur_id)}
                      />
                    </Td>
                    <Td label="Professeur">{l.professeur}</Td>
                    <Td label="Employeur">{l.employeur && <EmployeurBadge employeur={l.employeur.employeur} source={l.employeur.source} verrouille={l.employeur.verrouille} raisonVerrou={l.employeur.raison_verrou} />}</Td>
                    <Td label="Statut du mois"><StatutBadge table={STATUTS_MOIS_PROF} valeur={l.statut_mois} /></Td>
                    <Td label="Heures animation">{l.heures_animation ? formatHeures(l.heures_animation) : '—'}</Td>
                    <Td xl label="Heures préparation">{l.heures_preparation ? formatHeures(l.heures_preparation) : '—'}</Td>
                    <Td label="Total">{l.lignes ? formatEuros(l.total_eur) : '—'}</Td>
                    <Td label="Lignes ajustées">{l.lignes_ajustees || '—'}</Td>
                    <Td label="Alertes">
                      {l.alertes.length === 0 ? '—' : l.alertes.map((a) => (
                        <div key={a.code} style={{ color: 'var(--tone-warning-fg)', fontSize: 12 }}>⚠ {a.libelle}</div>
                      ))}
                    </Td>
                    <Td xl label="Dernière action">{l.derniere_action_at ? formatDateHeure(l.derniere_action_at) : '—'}</Td>
                    <Td label="Ouvrir" className="ui-td--action">
                      <AdminButton variant="secondary" size="sm" className="btn-ouvrir" onClick={() => onOuvrir(l.professeur_id)} aria-label={`Ouvrir ${l.professeur}`}>
                        Ouvrir <span aria-hidden="true">›</span>
                      </AdminButton>
                    </Td>
                  </Tr>
                ))}
              </tbody>
            </Table>
          )}
          {synthese.data.professeurs.length > 0 && lignes.length === 0 && (
            <Banner tone="info">Aucun professeur ne correspond aux filtres.</Banner>
          )}
          {mobile && modeSelection && (
            <div className="sticky-actions">
              <div className="sticky-actions__total" aria-live="polite">
                <span>
                  {selection.size} sélectionné{selection.size > 1 ? 's' : ''}
                </span>
                <strong>{formatEuros(lignes.filter((l) => selection.has(l.professeur_id)).reduce((t, l) => t + Number(l.total_eur || 0), 0))}</strong>
              </div>
              <div className="sticky-actions__boutons">
                {forcables.length > 0 && (
                  <AdminButton variant="secondary" onClick={() => setGroupe(true)} style={{ minHeight: 44 }}>
                    Soumettre à leur place ({forcables.length})
                  </AdminButton>
                )}
                <AdminButton onClick={() => setLot(true)} disabled={saisiesChoisies.length === 0}>
                  {saisiesChoisies.length > 0 ? `Valider ${selection.size}` : 'Rien à valider'}
                </AdminButton>
              </div>
            </div>
          )}
        </>
      )}

      {mobile && actionsOuvertes && (
        <AdminModal isOpen title="Actions du mois" size="sm" onClose={() => setActionsOuvertes(false)}>
          <div className="pm-actions">
            <p className="pm-actions__aide">Les trois premières s'appliquent aux professeurs sélectionnés.</p>
            <AdminButton variant="secondary" className="adm-btn--block" disabled={ciblesEmployeur.length === 0} onClick={() => { setActionsOuvertes(false); setDefinition('choisir'); }}>
              Définir l’employeur…
            </AdminButton>
            <AdminButton variant="secondary" className="adm-btn--block" disabled={ciblesEmployeur.length === 0} onClick={() => { setActionsOuvertes(false); setDefinition('reprendre'); }}>
              Reprendre le mois précédent
            </AdminButton>
            <AdminButton variant="secondary" className="adm-btn--block" disabled={!pdfPossible || pdfEnCours} onClick={() => { setActionsOuvertes(false); genererLot(); }}>
              {pdfPossible ? `Générer les PDF (zip) (${choisis.length})` : 'Générer les PDF (zip)'}
            </AdminButton>
            <AdminButton variant="secondary" className="adm-btn--block" disabled={lignes.length === 0} onClick={() => { setActionsOuvertes(false); exporterCsv(lignes, annee, moisNum); }}>
              Exporter CSV
            </AdminButton>
          </div>
        </AdminModal>
      )}
      {definition && synthese.data && (
        <DefinirEmployeurModal annee={annee} mois={moisNum} cibles={ciblesEmployeur} modeInitial={definition} onClose={() => setDefinition(null)} onDone={apresEmployeur} />
      )}
      {groupe && synthese.data && (
        <SoumettreGroupeModal
          annee={annee}
          mois={moisNum}
          professeurIds={choisis.map((l) => l.professeur_id)}
          titreMois={new Date(annee, moisNum - 1, 1).toLocaleDateString('fr-BE', { month: 'long', year: 'numeric' })}
          onClose={() => setGroupe(false)}
          onTermine={apresSoumissionGroupe}
        />
      )}
      {lot && synthese.data && (
        <ValiderLotModal
          plafond={synthese.data.periode.plafond_journalier_eur}
          selection={saisiesChoisies}
          toutesLesSaisies={saisies.data || []}
          annee={annee}
          mois={moisNum}
          onClose={() => setLot(false)}
          onDone={apresValidation}
        />
      )}
    </>
  );
}
