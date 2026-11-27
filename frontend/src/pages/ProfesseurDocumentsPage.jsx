import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import client from '../api/client';
import { AdminPageContent } from '../components/AdminPageLayout';
import DocumentsPaieListe from '../components/documents/DocumentsPaieListe';
import ProfesseurEntete from '../components/professeurs/ProfesseurEntete';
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
      <ProfesseurEntete professeur={professeur} />
      <AdminPageContent>
        <ProfesseurOnglets id={id} />
        <DocumentsPaieListe professeurId={id} />
      </AdminPageContent>
    </>
  );
}
