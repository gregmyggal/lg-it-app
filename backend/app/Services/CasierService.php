<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\ClasseEnfant;
use App\Models\CourseSession;
use App\Models\DepotEspace;
use App\Models\DepotFichier;
use App\Models\DepotOuverture;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** DEP-02 T2 : code d'activité, identification des enfants et dépôt dans leur casier. */
class CasierService
{
    public const FICHIERS_PAR_SEANCE = 5;

    public function __construct(private readonly DepotService $depot) {}

    // --- Côté adultes ---

    public function seanceEnCours(Classe $classe): ?CourseSession
    {
        return $classe->sessionsActives()->whereDate('date', now('Europe/Brussels')->toDateString())->orderBy('heure_debut')->get()
            ->first(fn (CourseSession $s) => DepotOuverture::enCours($s));
    }

    /** Ouvre (ou rouvre avec un nouveau code) le dépôt de la séance en cours. */
    public function ouvrir(Classe $classe, User $auteur): DepotOuverture
    {
        $session = $this->seanceEnCours($classe);
        if ($session === null || $classe->statut === Classe::STATUT_ARCHIVEE) {
            throw ValidationException::withMessages(['seance' => 'Le dépôt ne s\'ouvre que pendant une séance.']);
        }

        do {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (DepotOuverture::where('code_hash', $this->hashCode($code))->whereNull('ferme_le')->whereDate('updated_at', today())->exists());

        return DepotOuverture::updateOrCreate(['course_session_id' => $session->id], [
            'code_hash' => $this->hashCode($code),
            'code_chiffre' => Crypt::encryptString($code),
            'ferme_le' => null,
            'ouvert_par' => $auteur->id,
        ]);
    }

    public function code(DepotOuverture $ouverture): string
    {
        return Crypt::decryptString($ouverture->code_chiffre);
    }

    /** @param  array<int, string>  $prenoms */
    public function ajouter(Classe $classe, array $prenoms): void
    {
        DB::transaction(function () use ($classe, $prenoms) {
            $avatars = array_keys(config('depot.avatars'));
            foreach ($prenoms as $prenom) {
                $pris = ClasseEnfant::where('classe_id', $classe->id)->pluck('avatar')->countBy();
                // L'avatar le moins utilisé de la classe : deux « Léa » n'ont jamais le même tant qu'il en reste.
                $avatar = collect($avatars)->sortBy(fn ($a) => $pris->get($a, 0))->first();
                ClasseEnfant::create(['classe_id' => $classe->id, 'prenom' => $prenom, 'avatar' => $avatar]);
            }
        });
    }

    /** Sans images : l'enfant les choisira à sa prochaine visite. Dans les deux cas, le blocage est levé. */
    public function reinitialiser(ClasseEnfant $enfant, ?array $images): void
    {
        $enfant->update(['images_hash' => $images === null ? null : Hash::make($this->paire($images)), 'echecs' => 0]);
    }

    // --- Côté enfant ---

    public function ouvertureDuCode(string $code): ?DepotOuverture
    {
        return DepotOuverture::where('code_hash', $this->hashCode($code))->whereNull('ferme_le')
            ->with('session.classe')->get()->first(fn (DepotOuverture $o) => $o->active());
    }

    public function jeton(DepotOuverture $ouverture, ?ClasseEnfant $enfant = null, ?string $prenom = null): string
    {
        return Crypt::encryptString(json_encode([
            'o' => $ouverture->id,
            'c' => $ouverture->code_hash,
            'e' => $enfant?->id,
            'i' => $enfant ? hash('sha256', (string) $enfant->images_hash) : null,
            'p' => $prenom,
        ]));
    }

    /** @return array{ouverture: DepotOuverture, enfant: ?ClasseEnfant, prenom: ?string}|null null dès que le dépôt n'est plus actif */
    public function lire(?string $jeton): ?array
    {
        try {
            $d = json_decode(Crypt::decryptString((string) $jeton), true);
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return null;
        }
        $ouverture = DepotOuverture::with('session.classe')->find($d['o'] ?? 0);
        if ($ouverture === null || ! $ouverture->active() || ! hash_equals($ouverture->code_hash, (string) $d['c'])) {
            return null;
        }
        $enfant = null;
        if (($d['e'] ?? null) !== null) {
            $enfant = ClasseEnfant::where('classe_id', $ouverture->session->classe_id)->find($d['e']);
            if ($enfant === null || $enfant->bloque() || ! hash_equals(hash('sha256', (string) $enfant->images_hash), (string) $d['i'])) {
                return null;
            }
        }

        return ['ouverture' => $ouverture, 'enfant' => $enfant, 'prenom' => $d['p'] ?? null];
    }

    /** Vrai si les images sont les bonnes (ou les enregistre à la première visite) ; compte les échecs. */
    public function identifier(ClasseEnfant $enfant, array $images): bool
    {
        return DB::transaction(function () use ($enfant, $images) {
            $enfant->setRawAttributes(ClasseEnfant::whereKey($enfant->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            if ($enfant->bloque()) {
                return false;
            }
            if ($enfant->images_hash === null) {
                $enfant->update(['images_hash' => Hash::make($this->paire($images)), 'echecs' => 0]);

                return true;
            }
            $ok = Hash::check($this->paire($images), $enfant->images_hash);
            $enfant->update(['echecs' => $ok ? 0 : $enfant->echecs + 1]);

            return $ok;
        });
    }

    /** Tous les travaux de l'enfant dans cette classe, les plus récents d'abord (jamais ceux d'un autre ; rien pour « hors liste »). */
    public function fichiers(array $acces)
    {
        if ($acces['enfant'] === null) {
            return collect();
        }

        return DepotFichier::where('enfant_id', $acces['enfant']->id)
            ->whereHas('espace', fn ($q) => $q->where('classe_id', $acces['ouverture']->session->classe_id))
            ->with('espace.session')->get()
            ->sortByDesc(fn (DepotFichier $f) => [$f->espace->session?->date->toDateString(), $f->id])->values();
    }

    public function deposer(array $acces, UploadedFile $fichier): DepotFichier
    {
        $session = $acces['ouverture']->session;
        $enfant = $acces['enfant'];
        $libelle = $enfant ? $enfant->libelle() : '❓ '.$acces['prenom'];

        return $this->depot->deposerPourEnfant($session, $fichier, $libelle, $enfant, self::FICHIERS_PAR_SEANCE);
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function paire(array $images): string
    {
        $images = array_values($images);
        sort($images);

        return implode('+', $images);
    }
}
