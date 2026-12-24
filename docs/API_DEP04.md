# API DEP-04 — Vérification et rattachement des fichiers d'enfants

Rôles : direction et professeurs de la classe (403 sinon).

## POST /api/classes/{classe}/depot/fichiers/verifier
`{ "fichier_ids": [1, 2], "sans_casier": false }` → 204. Les travaux d'enfant sans `enfant_id` sont ignorés,
sauf si `sans_casier` vaut `true` (visiteur).

## PATCH /api/classes/{classe}/depot/fichiers/{fichier}
`{ "enfant_id": 3 }` ou `{ "nouveau_prenom": "Tom" }`, avec `"aussi": [8]` (autres fichiers hors liste du même prénom).
Réponse : le fichier, vérifié. 422 : fichier de l'équipe, déjà vérifié et rattaché, liste `aussi` périmée,
ou lien contenant le travail d'un autre enfant (rien n'est modifié).

## Autres changements
- Ressource fichier : `par_enfant` (booléen).
- `POST …/depot/partages` refuse (422) deux propriétaires, prénoms hors liste compris.
