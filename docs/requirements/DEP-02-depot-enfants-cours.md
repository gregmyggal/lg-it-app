# DEP-02 : Dépôt des réalisations pour les cours, et par les enfants eux-mêmes (Canvas)

**Statut :** maquettes validées le 2026-12-24 (option « code, prénom, images » ; professeur et direction envoient aux parents) · **T1, T2 et T3 commitées** · **Date :** 2026-12-24 · **Étend :** DEP-01 · **UX :** sub-agent UX Expert · **Maquettes :** `docs/mockups/DEP-02/`

## 1. Problème
Les enfants créent aussi des fichiers pendant les cours. Aujourd'hui le dépôt est réservé aux stages et fait par un adulte.

## 2. Décisions de DEP-01 remises en cause
- « Stages seulement » (Q8) : étendu aux cours.
- « Aucun enfant stocké » : proposition d'une liste prénom/pseudo + avatar par classe (à valider, Q1).
- Purge 60 jours après dépôt ou après le dernier lien : elle détruirait la séance 1 avant la fin d'une période.

## 3. Mécanisme proposé
Code temporaire de 6 chiffres (ouvert par le professeur pendant la séance, fermé à la main ou à l'heure de fin) + tuile prénom/avatar + 2 images secrètes parmi 12.
Écartés : code + prénom tapé seul (doublons, usurpation, pas de casier fiable) ; carte permanente par enfant (perte, secret durable) ; QR seul (PC sans caméra).

## 4. Rôles
| Action | Direction | Professeur de la classe | Enfant (code) | Parent (lien) |
|---|---|---|---|---|
| Ouvrir/fermer le dépôt, gérer la liste | oui | oui | non | non |
| Déposer | oui | oui | dans son casier | non |
| Voir/reprendre | tous | sa classe | ses fichiers seulement | fichiers du lien |
| Valider, rattacher | oui | oui | non | non |
| Envoyer aux parents | oui | oui | non | non |

Remplaçant : mêmes droits sur la séance remplacée.

## 5. Règles
- **Uniquement pendant les activités (décidé le 2026-12-24)** : le serveur n'accepte le code, le dépôt, la consultation et la reprise par un enfant qu'entre l'heure de début et l'heure de fin d'une séance non annulée (cours ou stage, Europe/Brussels). Aucune marge ; à l'heure de fin, les accès enfant sont coupés.
- **L'enfant ne partage rien (décidé le 2026-12-24)** : aucun lien, envoi ou adresse e-mail côté enfant. L'envoi aux parents est fait par le professeur.
- Un fichier d'enfant est « à vérifier » ; non partageable avant validation.
- Un partage ne mélange jamais deux enfants identifiés. « Je ne suis pas dans la liste » : dépôt « À ranger », aucun accès à d'anciens fichiers.
- L'enfant retire uniquement un fichier non validé de la séance en cours. Même nom = nouvelle version.
- Sécurité : limitation sur les échecs de code (pas un quota serré par IP, la classe partage la connexion) ; blocage après 3 erreurs d'images ; jeton enfant court, limité à une classe et un casier ; code et images hachés ; téléchargement en pièce jointe ; rien mémorisé dans le navigateur ; 2 min d'inactivité.
- Types enfant : images, PDF, Scratch, Roblox (pas de zip ni txt) ; structure .sb3 contrôlée ; métadonnées des images retirées ; 5 fichiers par séance et par enfant. Pas de photos d'enfants.
- Rétention cours : suppression 60 jours après la dernière séance de la période (fichiers, liste, images), alerte direction 14 jours avant. Stages : inchangé.
- Liste reconduite si le groupe continue en période 2.

## 6. Critères d'acceptation
- Code fermé, expiré ou hors des heures de la séance : aucun accès, même avec un jeton déjà ouvert.
- Aucune route enfant ne permet de créer ou d'envoyer un lien.
- Un enfant ne voit jamais le fichier d'un autre.
- Partage d'un fichier non validé, ou de deux enfants : refus 422.
- Professeur non assigné à la classe : 403.
- Un fichier de séance 1 existe encore à la séance 14.

## 7. Tranches
T1 cours côté professeur + nouvelle rétention · T2 liste, code, dépôt enfant, validation · T3 casier d'une semaine à l'autre.

## 8. Risques et points à vérifier
- Route publique d'envoi sans antivirus sur OVH mutualisé : nouvelle surface d'attaque, ADR 0004 requis.
- Le dossier Téléchargements d'un PC partagé montre les travaux des autres : nettoyage ou session temporaire (organisation).
- 10 Mo par fichier peut être court pour Roblox ; vérifier limites PHP et espace disque OVH, ajouter un quota par classe.
- Information des parents, `docs/AUDIT_RGPD.md`, texte de consentement (Q6 de DEP-01 toujours ouverte).

## 9. Questions au directeur
1. Enregistrer prénom/pseudo + avatar par classe ? Sinon : dépôt « aveugle » (code + prénom tapé, rattaché par le professeur), sans casier.
2. Information ou consentement des parents : quel texte ?
3. Conservation : fin de période + 60 jours, ou fin d'année scolaire ?
4. ~~Droit d'envoi de la direction~~ : **tranché 2026-12-24**, professeur et direction envoient.

## 10. Livraison T1 (2026-12-24)
- Section « Fichiers » et liens parents ouverts à tous les cours (professeurs de la classe et direction) ; séances libellées « P1 · Séance n », dépôt proposé par défaut sur la dernière séance donnée.
- Purge d'un cours : 60 jours après la dernière séance de la période ; jamais tant qu'un lien est actif, ni moins de 60 jours après le dépôt.
- E-mail parent : « Suite au cours « … » » (stages inchangés).
- Reste : alerte direction 14 jours avant purge, quota par classe (aujourd'hui 200 Mo par séance), information des parents (Q2) et `docs/AUDIT_RGPD.md` avant production.

## 11. Livraison T2 (2026-12-24)
- Page enfant `/casier` ; page adulte `/depot-enfants/:classeId` (liens depuis « Aujourd'hui » pendant la séance et depuis la section « Fichiers ») ; vérification et rattachement dans « Fichiers ».
- Ajout demandé : professeur et direction réinitialisent les 2 images d'un enfant, soit en les choisissant avec lui, soit en le laissant choisir à la prochaine visite.
- Textes : `DEP-02-textes.md` ; sécurité : `docs/adr/0004-depot-par-les-enfants.md`.
- Écarts avec la maquette : code saisi dans un seul champ ; le casier ne montre que la séance en cours (semaines précédentes et « Reprendre » : T3).
- Avant production : `php artisan migrate`, information des parents, `docs/AUDIT_RGPD.md` relu par l'école, sessions Windows/dossier Téléchargements des PC partagés.

## 12. Livraison T3 (2026-12-24)
- Le casier liste tous les travaux de l'enfant dans la classe, par séance (« Aujourd'hui », « La semaine dernière », puis la date). « Reprendre » télécharge un travail d'une séance passée.
- Toujours uniquement pendant une activité ; un travail d'une séance passée ne se retire plus ; « hors liste » n'a aucun historique.
