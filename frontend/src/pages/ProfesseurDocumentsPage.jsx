import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import client from '../api/client';
import { AdminPageHeader, AdminPageContent } from '../components/AdminPageLayout';
import DocumentsPaieListe from '../components/documents/DocumentsPaieListe';
import ProfesseurOnglets from '../components/professeurs/ProfesseurOnglets';

/** PAIE-01 : onglet « Documents signés » du dossier d'un professeur (staff). */
export default function ProfesseurDocumentsPage() {
  const { id } = useParams();
  const [professeur, setProfesseur] = useState(null);

  useEffect(() => {
    client.get(`/professeurs/${id}`).then((res) => setProfesseur(res.data)).catch(() => setProfesseur(null));
  }, [id]);

  return (
    <>
      <AdminPageHeader
        icon="👨‍🏫"
        title={professeur ? `${professeur.prenom} ${professeur.nom}` : 'Dossier du professeur'}
        description={professeur?.statut === 'actif' ? 'Actif' : professeur ? 'Archivé · documents conservés' : undefined}
      />
      <AdminPageContent>
        <ProfesseurOnglets id={id} />
        <DocumentsPaieListe professeurId={id} />
      </AdminPageContent>
    </>
  );
}
