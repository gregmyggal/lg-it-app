# Canvas de Requirements — TS-08 Encodage des séances allouées par la direction

| | |
|---|---|
| **ID / Titre** | TS-08 — La direction/admin voit les séances allouées sans heures et les encode au nom du professeur |
| **Statut** | ☑ Validé (PO, 2026-11-26, réponses aux questions ouvertes) ☑ En dev (back + front + tests back verts) ☐ En recette ☐ Livré |
| **Maquettes** | `docs/mockups/TS-08/` (WORKFLOW_UX.md, 01 à 03) |
| **Liens** | TS-03 (encodage professeur), TS-05 (soumission forcée), TS-07 (ajout d'heures libres), TS-02 (remise en brouillon) |

## 1. Contexte
Aujourd'hui la direction peut ajouter des heures libres (TS-07) puis forcer la soumission (TS-05), mais ne voit pas quelles séances allouées n'ont aucune heure et ne peut pas les encoder pour le professeur.

## 2. Décisions du PO (2026-11-26)
| Question | Décision |
|---|---|
| « Tout sélectionner » | Inclut les séances à venir du mois courant |
| Motif | Un motif commun par lot, recopié sur chaque ligne |
| Périmètre | Tous les professeurs |
| Notification | Oui : le professeur est prévenu (cloche + e-mail, notification « heures ajoutées » de TS-07) |
| Mois soumis | Interdit : remise en brouillon (TS-02) d'abord |
| Durée | Durée proposée (défrayable) par défaut, modifiable par séance (0,5 à 24 h, pas de 15 min) |

## 3. Règles
- Séance encodable : non annulée, professeur alloué non remplacé (ou remplaçant), aucune saisie du professeur sur la séance, date dans le mois, au plus tard fin du mois courant (Europe/Brussels).
- Lignes créées en brouillon, type animation, `ajoute_par_user_id` = auteur, commentaire = motif, audit `ajout_direction`.
- Succès partiel : une séance déjà encodée ou invalide est rejetée (`rejetees[]`), les autres passent ; 422 si aucune ne passe ou si le mois est soumis.
- Annulées : masquées (compteur). Remplacées : listées chez le titulaire, proposées au remplaçant.
- Rôles : admin et directeur (403 pour le professeur).

## 4. Tranche verticale
- DB : aucune migration.
- API : `POST /professeurs/{professeur}/timesheets-mois/encoder-seances` ; `encodage_seances` dans le détail du mois ; `seances_a_encoder` et alerte « séance(s) à venir à encoder » dans la synthèse.
- UI : section « Séances sans heures » + modale « Encoder pour {prénom} » dans `DetailProfesseurMois`.
- Tests : `TimesheetEncodageDirectionTest` (13 cas : droits, motif, durées, à venir, au-delà du mois, succès partiel, annulées/remplacées, mois soumis, vue professeur, synthèse, notification).

## 5. Complément livré
- Bouton « Encoder d'abord » dans la modale de soumission forcée (ferme la modale et défile jusqu'à la section).
- Filtre « Avec séances à encoder » dans la synthèse (liste desktop et puce mobile).

## 6. Reste à faire
- Recette visuelle desktop et mobile 375 px.
