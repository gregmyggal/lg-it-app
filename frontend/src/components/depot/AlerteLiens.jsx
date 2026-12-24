import Banner from '../ui/Banner';

/** DEP-03 : prévient que des liens parents actifs perdront des fichiers. */
export default function AlerteLiens({ apercu }) {
  const n = apercu?.nb_liens_touches || 0;
  if (n === 0) return null;
  const d = apercu.nb_liens_desactives;
  return (
    <Banner tone="warning">
      <strong>{n} lien{n > 1 ? 's' : ''} parent{n > 1 ? 's' : ''} actif{n > 1 ? 's' : ''}</strong> perdr{n > 1 ? 'ont' : 'a'} des fichiers
      {d > 0 ? `, dont ${d} ${d > 1 ? 'seront désactivés' : 'sera désactivé'}` : ''}. Les fichiers déjà téléchargés par les parents ne sont pas concernés.
    </Banner>
  );
}
