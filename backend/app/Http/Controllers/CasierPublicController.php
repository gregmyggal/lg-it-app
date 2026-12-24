<?php

namespace App\Http\Controllers;

use App\Models\ClasseEnfant;
use App\Models\DepotFichier;
use App\Services\CasierService;
use App\Services\DepotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * DEP-02 T2 : casier des enfants, sans compte. Chaque requête revérifie que l'activité est en cours.
 * Aucune route de partage ni d'envoi n'existe côté enfant. Jamais de 401 : le front n'a pas de session à fermer.
 */
class CasierPublicController extends Controller
{
    private const EN_TETES = ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store, private'];

    public const ECHECS_CODE_MAX = 30;

    private const CODE_REFUSE = 'Ce code ne marche pas. Regarde le tableau ou appelle ton professeur.';

    public function __construct(private readonly CasierService $casiers, private readonly DepotService $depot) {}

    public function code(Request $request): JsonResponse
    {
        // Seuls les échecs comptent : toute la classe partage la même adresse IP.
        $cle = 'casier-code:'.$request->ip();
        if (RateLimiter::tooManyAttempts($cle, self::ECHECS_CODE_MAX)) {
            return $this->reponse(['message' => 'Trop d\'essais. Appelle ton professeur.'], 429);
        }
        $code = preg_replace('/\D/', '', (string) $request->input('code'));
        $ouverture = strlen($code) === 6 ? $this->casiers->ouvertureDuCode($code) : null;
        if ($ouverture === null) {
            RateLimiter::hit($cle, 600);

            return $this->reponse(['message' => self::CODE_REFUSE], 422);
        }

        $enfants = ClasseEnfant::where('classe_id', $ouverture->session->classe_id)->orderBy('prenom')->orderBy('id')->get();

        return $this->reponse(['data' => [
            'jeton' => $this->casiers->jeton($ouverture),
            'enfants' => $enfants->map(fn (ClasseEnfant $e) => [
                'id' => $e->id, 'prenom' => $e->prenom, 'avatar' => config('depot.avatars')[$e->avatar] ?? '',
                'premiere_fois' => $e->images_hash === null, 'bloque' => $e->bloque(),
            ]),
            'images' => config('depot.images'),
            'extensions' => config('depot.types_enfant'),
        ]]);
    }

    public function identifier(Request $request): JsonResponse
    {
        $acces = $this->casiers->lire($request->header('X-Casier-Jeton'));
        if ($acces === null) {
            return $this->ferme();
        }
        $donnees = $request->validate([
            'enfant_id' => ['required', 'integer'],
            'images' => ['required', 'array', 'size:2'],
            'images.*' => ['distinct', Rule::in(array_keys(config('depot.images')))],
        ], ['images.*' => 'Choisis 2 images différentes.']);
        $enfant = ClasseEnfant::where('classe_id', $acces['ouverture']->session->classe_id)->findOrFail($donnees['enfant_id']);

        if (! $this->casiers->identifier($enfant, $donnees['images'])) {
            $bloque = $enfant->bloque();

            return $this->reponse(['message' => $bloque ? 'Demande à ton professeur de t\'aider.' : 'Ce ne sont pas tes images. Essaie encore.', 'bloque' => $bloque], 422);
        }

        return $this->casier(['ouverture' => $acces['ouverture'], 'enfant' => $enfant, 'prenom' => null], $this->casiers->jeton($acces['ouverture'], $enfant));
    }

    public function horsListe(Request $request): JsonResponse
    {
        $acces = $this->casiers->lire($request->header('X-Casier-Jeton'));
        if ($acces === null) {
            return $this->ferme();
        }
        $request->merge(['prenom' => trim((string) $request->input('prenom'))]);
        $prenom = $request->validate(['prenom' => ['required', 'string', 'max:40']], ['prenom.*' => 'Écris ton prénom.'])['prenom'];

        return $this->casier(['ouverture' => $acces['ouverture'], 'enfant' => null, 'prenom' => $prenom], $this->casiers->jeton($acces['ouverture'], null, $prenom));
    }

    public function deposer(Request $request): JsonResponse
    {
        $acces = $this->acces($request);
        if ($acces === null) {
            return $this->ferme();
        }
        $request->validate(['fichier' => ['required', 'file']], ['fichier.*' => 'Ce fichier ne passe pas. Choisis ton projet ou une image de ton jeu.']);
        $fichier = $this->casiers->deposer($acces, $request->file('fichier'));

        return $this->reponse(['data' => $this->presenter($fichier, $acces)], 201);
    }

    /** « Reprendre » : l'enfant récupère un de ses travaux, pendant une activité seulement. Toujours en pièce jointe. */
    public function telecharger(Request $request, int $fichier): StreamedResponse|JsonResponse
    {
        $acces = $this->acces($request);
        if ($acces === null) {
            return $this->ferme();
        }
        $modele = $this->casiers->fichiers($acces)->firstWhere('id', $fichier);
        abort_unless($modele !== null && $this->depot->disque()->exists($modele->chemin), 404);

        return $this->depot->disque()->download($modele->chemin, $modele->nom_original, self::EN_TETES + [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** L'enfant ne retire que son fichier de la séance en cours, pas encore vérifié. */
    public function retirer(Request $request, int $fichier): JsonResponse
    {
        $acces = $this->acces($request);
        if ($acces === null) {
            return $this->ferme();
        }
        $modele = $this->casiers->fichiers($acces)->first(fn (DepotFichier $f) => $f->id === $fichier && $f->valide_le === null
            && $f->espace->course_session_id === $acces['ouverture']->course_session_id);
        abort_if($modele === null, 404);
        $this->depot->supprimer($modele);

        return $this->reponse([], 200);
    }

    /** Jeton d'un casier identifié (enfant de la liste ou prénom écrit) ; le jeton du seul code ne suffit pas. */
    private function acces(Request $request): ?array
    {
        $acces = $this->casiers->lire($request->header('X-Casier-Jeton'));

        return $acces !== null && ($acces['enfant'] !== null || $acces['prenom'] !== null) ? $acces : null;
    }

    private function casier(array $acces, string $jeton): JsonResponse
    {
        return $this->reponse(['data' => [
            'jeton' => $jeton,
            'prenom' => $acces['enfant']?->prenom ?? $acces['prenom'],
            'avatar' => $acces['enfant'] ? (config('depot.avatars')[$acces['enfant']->avatar] ?? '') : '❓',
            'fichiers' => $this->casiers->fichiers($acces)->map(fn (DepotFichier $f) => $this->presenter($f, $acces))->values(),
        ]]);
    }

    private function presenter(DepotFichier $f, array $acces): array
    {
        return [
            'id' => $f->id,
            'nom' => $f->nom_original,
            'verifie' => $f->valide_le !== null,
            'date' => $f->espace->session?->date->toDateString(),
            'de_cette_seance' => $f->espace->course_session_id === $acces['ouverture']->course_session_id,
        ];
    }

    private function ferme(): JsonResponse
    {
        return $this->reponse(['message' => 'Le dépôt est fermé.'], 410);
    }

    private function reponse(array $corps, int $statut = 200): JsonResponse
    {
        return response()->json($corps, $statut, self::EN_TETES);
    }
}
