# Canvas de Requirements — TS-10 Associer une séance à des heures libres

| | |
|---|---|
| **ID / Titre** | TS-10 — La direction/admin rattache une ligne d'heures libres d'un professeur à une séance allouée sans heures |
| **Statut** | ☑ Validé (PO, 2026-11-27) ☑ En dev (back + front + tests back verts) ☐ En recette ☐ Livré |
| **Maquettes** | `docs/mockups/TS-10/` (WORKFLOW_UX.md, 01 à 03) |
| **Liens** | TS-03, TS-07, TS-08 (section « Séances sans heures »), TS-01 T1 (adaptation) |

## 1. Contexte
Le professeur encode des « Heures libres » ; la direction crée ensuite la séance. Sans rattachement, la séance reste « sans heures » (risque de double paiement si on l'encode en plus).

## 2. Décisions du PO (2026-11-27)
| Sujet | Décision |
|---|---|
| Qui lie | Direction et admin uniquement |
| Heures | Conservées par défaut, option « heures de la séance » (mois en brouillon) |
| Autre mois | Refus (ligne et séance dans le même mois) |
| Mois soumis | Rattachement possible **sans remise en brouillon si les heures sont identiques** à celles de la séance |
| Type de ligne | Tous types acceptés (hors déplacement), le type est **corrigé en « animation »** |
| Dissocier | Non |
| Notification | Aucune |
| Suggestions | Même date, ou ≤ 3 jours d'écart et durée à ± 30 min ; jamais appliquées seules ; pas de lot |

**Mois soumis** (précisé par le PO, 2026-11-27) : la ligne doit être « soumise » avec des heures égales à celles de la séance, quel que soit son type (corrigé en animation) ; sinon remise en brouillon. **Ligne confirmée (signée), précisé par le PO le 2026-11-27 : lien pur.** Heures identiques et même date requises ; seuls la séance et le cours sont renseignés (date, type, heures, montant inchangés : l'empreinte de la fiche signée ne bouge pas, la signature est conservée). Une version validée v+1 est figée et la signature est re-pointée vers elle (`version_id`, `version_hash` ; le payload scellé n'est pas modifié). Audit avec `signature_conservee`. Lignes contestées/générées : refusées.

## 3. Règles
- La ligne est **mise à jour** (id stable) : `course_session_id`, date = date de la séance, `cours_id` de la séance, type animation.
- Séance éligible : non annulée, professeur alloué non remplacé, sans saisie du professeur ; doublon sous verrou (409).
- Motif obligatoire (3-500 car.), audit `association_seance` (avant/après), nouvelle version validée si le mois était validé.
- Rôles : admin et directeur (403 pour le professeur).

## 4. Tranche verticale
- DB : aucune migration.
- API : `POST /professeurs/{professeur}/timesheets-mois/associer-seance` ; `association_seances` (`lignes_libres[].seances_possibles`, `suggestions[]`) dans le détail du mois.
- UI : bouton « Associer » et pastille « Heures libres probables » dans « Séances sans heures » ; action « Rattacher à une séance… » sur la ligne libre ; modale `AssocierSeanceModal` ; badge « Rattachée à une séance ».
- Tests : `TimesheetAssociationSeanceTest` (11 cas).

## 5. Reste à faire
- Recette visuelle desktop et mobile 375 px.
