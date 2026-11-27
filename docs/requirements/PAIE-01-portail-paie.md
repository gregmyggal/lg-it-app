# PAIE-01 — Portail paie : documents signés consolidés + gestion professeurs orientée RH/paie

| | |
|---|---|
| **Statut** | ☑ Validé (DoR) — maquettes validées, questions tranchées le 2026-11-27 |
| **Liens** | `docs/mockups/PAIE-01/WORKFLOW_UX.md`, `docs/mockups/PAIE-01/index.html`, SIG-01, TS-01, EMP-01, PROF-02 |

## 1. Contexte et problème
- **Aujourd'hui :** les fiches de défraiement PDF ne se retrouvent que mois par mois (`GET /professeurs/{id}/timesheet-pdfs?annee&mois`). Le professeur n'a aucune vue de ses documents signés. La fiche professeur côté staff est une page longue, sans dossier documentaire ; les tarifs s'éditent dans la liste.
- **Douleur :** recherche d'un document = deviner le mois ; pas de réponse rapide à un contrôle ou une demande (banque, mutuelle) ; gestion RH peu lisible.
- **Déclencheur :** l'outil devient le portail paie de l'organisation.

## 2. Objectifs
| Objectif | Indicateur | Cible |
|---|---|---|
| Le prof retrouve un document signé | clics depuis l'accueil | ≤ 3 |
| La direction retrouve le dossier d'un prof | clics depuis « Professeurs » | ≤ 3 |
| Contrôle annuel | zip annuel d'un prof | 1 action |

**Hors périmètre tranche 1 :** liste RH/paie refondue, CSV paie, tableau de bord paie, pièces RH, NISS/adresse, zip côté professeur.

## 3. Permissions
| Ressource | Admin | Staff | Professeur |
|---|---|---|---|
| Documents signés d'un prof | L | L | L (siens uniquement) |
| Téléchargement PDF (journalisé) | oui | oui | oui (siens) |
| Zip annuel d'un prof | oui | oui | — (suite) |
| IBAN en clair (journalisé) | oui | à trancher (Q1) | — |

## 4. Glossaire
| Terme | Définition | Technique |
|---|---|---|
| Document signé | fiche de défraiement PDF d'un mois avec signature `valide` du prof | `timesheet_pdfs` + `timesheet_signatures` |
| Dossier professeur | vue staff d'un prof en onglets | route `/admin/professeurs/:id/:onglet` |

## 5. User stories
| ID | Rôle | Je veux… | Prio |
|---|---|---|---|
| US-1 | Professeur | voir tous mes documents signés, par année/mois, et les télécharger | Must |
| US-2 | Professeur | voir les mois « à signer » | Should |
| US-3 | Staff | ouvrir le dossier d'un prof avec ses documents toutes années | Must |
| US-4 | Staff | télécharger le zip annuel d'un prof | Should |
| US-5 | Staff | un dossier en onglets (Identité & contrat, Rémunération, Documents, Heures) | Must |
| US-6 | Staff/Admin | une liste RH/paie filtrable + CSV paie | Tranche 2 |

## 6. Critères d'acceptation (tranche 1)
| ID | Étant donné | Quand | Alors |
|---|---|---|---|
| AC-1 | un prof avec 3 fiches sur 2 années | il ouvre « Mes documents » | les fiches sont groupées année → mois, version active en tête |
| AC-2 | un prof A | il appelle les documents du prof B | 403 |
| AC-3 | une fiche remplacée | affichage | version active + versions précédentes repliées |
| AC-4 | un staff | télécharge un PDF / zip | une ligne de journal par prof |
| AC-5 | un prof archivé | staff ouvre son dossier | documents consultables, non supprimables |
| AC-6 | aucun document | écran ouvert | état vide explicatif |

## 7. Règles et données
- **RG-1** Source de vérité = backend (policy : propriétaire ou staff).
- **RG-2** Document = dernier `TimesheetPdf` par mois + statut de la signature rattachée (`version_id`).
- **RG-3** Aucun nouveau stockage de fichier en tranche 1 : réutilisation de `timesheet_pdfs`.
- **RG-4** Export zip : un PDF par mois (dernière version) + `index.csv`, journalisé (`EXPORT_ZIP`).
- **API :** `GET /mes-documents?annee=` · `GET /professeurs/{id}/documents?annee=` · `GET /professeurs/{id}/documents/zip?annee=`.
- **UI :** `/mes-documents` ; refonte de `AdminProfesseurDetail` en onglets.
- **Pas de nouvelle table** en tranche 1 (à confirmer à l'implémentation).

## 8. Décisions du propriétaire (2026-11-27)
1. IBAN en clair : **admin et directeur** (lecture journalisée, déjà en place).
2. « Mois à régulariser » : des heures n'ont pas été encodées le mois précédent (tranche 2).
3. Zip côté professeur : **plus tard** (zip annuel staff seulement en tranche 1).
4. Conservation des documents de paie : **7 ans**.
5. Pièces RH, NISS, adresse : **gérés dans l'outil** (tranche ultérieure, nouveau stockage).
