# DEP-04 — Rattacher les fichiers d'un enfant absent de la liste

| | |
|---|---|
| **Statut** | Validé (DoR) — 2026-12-24 |
| **Liens** | DEP-02, maquette `docs/mockups/DEP-04/` |

## 1. Problème
Un enfant « pas dans la liste » dépose un fichier « ❓ Prénom ». « Vérifier » / « Tout vérifier » le validait sans enfant ;
il n'était alors plus attribuable : absent de son casier, hors de la suppression de son espace, et il pouvait
partir dans le même lien parent que le travail d'un autre enfant.

## 2. Objectif / hors périmètre
Aucun fichier d'enfant n'est vérifié sans décision ; un fichier « ❓ » reste rattachable.
Hors périmètre : détacher un fichier rattaché par erreur ; contrôle des liens mélangés déjà créés avant cette évolution.

## 3. Rôles
Direction et professeurs de la classe : vérifier, rattacher, ajouter l'enfant. Autres professeurs : 403. Enfants et parents : rien.

## 4. Glossaire
« Sans casier » : fichier déposé par un enfant (`par_enfant`), sans `enfant_id`, vérifié (visiteur).

## 5. Critères d'acceptation
- AC-1 « Tout vérifier » ne valide pas les fichiers d'enfant sans enfant.
- AC-2 « Visiteur » les vérifie (choix explicite) ; ils sont partageables.
- AC-3 Un fichier « ❓ », vérifié ou non, peut être rattaché à un enfant de la liste ou à un prénom ajouté ; il est alors vérifié et visible dans le casier. Les autres « ❓ » du même prénom peuvent suivre en une fois.
- AC-4 Un fichier déjà vérifié ET rattaché ne change plus d'enfant.
- AC-5 Un lien ne réunit jamais deux propriétaires (enfant de la liste, ou prénom « ❓ ») ; les fichiers déposés par l'équipe restent libres.
- AC-6 Rattachement refusé (422) si le fichier est dans un lien (quel qu'en soit l'état) avec le travail d'un autre enfant ; rien n'est modifié.

## 6. Règles
RG-1 Propriétaire = `enfant_id`, sinon le libellé « ❓ Prénom » pour un fichier d'enfant, sinon aucun (équipe).
RG-2 Le libellé des liens concernés est recalculé au rattachement.

## 7. Données
Aucune migration.

## 8. UX
Voir maquette (parcours défini par le sub-agent UX Expert, validé par l'utilisateur le 2026-12-24).

## 9-12. Impact
API : `POST …/depot/fichiers/verifier` (+ `sans_casier`), `PATCH …/depot/fichiers/{fichier}` (`enfant_id` | `nouveau_prenom`, `aussi[]`),
ressource fichier (+ `par_enfant`). Pas de question ouverte.
