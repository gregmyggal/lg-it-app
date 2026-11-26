# TS-08 — Encoder le timesheet d'un professeur sur base des cours alloués (direction / admin)

Statut : proposition UX, en attente de validation des maquettes (CLAUDE.md). Aucun code écrit.
Maquettes : `01-detail-seances-a-encoder.html`, `02-encodage-pour-le-professeur.html`, `03-mobile-et-etats.html`.

## Parcours (nominal)
1. Synthèse du mois : la ligne du professeur porte un indicateur « 3 séances à encoder » (cliquable) ; filtre « Avec séances à encoder ».
2. Détail professeur/mois (mois en brouillon) : une section **« Séances sans heures (n) »** s'affiche **au-dessus du tableau des saisies**.
3. La direction coche les séances (passées cochées d'office, à venir décochées), ajuste éventuellement la durée par ligne, puis « Encoder pour Alice… ».
4. Modale « Encoder pour Alice Martin » : récapitulatif (n séances, total h), durée par défaut modifiable ligne par ligne, **un motif commun obligatoire**. Confirmer.
5. Les lignes créées passent en brouillon, badge « Ajoutée par la direction » + motif (identique à TS-07). La section se met à jour (toast « 3 séances encodées pour Alice »).
6. Le professeur soumet lui-même, ou la direction utilise la soumission forcée (TS-05), dont la modale rappelle les séances restantes sans heures.

## Décisions et recommandations
| Sujet | Décision |
|---|---|
| Emplacement | Section repliable dans le détail, au-dessus des saisies, ouverte par défaut si n > 0, masquée si n = 0 (ligne discrète « Toutes les séances ont des heures »). Pas d'onglet (le détail est une page courte, on veut voir le manque avant les lignes), pas de simple bandeau (il faut pouvoir agir sans changer d'écran). Un bandeau d'alerte en tête renvoie à la section par ancre. |
| Composant | Réutiliser `EncoderSessionModal` avec une prop `auNomDe={professeur}` (titre, durée par défaut, validation) ; une variante en lot est ajoutée pour la sélection multiple. Même vocabulaire et mêmes champs que côté professeur. |
| Individuel vs lot | Les deux : bouton « Encoder » par ligne (même modale, 1 séance) et sélection multiple avec « Tout sélectionner (passées) ». Durée par défaut = `duree_par_defaut` de la séance (même règle que TS-03), modifiable par ligne. |
| Traçabilité | Badge « Ajoutée par la direction » (même que TS-07) + motif **obligatoire**, un seul par lot (recopié sur chaque ligne), pré-rempli « Séance non encodée par le professeur » modifiable. Trace d'audit `ajout_direction` avec lien à la séance. |
| Séances à venir | Visibles, badge « À venir », **décochées** et non encodées par le lot « tout sélectionner ». Encodables à la main avec avertissement (« pas encore tenue »), comme TS-03. |
| Annulées | Non proposées ; compteur discret « 1 séance annulée masquée ». Si une saisie existe sur une séance annulée, le signalement TS-03 existant reste. |
| Remplacées | La séance remplacée n'apparaît pas chez le titulaire (état grisé « Remplacée par Bob — voir son détail ») ; elle est proposée dans le détail du **remplaçant**. Règle = `peutEncoder`. |
| Mois déjà soumis | Interdit, comme TS-07 : section remplacée par un message « Mois soumis : remettez-le en brouillon (TS-02) pour encoder ». Pas de passage par l'adaptation (elle modifie, ne crée pas). |
| Côté professeur | Voit les lignes avec « Ajoutée par la direction » + motif dans « Mon mois », état « Brouillon », peut les modifier/supprimer avant soumission. Aucune notification (règle 2026-09-30). |
| Soumission forcée | La modale TS-05 affiche déjà `seances_sans_heures` : ajouter le bouton « Encoder d'abord » (ferme la modale, ouvre la section). Le rappel reste non bloquant. |
| Synthèse | Colonne/pastille « n à encoder » par professeur (calculée, réutilise `seances_sans_heures`), filtre rapide. Pas de nouveau statut. |
| Mobile 375 px | Cartes empilées (une par séance, case 44 px), barre d'action collante en bas « Encoder la sélection (3) », modale plein écran. |
| États | Chargement (squelette), vide (« Toutes les séances ont des heures »), erreur (bandeau + Réessayer), conflit (séance déjà encodée entre-temps : ligne rejetée, les autres passent), mois soumis. |

## Impacts techniques à noter (pour le Canvas)
- Policy : nouveau `createForSessionAs` (staff, pour un professeur assigné non remplacé) ; `create` reste réservé au professeur.
- Service : réutiliser les contrôles `creer` (doublon professeur/séance/type, session annulée, mois non soumis) avec `professeur` explicite ; audit `ajout_direction`.
- API lecture : exposer `seances_sans_heures` sur le détail mois et un compteur sur la synthèse.

## Questions ouvertes pour le PO
1. Le lot doit-il aussi permettre « tout sélectionner » pour les séances à venir, ou seulement à la main ?
2. Motif obligatoire une fois par lot (recommandé) ou par ligne comme TS-07 ?
3. Le directeur peut-il encoder les séances d'un professeur d'une autre entité/employeur ? (périmètre des droits)
4. Faut-il prévenir le professeur (e-mail) quand la direction encode pour lui ? (aujourd'hui : non)
5. Mois soumis : confirme-t-on qu'il faut passer par la remise en brouillon ?
6. Durée : durée de la séance toujours, ou possibilité de saisir une durée différente en lot ?
