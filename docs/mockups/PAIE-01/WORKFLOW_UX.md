# PAIE-01 — Workflow UX : portail paie (documents signés + dossier RH/paie par professeur)

> Statut : **proposition à valider** (aucun développement avant validation des maquettes).
> Demande (propriétaire) : (1) le professeur retrouve tous ses documents signés ; (2) direction/admin les retrouvent **par professeur** (dossier individuel) ; (3) gestion des professeurs orientée **RH et paie**.
> Références : `PROF-02` (archivage/suppression), `SIG-01` (signature), `TS-01` (fiches PDF), `EMP-01` (employeurs).

## 1. Constats vérifiés dans le code

- Les fiches PDF (`TimesheetPdf` : prof, année, mois, `version`, employeur snapshot chiffré, total €) ne sont listables que **mois par mois** : `GET /professeurs/{id}/timesheet-pdfs?annee&mois` (staff ou prof concerné). Pas de liste consolidée, pas de vue côté prof (le prof ne voit ses PDF que s'il connaît le mois). Téléchargement journalisé (`TELECHARGEMENT_PDF`).
- `TimesheetSignature` (statut `valide`/`remplacee`, `public_id` vérifiable, `signed_at`, anonymisable) et `TimesheetVersion` (soumise/validée, numérotée, immuable) existent mais ne sont reliées à aucun écran « documents ».
- Navigation prof : Aujourd'hui · Mon mois · Classes (+ « Plus » : Liens). Staff : Aujourd'hui · Timesheets · Classes · Professeurs (+ « Plus »).
- `/admin/professeurs` (`AdminProfesseursPage`) : cartes cliquables avec nom, statut Actif/Archivé, email, statut d'accès (invitation), filtres Nom/Contrat/Accès, envoi d'invitations en lot, tarifs éditables **dans la liste**. `/admin/professeurs/:id` = `AdminProfesseurDetail` (une seule page longue).
- Données RH existantes : `type_contrat`, `date_entree`, `date_sortie`, IBAN chiffré (`LECTURE_IBAN` journalisé), `ProfesseurTarif` (périodes), employeur par mois (`ProfesseurEmployeurMois`), spécimen de signature. **Manquent** : n° de registre/NISS, adresse, échéance de contrat, pièces RH (contrat signé, ID).
- Export zip existe seulement en lot par mois (`/timesheets-mois/pdf-lot`) ; `EXPORT_ZIP` est déjà prévu au journal.

## 2. Personas et tâches

| Persona | Tâches principales | Fréquence |
|---|---|---|
| **Professeur** (mobile surtout) | Retrouver une fiche signée (banque, mutuelle, impôts) ; vérifier ce que j'ai signé ; télécharger l'année | Rare, mais urgent quand besoin |
| **Directeur** (staff) | Voir où en est la paie du mois, relancer, retrouver le dossier d'un prof, vérifier un document manquant | Hebdo / fin de mois |
| **Admin / gestionnaire paie** | Préparer la paie (CSV), contrôler IBAN/employeur/tarif, gérer entrées/sorties de contrat, répondre à un contrôle (zip annuel) | Mensuel + annuel |

## 3. Architecture d'information

Principe : **pas de nouveau module isolé**, on enrichit les trajets existants.

| Rôle | Entrée | Route | Écran |
|---|---|---|---|
| Prof | Onglet « Mon mois » → onglets internes *Mois / Documents* **ou** « Moi/Plus » → « Mes documents » | `/mes-documents` | **Mes documents** (MVP) |
| Staff | « Professeurs » (existant) | `/admin/professeurs` | **Liste RH/paie** (refonte) |
| Staff | Clic sur un professeur | `/admin/professeurs/:id/:onglet` | **Dossier professeur** (onglets en sous-routes) |
| Staff | Groupe « Plus » → « Paie » (suite) | `/admin/paie` | Tableau de bord paie du mois (suite) |
| Staff | Depuis Timesheets (fiche prof d'un mois) | lien « Dossier » | `/admin/professeurs/:id/documents?annee=&mois=` |

Navigation : aucun onglet principal ajouté (la barre mobile reste à 3-4 entrées). Raccourci depuis « Timesheets » vers le dossier du prof pour garder le trajet fin de mois.

## 4. Parcours

**Prof — nominal** : Plus/Moi → « Mes documents » → année courante dépliée → ligne « Septembre 2026 · Logiscool ASBL · 312,00 € · Signée le 03/10 » → « Télécharger » (PDF). **Alternatifs** : mois non signé → badge « À signer » + bouton « Signer » (renvoie vers Mon mois) ; plusieurs versions → la dernière en tête, anciennes repliées « 2 versions précédentes (remplacées) » ; « Tout télécharger 2026 » (zip, suite) ; aucun document → état vide.
**Directeur — nominal** : Professeurs → recherche → dossier → onglet *Documents* → filtrer année → télécharger/aperçu. **Alternatifs** : fin de mois : liste filtrée « Mois à régulariser » → ouvrir le dossier au bon mois ; document manquant → lien « Générer la fiche » (flux TS-01 existant) ; relance du prof à signer.
**Admin — nominal** : liste RH → colonnes/filtres → sélection → « Export CSV paie » ; contrôle annuel : dossier → « Zip de l'année » (journalisé). **Alternatifs** : contrat arrivant à échéance → ouvrir *Identité & contrat* → saisir date de sortie ; départ → « Archiver » (PROF-02), documents conservés et consultables.

## 5. Écran « Mes documents » (prof)

- En-tête : titre, sélecteur d'année (défaut = année en cours), résumé « 9 fiches signées en 2026 ».
- Bandeau orange si fiche(s) à signer (lien vers Mon mois).
- Liste groupée par **année → mois** (mois récents d'abord). Ligne : mois, employeur (badge couleur), total €, statut (`Signée` / `À signer` / `Remplacée`), date de signature, bouton **Télécharger**. Version multiple : ligne principale = version active ; « Versions précédentes » repliable (v1, v2…, motif de remplacement).
- Lien « Vérifier une signature » (page publique SIG-01 existante).
- Mobile : cartes empilées, une action principale (Télécharger) en pleine largeur ; filtre année en haut ; employeur sous le mois.
- Vide : « Vos fiches de défraiement signées apparaîtront ici après la validation de votre premier mois. » (+ lien Mon mois).
- Erreur : « Impossible de charger vos documents. Réessayer ». Téléchargement 404 : « Fichier introuvable, contactez la direction. »
- Le prof ne voit **que** ses propres documents ; aucun IBAN, aucun journal d'accès.

## 6. Dossier professeur (staff)

En-tête persistant : nom, photo, badge statut (Actif / Archivé), contrat, employeur du mois, indicateurs rouges (« 2 mois à régulariser », « IBAN manquant »), actions (Archiver…, Inviter). Onglets (barre défilante sur mobile) :

| Onglet | Contenu | Tranche |
|---|---|---|
| **Identité & contrat** | Coordonnées, type de contrat, date d'entrée/sortie, échéance, accès (invitation/connexion), IBAN masqué (« BE** **** 1234 », bouton « Afficher » → journalisé) | MVP (déplacement du contenu actuel) |
| **Rémunération** | Tarif courant + historique des périodes (créer/clôturer, sans trou ni chevauchement), employeur par mois | MVP (sortie de la liste) |
| **Documents signés** | Tableau année/mois : employeur, total, version, statut signature, date, Télécharger, aperçu ; filtres année/employeur/statut ; « Zip de l'année » | **MVP** |
| **Heures / mois** | Synthèse par mois (statut : brouillon/soumis/confirmé/généré, heures, €), lien vers l'encodage du mois (écran Timesheets existant) | MVP (lecture + liens) |
| **Historique d'accès** | Qui a consulté l'IBAN / téléchargé un PDF / exporté (`AccesDonneeSensible`, 12 mois), **admin seul** | Suite |
| **Pièces RH** | Contrat signé, pièce d'identité, avenants (nouveau stockage) | Suite |

## 7. Liste RH/paie (refonte de `/admin/professeurs`)

- Vue **tableau** sur desktop (cartes sur mobile) : Professeur · Contrat · Employeur(s) · Tarif courant · Entrée → Sortie/échéance · Mois à régulariser · Documents (n signés / n attendus) · Accès · Statut. Colonnes configurables, tri par colonne.
- Filtres : recherche nom/email ; statut (Actifs par défaut/Archivés/Tous) ; contrat ; employeur ; accès ; **« Mois à régulariser »** ; **« Documents manquants »** ; **« Contrat se terminant < 60 j »** ; **« Sans tarif / sans IBAN »**.
- Indicateurs (chips cliquables au-dessus, comptage serveur) : À régulariser · Documents manquants · Échéances · Données paie incomplètes.
- Actions groupées : envoyer invitations (existant), relancer signature, export CSV paie (sélection ou filtre), zip de documents (suite). Pas d'archivage/suppression groupés (PROF-02).
- Tarifs : l'édition quitte la liste (onglet Rémunération) ; la liste n'affiche que le tarif courant.
- Définition « à régulariser » (à valider, Q2) : mois clos avec heures non confirmées ou fiche non générée/non signée.

## 8. Vues mobiles, états, accessibilité

- Prof : « Mes documents » pensé mobile d'abord. Staff mobile : liste en cartes, dossier en onglets défilants, tableau du dossier → cartes ; zip/CSV réservés au desktop (bouton masqué, message « disponible sur ordinateur »).
- Vides : dossier sans document : « Aucune fiche générée pour [année]. » + « Voir les heures du mois » ; liste filtrée sans résultat : « Aucun professeur ne correspond » + « Réinitialiser ». Chargement : squelettes ; erreur : bandeau `role=alert` + « Réessayer ».
- Statuts toujours texte + couleur (jamais couleur seule) ; onglets `role=tablist` ; tableau avec en-têtes `scope` ; focus rendu après modales.

## 9. Droits et RGPD

| Donnée | Prof | Directeur | Admin |
|---|---|---|---|
| Ses documents signés | Oui (siens) | Oui (tous) | Oui |
| Téléchargement PDF | Oui (journalisé) | Oui (journalisé) | Oui (journalisé) |
| IBAN en clair | Non (le sien : saisie, lecture masquée) | Masqué (reco) | Oui, journalisé |
| Journal d'accès | Non | Non | Oui |
| Export zip/CSV | Non | Zip dossier | Zip + CSV paie |

- Toute lecture IBAN, téléchargement PDF et export zip passe par `JournalAccesService` ; ajouter `EXPORT_CSV_PAIE`. Rétention du journal 12 mois (existant).
- Un export de plusieurs professeurs enregistre **une ligne par professeur**.
- CSV paie : jamais d'IBAN complet par défaut (option admin explicite, journalisée).
- Documents d'un prof archivé : consultables par le staff ; **non supprimables** (alignement PROF-02 cas C). Conservation légale à confirmer (Q4). Droit d'accès du prof : « Mes documents » + zip annuel (suite).
- Autorisation côté backend (policy) : `prof->user_id === user->id` ou staff ; le front ne décide de rien.

## 10. Exports

- **Zip par professeur/année** : un PDF par mois (dernière version signée) + `index.csv` ; nom `dossier-paie-NOM-2026.zip` ; MVP = staff, depuis l'onglet Documents. Version prof = suite.
- **CSV paie** (mois ou période) : prof, employeur, mois, heures, tarif, total €, statut fiche, statut signature, contrat ; séparateur `;`, UTF-8 BOM (Excel BE).
- Zip lot mensuel existant conservé (accès depuis Timesheets).

## 11. Découpage

**MVP — tranche 1 (« Documents »)** : API `GET /mes-documents` + `GET /professeurs/{id}/documents` (consolidé, toutes années, paginé par année, avec statut signature/version) ; écran **Mes documents** ; onglets du dossier `/admin/professeurs/:id` (Identité & contrat, Rémunération, **Documents signés**, Heures/mois) ; lien depuis Timesheets ; zip annuel par professeur (staff) ; journalisation ; tests backend (droits prof A ≠ prof B) + front.
**Tranche 2 (liste RH/paie)** : tableau + colonnes + filtres + chips d'indicateurs, « mois à régulariser », documents manquants, échéance de contrat, CSV paie, actions groupées.
**Suite** : tableau de bord `/admin/paie`, historique d'accès (UI), pièces RH, zip côté prof, rappels automatiques d'échéance, NISS/adresse.

## 12. Écrans à maquetter

1. Mes documents (mobile + desktop) : cas nominal, avec « À signer », vide.
2. Dossier professeur : en-tête + onglet Documents signés (desktop/mobile).
3. Dossier : onglets Identité & contrat et Rémunération.
4. Liste RH/paie : tableau + chips + filtres (desktop) et cartes (mobile).
5. Modale zip annuel (confirmation + journalisation).

## 13. Questions ouvertes (reco entre parenthèses)

1. **Qui voit l'IBAN en clair** : admin seul (reco) ou direction aussi ?
2. **Définition de « mois à régulariser »** : heures non confirmées, fiche non générée, fiche non signée — lesquels comptent ? (les trois, avec détail au survol)
3. **Prof : peut-il télécharger tout son historique en zip** dès la tranche 1 ou lecture/PDF unitaire suffit ? (suite)
4. **Durée de conservation** des documents de paie (7 ans ?) et sort des signatures anonymisées après départ ?
5. **Pièces RH et champs légaux** (NISS, adresse, contrat signé) : à gérer dans l'outil (suite) ou hors outil (secrétariat social) ?
