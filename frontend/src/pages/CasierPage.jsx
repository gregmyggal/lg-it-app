import { useCallback, useEffect, useRef, useState } from 'react';
import { ajouterMonFichier, entrerCode, horsListe, identifier, nomImage, reprendreMonFichier, retirerMonFichier } from '../hooks/useCasier';
import { getErrorMessage, getStatus } from '../api/errors';

const AVERTIR_MS = 105000;
const INACTIF_MS = 120000;

const gros = { minHeight: 60, width: '100%', fontSize: 19, marginTop: 12 };
const grille = { display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(110px, 1fr))', gap: 10 };
const tuile = { minHeight: 90, fontSize: 16, display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center' };

/** Travaux rangés par séance, dans l'ordre reçu (les plus récents d'abord) : « Aujourd'hui », « La semaine dernière », puis la date. */
function parSeance(fichiers) {
  const aujourdhui = new Date().toLocaleDateString('en-CA', { timeZone: 'Europe/Brussels' });
  const groupes = new Map();
  fichiers.forEach((f) => {
    let titre = "Aujourd'hui";
    if (!f.de_cette_seance && f.date !== aujourdhui) {
      const jours = Math.round((Date.parse(aujourdhui) - Date.parse(f.date)) / 86400000);
      titre = jours <= 7 ? 'La semaine dernière' : `Le ${new Date(`${f.date}T12:00:00`).toLocaleDateString('fr-BE', { day: 'numeric', month: 'long' })}`;
    }
    if (!groupes.has(titre)) groupes.set(titre, []);
    groupes.get(titre).push(f);
  });
  return [...groupes.entries()];
}

function Picto({ children }) {
  return <span aria-hidden="true" style={{ display: 'block', fontSize: 34 }}>{children}</span>;
}

/**
 * DEP-02 — casier des enfants (public, PC de classe). Rien n'est mémorisé dans le navigateur ; aucun partage possible.
 * Écrans : code → prénom → 2 images secrètes → casier. Retour aux prénoms après 2 minutes d'inactivité.
 */
export default function CasierPage() {
  const [ecran, setEcran] = useState('code'); // code | qui | horsListe | images | casier | ferme
  const [classe, setClasse] = useState(null); // { jeton, enfants, images, extensions }
  const [enfant, setEnfant] = useState(null);
  const [casier, setCasier] = useState(null); // { jeton, prenom, avatar, fichiers }
  const [code, setCode] = useState('');
  const [prenom, setPrenom] = useState('');
  const [choix, setChoix] = useState([]);
  const [message, setMessage] = useState(null);
  const [succes, setSucces] = useState(false);
  const [occupe, setOccupe] = useState(false);
  const [envoi, setEnvoi] = useState(false);
  const [bientot, setBientot] = useState(false);
  const fichierRef = useRef(null);

  const versLesPrenoms = useCallback(() => {
    setEcran('qui');
    setCasier(null);
    setEnfant(null);
    setChoix([]);
    setPrenom('');
    setMessage(null);
    setSucces(false);
    setBientot(false);
  }, []);

  useEffect(() => {
    if (!['images', 'horsListe', 'casier'].includes(ecran) || occupe) return undefined;
    let avertir;
    let fermer;
    const relancer = () => {
      clearTimeout(avertir);
      clearTimeout(fermer);
      setBientot(false);
      avertir = setTimeout(() => setBientot(true), AVERTIR_MS);
      fermer = setTimeout(versLesPrenoms, INACTIF_MS);
    };
    const evenements = ['pointerdown', 'keydown'];
    evenements.forEach((e) => window.addEventListener(e, relancer));
    relancer();
    return () => {
      clearTimeout(avertir);
      clearTimeout(fermer);
      evenements.forEach((e) => window.removeEventListener(e, relancer));
    };
  }, [ecran, occupe, versLesPrenoms]);

  async function agir(action) {
    setOccupe(true);
    setMessage(null);
    try {
      await action();
    } catch (err) {
      if (getStatus(err) === 410) {
        setCasier(null);
        setClasse(null);
        setCode('');
        setEcran('ferme');
      } else {
        setMessage(getErrorMessage(err, 'Ça n\'a pas marché. Appelle ton professeur.'));
        if (err.response?.data?.bloque) setChoix([]);
      }
    } finally {
      setOccupe(false);
    }
  }

  const validerCode = (e) => {
    e.preventDefault();
    agir(async () => {
      setClasse(await entrerCode(code));
      setEcran('qui');
    });
  };

  function ouvrirCasier(donnees) {
    setCasier(donnees);
    setEcran('casier');
  }

  function choisirImage(cle) {
    if (choix.includes(cle)) return setChoix(choix.filter((c) => c !== cle));
    const suivant = [...choix, cle];
    setChoix(suivant);
    if (suivant.length === 2) {
      agir(async () => {
        try {
          ouvrirCasier(await identifier(classe.jeton, enfant.id, suivant));
          // Les images sont désormais choisies : la prochaine fois, on les demande.
          setClasse((c) => ({ ...c, enfants: c.enfants.map((x) => (x.id === enfant.id ? { ...x, premiere_fois: false } : x)) }));
        } finally {
          setChoix([]);
        }
      });
    }
    return undefined;
  }

  function ajouter(e) {
    const fichier = e.target.files[0];
    e.target.value = '';
    if (!fichier) return;
    setSucces(false);
    setEnvoi(true);
    agir(async () => {
      const ajoute = await ajouterMonFichier(casier.jeton, fichier);
      setCasier((c) => ({ ...c, fichiers: [ajoute, ...c.fichiers] }));
      setSucces(true);
    }).finally(() => setEnvoi(false));
  }

  const retirer = (f) =>
    agir(async () => {
      await retirerMonFichier(casier.jeton, f.id);
      setCasier((c) => ({ ...c, fichiers: c.fichiers.filter((x) => x.id !== f.id) }));
      setSucces(false);
    });

  const reprendre = (f) => agir(() => reprendreMonFichier(casier.jeton, f));

  return (
    <div className="card" lang="fr" style={{ maxWidth: 560, margin: '24px auto', textAlign: 'center' }}>
      {bientot && (
        <div role="alert">
          <p>Tu es encore là ? Je vais refermer ton casier.</p>
          <button type="button" className="btn" style={gros}>Je suis là</button>
        </div>
      )}
      {message && <p role="alert" style={{ fontSize: 17, fontWeight: 700 }}>{message}</p>}

      {ecran === 'code' && (
        <form onSubmit={validerCode}>
          <h1><label htmlFor="casier-code">Tape le code du tableau</label></h1>
          <input
            id="casier-code"
            inputMode="numeric"
            autoComplete="off"
            maxLength={6}
            value={code}
            onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))}
            style={{ fontSize: 40, letterSpacing: 10, textAlign: 'center', width: '100%', boxSizing: 'border-box', minHeight: 70 }}
          />
          <button type="submit" className="btn" style={gros} disabled={code.length !== 6 || occupe}>C'est parti</button>
        </form>
      )}

      {ecran === 'qui' && classe && (
        <>
          <h1>Qui es-tu ?</h1>
          <div style={grille}>
            {classe.enfants.map((x) => (
              <button
                key={x.id}
                type="button"
                className="btn"
                style={tuile}
                onClick={() => {
                  setMessage(x.bloque ? 'Demande à ton professeur de t\'aider.' : null);
                  if (x.bloque) return;
                  setEnfant(x);
                  setEcran('images');
                }}
              >
                <Picto>{x.avatar}</Picto>
                {x.prenom}
              </button>
            ))}
          </div>
          <button type="button" className="btn" style={gros} onClick={() => { setMessage(null); setEcran('horsListe'); }}>Je ne suis pas dans la liste</button>
          {/* La liste date de l'entrée du code : ceci la recharge (nouvel enfant, images réinitialisées). */}
          <button type="button" className="btn" style={{ marginTop: 12 }} disabled={occupe} onClick={() => agir(async () => setClasse(await entrerCode(code)))}>Rafraîchir la liste</button>
        </>
      )}

      {ecran === 'horsListe' && (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            agir(async () => ouvrirCasier(await horsListe(classe.jeton, prenom)));
          }}
        >
          <h1><label htmlFor="casier-prenom">Écris ton prénom</label></h1>
          <input id="casier-prenom" autoComplete="off" maxLength={40} value={prenom} onChange={(e) => setPrenom(e.target.value)} style={{ fontSize: 24, width: '100%', boxSizing: 'border-box', minHeight: 60 }} />
          <button type="submit" className="btn" style={gros} disabled={!prenom.trim() || occupe}>Continuer</button>
          <button type="button" className="btn" style={gros} onClick={versLesPrenoms}>Retour</button>
        </form>
      )}

      {ecran === 'images' && enfant && (
        <>
          <h1>{enfant.premiere_fois ? 'Choisis 2 images secrètes' : 'Montre tes 2 images secrètes'} {enfant.avatar}</h1>
          {enfant.premiere_fois && <p>Retiens-les bien !</p>}
          <div style={grille}>
            {Object.entries(classe.images).map(([cle, emoji]) => (
              <button key={cle} type="button" className="btn" aria-pressed={choix.includes(cle)} disabled={occupe} onClick={() => choisirImage(cle)} style={{ ...tuile, outline: choix.includes(cle) ? '4px solid var(--c-primary, #2563eb)' : undefined }}>
                <Picto>{emoji}</Picto>
                {nomImage(cle)}
              </button>
            ))}
          </div>
          <button type="button" className="btn" style={gros} onClick={versLesPrenoms}>Ce n'est pas moi</button>
        </>
      )}

      {ecran === 'casier' && casier && (
        <>
          <h1>Le casier de {casier.prenom} {casier.avatar}</h1>
          <p>Pas de photo de toi ni des copains.</p>
          <input ref={fichierRef} type="file" accept={classe.extensions.map((x) => `.${x}`).join(',')} onChange={ajouter} style={{ display: 'none' }} />
          <button type="button" className="btn" style={gros} disabled={occupe} onClick={() => fichierRef.current?.click()}>＋ Ajouter mon travail</button>
          <div role="status" aria-live="polite">
            {envoi && <p>J'envoie ton travail… Ne ferme pas la page.</p>}
            {succes && !envoi && <p style={{ fontSize: 20, fontWeight: 700 }}>✅ C'est bien arrivé ! Ton professeur va le regarder.</p>}
          </div>
          {!casier.fichiers.some((f) => f.de_cette_seance) && <p>📂 Ton casier est vide pour aujourd'hui.</p>}
          {parSeance(casier.fichiers).map(([titre, liste]) => (
            <section key={titre} aria-label={titre} style={{ textAlign: 'left' }}>
              <h2 style={{ fontSize: 17, margin: '16px 0 4px' }}>{titre}</h2>
              <ul style={{ listStyle: 'none', margin: 0, padding: 0 }}>
                {liste.map((f) => (
                  <li key={f.id} style={{ display: 'flex', gap: 12, justifyContent: 'space-between', alignItems: 'center', padding: '8px 0' }}>
                    <span style={{ overflowWrap: 'anywhere' }}>{f.verifie ? '✓ ' : ''}{f.nom}</span>
                    {f.de_cette_seance && !f.verifie && <button type="button" className="btn" style={{ minHeight: 44 }} disabled={occupe} onClick={() => retirer(f)} aria-label={`Retirer ${f.nom}`}>Retirer</button>}
                    {!f.de_cette_seance && <button type="button" className="btn" style={{ minHeight: 44 }} disabled={occupe} onClick={() => reprendre(f)} aria-label={`Reprendre ${f.nom}`}>Reprendre</button>}
                  </li>
                ))}
              </ul>
            </section>
          ))}
          <button type="button" className="btn" style={gros} disabled={occupe} onClick={versLesPrenoms}>J'ai fini</button>
        </>
      )}

      {ecran === 'ferme' && (
        <>
          <h1>🔒 Le dépôt est fermé</h1>
          <p>À bientôt, pendant ta prochaine activité !</p>
          <button type="button" className="btn" style={gros} onClick={() => { setMessage(null); setEcran('code'); }}>J'ai un code</button>
        </>
      )}
    </div>
  );
}
