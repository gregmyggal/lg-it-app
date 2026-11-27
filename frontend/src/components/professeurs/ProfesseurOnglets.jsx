import { NavLink } from 'react-router-dom';
import { ADMIN_COLORS, ADMIN_SPACING } from '../../styles/AdminDesignSystem';

/** PAIE-01 : onglets du dossier professeur (barre défilante sur mobile). */
export default function ProfesseurOnglets({ id }) {
  const onglets = [
    { to: `/admin/professeurs/${id}`, label: 'Identité & contrat', end: true },
    { to: `/admin/professeurs/${id}/tarifs`, label: 'Rémunération' },
    { to: `/admin/professeurs/${id}/documents`, label: 'Documents signés' },
    { to: `/admin/professeurs/${id}/heures`, label: 'Heures / mois' },
  ];
  return (
    <nav aria-label="Dossier du professeur" style={{ display: 'flex', gap: 2, overflowX: 'auto', borderBottom: `1px solid ${ADMIN_COLORS.border}`, marginBottom: ADMIN_SPACING.lg }}>
      {onglets.map((o) => (
        <NavLink
          key={o.to}
          to={o.to}
          end={o.end}
          style={({ isActive }) => ({
            padding: '10px 14px',
            minHeight: 44,
            whiteSpace: 'nowrap',
            textDecoration: 'none',
            fontWeight: isActive ? 700 : 500,
            color: isActive ? ADMIN_COLORS.primary : ADMIN_COLORS.textSecondary,
            borderBottom: isActive ? `2px solid ${ADMIN_COLORS.primary}` : '2px solid transparent',
          })}
        >
          {o.label}
        </NavLink>
      ))}
    </nav>
  );
}
