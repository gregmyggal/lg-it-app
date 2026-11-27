import { AdminPageHeader, AdminPageContent } from '../components/AdminPageLayout';
import DocumentsPaieListe from '../components/documents/DocumentsPaieListe';

/** PAIE-01 : « Mes documents » — fiches de défraiement signées du professeur connecté, toutes années. */
export default function MesDocumentsPage() {
  return (
    <>
      <AdminPageHeader icon="📄" title="Mes documents" description="Vos fiches de défraiement et leur signature" />
      <AdminPageContent>
        <DocumentsPaieListe />
      </AdminPageContent>
    </>
  );
}
