# DEP-03 : suppression des espaces enfants (Canvas)

**Statut :** validé le 2026-12-24 avec les trois recommandations, développé et commité · **Date :** 2026-12-24 · **Étend :** DEP-02 · **Maquettes :** `docs/mockups/DEP-03/`

## Besoin
La direction supprime les espaces enfants d'un cours ou d'un stage, un par un ou tous, et l'application le propose à l'archivage.

## Règles proposées
- Direction seulement (professeurs : aucun bouton, API 403). « Retirer » reste inchangé (fiche retirée, fichiers conservés).
- Un enfant : fiche, images et ses fichiers, vérifiés ou non.
- Tous : toutes les fiches et tous les fichiers déposés par des enfants (« à ranger » compris) ; le dépôt ouvert est fermé ; les fichiers ajoutés par l'équipe restent.
- Un lien parent actif qui devient vide est désactivé ; les autres gardent leurs fichiers restants.
- Archivage (classe, stage, année) : case **décochée** par défaut. Année : seulement les classes sans séance à venir.
- Suppression définitive (disque et base). La purge à 60 jours reste inchangée.

## Critères d'acceptation
- Professeur : 403. Fichiers d'équipe intacts après « tout supprimer ».
- Archiver sans cocher ne supprime rien.
- Le dialogue annonce le nombre de fiches, fichiers et liens actifs touchés.

## Questions
1. Supprimer même avec des liens parents actifs ? Recommandation : oui, avec l'alerte.
2. « Tout supprimer » emporte-t-il les fichiers ajoutés par l'équipe ? Recommandation : non.
3. Année : inclure les classes non terminées ? Recommandation : non.

## Livraison (2026-12-24)
- API : aperçu et suppression par enfant, en totalité, et par année (classes sans séance à venir). Colonne `depot_fichiers.par_enfant`.
- Interface : « Dépôt des enfants » (boutons direction), dialogue d'archivage d'une classe ou d'un stage et d'une année, bandeau de la classe archivée.
- Avant usage : `php artisan migrate`.
