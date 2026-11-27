import { AdminPageHeader } from '../AdminPageLayout';

/** PAIE-01 : en-tête commun aux quatre onglets du dossier professeur (nom, contrat, e-mail, statut). */
export default function ProfesseurEntete({ professeur }) {
  if (!professeur) return <AdminPageHeader icon="👨‍🏫" title="Dossier du professeur" />;
  const contrat = professeur.type_contrat ? professeur.type_contrat.charAt(0).toUpperCase() + professeur.type_contrat.slice(1) : null;
  return (
    <AdminPageHeader
      icon="👨‍🏫"
      title={`${professeur.prenom} ${professeur.nom}`}
      description={[contrat, professeur.email].filter(Boolean).join(' · ')}
      badge={professeur.statut === 'actif' ? '✅ Actif' : '🗄️ Archivé · documents conservés'}
    />
  );
}
