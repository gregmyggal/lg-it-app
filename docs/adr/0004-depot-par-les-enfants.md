# ADR-0004 — Dépôt par les enfants avec code d'activité

**Date :** 2026-12-24 · **Statut :** Accepté (maquettes DEP-02 validées) · **Canvas :** `docs/requirements/DEP-02-depot-enfants-cours.md`

## Décision
- Route publique `/api/public/casier/*`, sans compte ni cookie. Trois preuves : code à 6 chiffres d'une séance, tuile prénom/avatar, 2 images secrètes parmi 12.
- Le code ne vaut que si un adulte a ouvert le dépôt **et** que l'heure (Europe/Brussels) est entre le début et la fin de la séance non annulée. Cette condition est revérifiée à **chaque** requête enfant. Code cherché par HMAC, copie chiffrée pour l'afficher à l'adulte.
- Jeton enfant : charge chiffrée (`Crypt`) gardée en mémoire de la page seulement, liée à l'ouverture, au code et aux images ; fermer, changer de code ou réinitialiser les images l'invalide.
- Images hachées (bcrypt). 3 erreurs bloquent l'enfant jusqu'à réinitialisation par un adulte. Échecs de code limités à 30 par 10 minutes et par IP (une classe partage la même connexion).
- Fichiers d'enfants « à vérifier » : aucun partage avant vérification par un adulte ; un lien ne mélange pas deux enfants. L'enfant n'a aucune route de partage.
- Types : images, PDF, Scratch, Roblox. Pas de zip ni txt. `.sb3` contrôlé (archive avec `project.json`) ; images réencodées (métadonnées retirées). 5 fichiers par enfant et par séance.
- Liste des enfants (prénom, avatar, images) supprimée 60 jours après la dernière séance de la classe.

## Conséquences et limites
- Pas d'antivirus sur l'hébergement : un `.rbxl` ou un PDF reste non analysé ; il n'est jamais exécuté côté serveur ni servi inline.
- Les images secrètes sont un verrou léger (66 combinaisons), acceptable parce qu'il faut aussi le code, en classe. Un enfant peut bloquer un camarade : l'adulte réinitialise.
- À la première visite, la tuile n'est pas protégée : le premier qui la choisit fixe les images. Depuis T3 (casier entre semaines), c'est aussi vrai après une réinitialisation « à la prochaine visite » : celui qui choisit la tuile voit les travaux passés. Choisir les images avec l'enfant évite ce cas.
- « Reprendre » enregistre le fichier dans Téléchargements : sur un PC partagé, ce dossier est à vider après l'activité.
