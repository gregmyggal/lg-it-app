import { useCallback, useEffect, useState } from 'react';
import client from '../api/client';

/**
 * PAIE-01 : documents de paie consolidés. Sans `professeurId` : « Mes documents » du professeur connecté ;
 * avec : dossier d'un professeur (staff). `annee` null = année la plus récente connue du serveur.
 */
export function useDocumentsPaie(professeurId, annee) {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  const charger = useCallback(async () => {
    setLoading(true);
    try {
      const url = professeurId ? `/professeurs/${professeurId}/documents` : '/mes-documents';
      const res = await client.get(url, { params: annee ? { annee } : {} });
      setData(res.data);
      setError(null);
    } catch {
      setError('Impossible de charger les documents.');
    } finally {
      setLoading(false);
    }
  }, [professeurId, annee]);

  useEffect(() => {
    charger();
  }, [charger]);

  return { data, loading, error, recharger: charger };
}

/** Staff : zip de l'année (dernière version de chaque mois + index.csv). */
export function telechargerZipAnnuel(professeurId, annee) {
  return client.get(`/professeurs/${professeurId}/documents/zip`, { params: { annee }, responseType: 'blob' }).then((res) => res.data);
}
