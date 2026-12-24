# Canvas CLS-09 — Masquer les éléments archivés par défaut

| | |
|---|---|
| **Statut** | Validé (maquette et périmètre « Partout » validés par le demandeur le 2026-12-24) |
| **Liens** | Workflow défini par le sub-agent UX Expert ; maquette présentée en conversation |

## 1. Contexte
L'écran Classes affiche les classes archivées (filtre Statut sur « Tous »). L'archivage ne retire pas les séances futures des plannings, contrairement à ce qu'annonce la confirmation, et aucun bouton ne permet de réactiver.

## 2. Objectif
Par défaut, aucun écran courant ne montre d'élément archivé. Hors périmètre : automatiser le statut « terminée » ; toute migration.

## 3. Rôles
Aucun changement de permission. Réactiver une classe = droit `update` existant (staff, admin).

## 4. Glossaire
- **Terminée** : achevée normalement, reste visible.
- **Archivée** : retrait volontaire, masquée par défaut.

## 6. Règles métier
- RG-1 : `GET /classes` sans `statut` exclut les archivées ; `statut=toutes` les inclut ; `meta.archivees_masquees` en donne le nombre pour les mêmes filtres.
- RG-2 : une séance d'une classe archivée, datée d'aujourd'hui ou plus tard et sans heures encodées, est masquée des plannings (sans être annulée). La réactivation la fait revenir.
- RG-3 : les séances passées et toute séance avec des heures restent visibles.
- RG-4 : demander une classe précise (`classe_id`, lien direct) montre toutes ses séances.
- RG-5 : « Mes classes » masque les classes archivées sauf avec la case « Voir aussi les classes terminées et archivées ».
- RG-6 : fiche professeur : classes en cours, historique sur demande ; le compteur de classes exclut les archivées.
- RG-7 : années archivées regroupées en bas des sélecteurs, jamais choisies par défaut.

## 7. Données
Aucune migration.

## 11. Recette
1. Archiver une classe en cours : elle quitte la liste, le calendrier, « Aujourd'hui » et « Mes classes » ; ses séances passées restent.
2. « Afficher » puis « Réactiver la classe » : tout revient.
