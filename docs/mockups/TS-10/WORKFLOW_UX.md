# TS-10 — Associer une séance non encodée à des heures libres (direction / admin)

Statut : proposition UX, en attente de validation des maquettes (CLAUDE.md). Aucun code écrit.
Maquettes : `01-detail-association.html` (détail professeur/mois + suggestions), `02-modale-association.html` (modale, aperçu avant/après, cas limites), `03-mobile-et-etats.html` (375 px + états).

## Problème
Le professeur a encodé des « Heures libres » (sans `course_session_id`) ; la direction crée ensuite la séance. La séance apparaît dans « Séances sans heures » (TS-08) alors que les heures existent déjà : risque de double paiement si la direction encode (TS-08) en plus de la ligne libre. Il faut **rattacher** la ligne libre à la séance, sans créer de nouvelle ligne.

## Parcours nominal (mois en brouillon)
1. Détail professeur/mois : dans « Séances sans heures », une séance pour laquelle une ligne libre est probable affiche une pastille **« Heures libres probables : 3 h 30 le 05/10 »** et un bouton **« Associer »** à côté de « Encoder ».
2. Clic « Associer » : modale « Associer une séance à des heures libres » avec la séance (lecture seule) et la liste des lignes libres éligibles du mois (la suggestion cochée d'office, les autres au choix, une seule sélectionnable).
3. Aperçu **avant → après** (date, cours, séance, heures), indication « La ligne devient une saisie de séance : sa date sera alignée sur celle de la séance. »
4. Choix des heures : « Conserver les heures du professeur (3 h 30) » par défaut ; « Utiliser la durée de la séance (3 h) » si écart.
5. Motif obligatoire (pré-rempli « Heures libres rattachées à la séance »), « Associer ». Toast « Séance rattachée aux heures libres d'Alice ». La séance quitte la section, la ligne porte le badge **« Rattachée à une séance »**.
6. Sens inverse (ligne → séance) : dans le tableau des saisies, une ligne libre (brouillon) a l'action « Rattacher à une séance… » ouvrant la même modale (ligne fixée, choix de la séance parmi les séances sans heures du mois). Même service, même modale.

## Décisions et recommandations
| Sujet | Recommandation et justification |
|---|---|
| Qui lie | **Direction et admin uniquement** (T1). Le professeur a déjà `EncoderSessionModal` pour encoder sur une séance ; lui laisser « convertir » ses libres créerait des contournements du motif/audit et la séance n'existe parfois pas encore pour lui. Option T2 : le professeur peut lier **ses propres** libres en brouillon à ses séances (même service, sans motif). |
| Écran / sens | Détail professeur/mois (`DetailProfesseurMois`) uniquement. **Séance → ligne** est le sens principal (la direction vient de créer la séance, la section « Séances sans heures » est déjà là). **Ligne → séance** en second accès (action de ligne). Un seul composant modal, deux points d'entrée. |
| Suggestion automatique | Oui, **jamais appliquée seule** : couple suggéré si ligne libre, brouillon, type animation, même professeur, même date (score fort) ; sinon |écart de date| <= 3 jours et durée à +/- 30 min (score moyen). Le serveur renvoie `suggestions` (séance_id, timesheet_id, score, raison). Une ligne ne peut être suggérée qu'à une seule séance (meilleur score). Pas de bouton « tout associer » en T1. |
| Devenir de la ligne | **La ligne est mise à jour (pas de création/suppression)** : `course_session_id` = séance, `date_prestation` = date de la séance (règle TS-01 : date d'une saisie liée non modifiable), `cours_id` = cours de la séance, `type_activite` inchangé. L'id reste stable (historique, versions, notes conservés). |
| Heures | **Conservées par défaut** (déclaration du professeur, ex. préparation incluse), option « durée de la séance » en un clic ; écart affiché (+30 min). Pas de saisie libre ici : pour autre chose, adapter la ligne ensuite (TS-01). |
| Mois soumis | **Interdit en T1** : remise en brouillon (TS-02) d'abord, comme TS-07/TS-08. Justification : l'association change la date/le cours/le lien d'une ligne, donc la base de paiement ; elle doit être visible dans la version du mois. L'adaptation (TS-01) reste possible pour corriger des heures après coup. Message : « Mois soumis : remettez-le en brouillon pour associer. » |
| Autre mois | Séance et ligne doivent être **dans le même mois** (même `TimesheetVersionService::bornes`). Sinon refus avec message « La ligne est datée de septembre, la séance d'octobre : corrigez d'abord la date de la ligne. » Raison : déplacer une ligne entre mois toucherait deux mois (un éventuellement soumis). Les lignes d'autres mois sont grisées dans la modale (non sélectionnables) avec la raison. |
| Doublon | Séance déjà encodée (une ligne du professeur sur la séance, même type) : séance absente de la section ; si course concurrente, refus `deja_encodee` (index unique logique professeur/séance/type vérifié sous `lockForUpdate`, comme `creer`). Cas ligne libre d'un autre type que animation : non proposée par défaut, option « afficher tous les types » (rattacher une préparation à une séance reste possible mais explicite). |
| Annulée / remplacée | Annulée : non associable (mêmes règles que TS-08, `peutEncoder`) ; remplacée : séance du titulaire non associable, proposée au remplaçant. Si la séance est annulée après association : le signalement TS-03 existant sur la saisie reste. |
| Motif | **Obligatoire** (traçabilité d'un changement de date/cours d'une saisie du professeur ; cohérent TS-07/TS-08/TS-09), pré-rempli, 1 à 255 caractères. |
| Traçabilité | Audit `association_seance` (avant : date, cours, session null, heures ; après : idem rempli ; motif ; user). Badge **« Rattachée à une séance »** (+ infobulle avec la date d'origine et le motif) sur la ligne, visible direction et professeur ; historique via `viewHistory`. Réversible : action « Dissocier » (brouillon) remet la ligne en libre à sa date d'origine lue dans l'audit (T2 si le PO le veut). |
| Ce que voit le professeur | **Notification** (cloche + e-mail, réutiliser le gabarit « heures modifiées par la direction » de TS-07/TS-08) : « La direction a rattaché vos heures libres du 03/10 à la séance Roblox n2 s.3 du 05/10. » La date change : il doit le savoir. Dans « Mon mois », la ligne apparaît comme séance, badge + motif, modifiable en brouillon (sauf la date). |
| Policy / droits | Nouvelle ability `TimesheetPolicy::associateToSession` : `isStaff()` et ligne en brouillon, sans séance, du professeur concerné. 403 pour le professeur (T1). |
| Mobile 375 px | La modale devient plein écran ; choix de la ligne en cartes (case radio 44 px) ; aperçu avant/après empilé ; bouton « Associer » collant en bas. Dans la section, la pastille de suggestion passe sous le libellé. |
| États | Chargement (squelette des suggestions, la section reste utilisable), vide (aucune ligne libre : « Aucune heure libre à rattacher — utilisez Encoder »), erreur (bandeau + Réessayer), conflit 409/422 (ligne déjà liée ou modifiée entre-temps : message + rechargement), mois soumis, autre mois. |

## Impacts techniques (pour le Canvas)
- DB : aucune migration (colonnes existantes). Constante `TimesheetAudit::ACTION_ASSOCIATION_SEANCE`; si le champ `action` est un enum MySQL, une migration pour l'ajouter.
- Back : `TimesheetAssociationSeanceService` (`etat`/`suggestions`, `associer(Professeur, Timesheet, CourseSession, User, string $motif, string $heures = 'conserver'|'seance')`) dans une transaction avec `lockForUpdate` sur les lignes du mois ; réutilise `peutEncoder`, `ajout->etat()['possible']`, `dureeSeance`. Route `POST /professeurs/{professeur}/timesheets-mois/associer-seance` (`timesheet_id`, `course_session_id`, `motif`, `heures`). `encodage_seances` du détail étendu avec `lignes_libres_eligibles[]` et `suggestions[]`. Synthèse : le compteur « à encoder » ne change pas (une fois liée, la séance n'est plus comptée).
- Front : `SeancesAEncoder.jsx` (pastille + bouton « Associer »), nouvelle `AssocierSeanceModal.jsx`, action de ligne dans le tableau des saisies, badge ; appels via `src/api/client.js`.
- Tests : droits (professeur 403), mois soumis, autre mois, doublon, annulée/remplacée, date/cours alignés et heures conservées/remplacées, audit, notification, suggestion, ligne d'un autre professeur, concurrence.

## Questions ouvertes pour le PO
1. Le professeur doit-il pouvoir lier lui-même ses heures libres à une séance qui lui est allouée (T2) ?
2. Heures : conserver par défaut (recommandé) ou aligner toujours sur la durée de la séance ?
3. Séance et ligne de mois différents : refus (recommandé) ou déplacement de la ligne avec remise en brouillon des deux mois ?
4. Mois soumis : confirmer la remise en brouillon préalable, ou autoriser l'association via l'adaptation avec motif ?
5. Autoriser le rattachement des lignes de type autre qu'animation (préparation, réunion) ?
6. Faut-il une action « Dissocier » (retour en libre) ?
7. Notification du professeur : e-mail aussi, ou cloche seulement ?
8. Seuils de suggestion (3 jours, 30 min) corrects ? Association en lot souhaitée plus tard ?
