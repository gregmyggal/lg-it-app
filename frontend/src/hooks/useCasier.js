import client from '../api/client';
import { useApiQuery } from './useApiQuery';

/** DEP-02 : casier des enfants (public) et gestion par les adultes. Le jeton enfant ne vit qu'en mémoire. */

/** Nom lisible d'une image secrète (les clés du serveur n'ont pas d'accents). */
export const nomImage = (cle) => ({ fusee: 'fusée', arc_en_ciel: 'arc-en-ciel', etoile: 'étoile', velo: 'vélo' })[cle] || cle;

const entetes = (jeton) => ({ headers: { 'X-Casier-Jeton': jeton } });

export const entrerCode = (code) => client.post('/public/casier/code', { code }).then((r) => r.data.data);
export const identifier = (jeton, enfantId, images) => client.post('/public/casier/identifier', { enfant_id: enfantId, images }, entetes(jeton)).then((r) => r.data.data);
export const horsListe = (jeton, prenom) => client.post('/public/casier/hors-liste', { prenom }, entetes(jeton)).then((r) => r.data.data);
export const retirerMonFichier = (jeton, id) => client.delete(`/public/casier/fichiers/${id}`, entetes(jeton));
/** « Reprendre » : téléchargement avec le jeton (un lien direct ne l'enverrait pas). */
export async function reprendreMonFichier(jeton, fichier) {
  const res = await client.get(`/public/casier/fichiers/${fichier.id}`, { ...entetes(jeton), responseType: 'blob' });
  const url = URL.createObjectURL(res.data);
  const a = document.createElement('a');
  a.href = url;
  a.download = fichier.nom;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}
export function ajouterMonFichier(jeton, fichier) {
  const formData = new FormData();
  formData.append('fichier', fichier);
  return client.post('/public/casier/fichiers', formData, entetes(jeton)).then((r) => r.data.data);
}

/** `{ seance, code, nb_deposants, nb_hors_liste, enfants, images }` */
export function useDepotEnfants(classeId) {
  return useApiQuery(() => client.get(`/classes/${classeId}/depot/enfants`).then((r) => r.data.data), [classeId], { enabled: Boolean(classeId) });
}

const base = (classeId) => `/classes/${classeId}/depot`;
export const ouvrirDepot = (classeId) => client.post(`${base(classeId)}/ouverture`);
export const fermerDepot = (classeId) => client.delete(`${base(classeId)}/ouverture`);
export const ajouterEnfants = (classeId, prenoms) => client.post(`${base(classeId)}/enfants`, { prenoms });
export const retirerEnfant = (classeId, id) => client.delete(`${base(classeId)}/enfants/${id}`);
export const reinitialiserImages = (classeId, id, images) => client.post(`${base(classeId)}/enfants/${id}/reinitialiser`, images ? { images } : {});
/** DEP-03 (direction) : aperçu puis suppression des espaces enfants. */
export function useEspaces(classeId, enabled = true) {
  return useApiQuery(() => apercuEspaces(classeId), [classeId], { enabled: enabled && Boolean(classeId) });
}
export const apercuEspaces = (classeId) => client.get(`${base(classeId)}/espaces`).then((r) => r.data.data);
export const supprimerEspace = (classeId, enfantId) => client.delete(`${base(classeId)}/espaces/${enfantId}`);
export const supprimerEspaces = (classeId) => client.delete(`${base(classeId)}/espaces`).then((r) => r.data.data);
export const apercuEspacesAnnee = (anneeId) => client.get(`/annees-scolaires/${anneeId}/espaces`).then((r) => r.data.data);
export const supprimerEspacesAnnee = (anneeId) => client.delete(`/annees-scolaires/${anneeId}/espaces`).then((r) => r.data.data);
/** `sansCasier` : choix explicite « visiteur » ; sinon le serveur ignore les travaux sans enfant. */
export const verifierFichiers = (classeId, ids, sansCasier = false) =>
  client.post(`${base(classeId)}/fichiers/verifier`, { fichier_ids: ids, sans_casier: sansCasier });
/** `choix` : `{ enfant_id }` ou `{ nouveau_prenom }`, avec `aussi` : autres fichiers du même prénom. */
export const attribuerFichier = (classeId, id, choix) => client.patch(`${base(classeId)}/fichiers/${id}`, choix);
