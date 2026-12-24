<?php

namespace App\Http\Controllers;

use App\Http\Resources\DepotFichierResource;
use App\Models\Classe;
use App\Models\ClasseEnfant;
use App\Models\DepotFichier;
use App\Models\DepotOuverture;
use App\Services\CasierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** DEP-02 T2 : côté adultes (direction et professeurs de la classe) : liste, code, images, vérification. */
class DepotEnfantsController extends Controller
{
    public function __construct(private readonly CasierService $casiers) {}

    public function etat(Classe $classe): JsonResponse
    {
        Gate::authorize('deposer', $classe);
        $session = $this->casiers->seanceEnCours($classe);
        $ouverture = $session ? DepotOuverture::where('course_session_id', $session->id)->whereNull('ferme_le')->first() : null;
        $deposants = $session ? DepotFichier::whereNull('depose_par')
            ->whereHas('espace', fn ($q) => $q->where('course_session_id', $session->id))->get(['enfant_id', 'libelle']) : collect();

        return response()->json(['data' => [
            'seance' => $session ? ['id' => $session->id, 'seance_numero' => $session->seance_numero, 'heure_fin' => substr($session->heure_fin, 0, 5)] : null,
            'code' => $ouverture ? $this->casiers->code($ouverture) : null,
            // « N sur M » porte sur la liste ; les enfants hors liste sont comptés à part.
            'nb_deposants' => $deposants->whereNotNull('enfant_id')->unique('enfant_id')->count(),
            'nb_hors_liste' => $deposants->whereNull('enfant_id')->unique('libelle')->count(),
            'enfants' => ClasseEnfant::where('classe_id', $classe->id)->orderBy('prenom')->orderBy('id')->get()
                ->map(fn (ClasseEnfant $e) => [
                    'id' => $e->id, 'prenom' => $e->prenom, 'avatar' => config('depot.avatars')[$e->avatar] ?? '',
                    'images_choisies' => $e->images_hash !== null, 'bloque' => $e->bloque(),
                ]),
            'images' => config('depot.images'),
        ]]);
    }

    public function ouvrir(Request $request, Classe $classe): JsonResponse
    {
        Gate::authorize('deposer', $classe);
        $this->casiers->ouvrir($classe, $request->user());

        return $this->etat($classe);
    }

    public function fermer(Classe $classe): JsonResponse
    {
        Gate::authorize('deposer', $classe);
        DepotOuverture::whereIn('course_session_id', $classe->sessions()->pluck('id'))->whereNull('ferme_le')->update(['ferme_le' => now()]);

        return $this->etat($classe);
    }

    public function ajouter(Request $request, Classe $classe): JsonResponse
    {
        Gate::authorize('deposer', $classe);
        $request->merge(['prenoms' => collect($request->input('prenoms'))->map(fn ($p) => trim((string) $p))->filter()->values()->all()]);
        $donnees = $request->validate(
            ['prenoms' => ['required', 'array', 'max:40'], 'prenoms.*' => ['string', 'max:40']],
            ['prenoms.required' => 'Écrivez au moins un prénom.', 'prenoms.*.max' => 'Un prénom ne peut pas dépasser 40 caractères.'],
        );
        $this->casiers->ajouter($classe, $donnees['prenoms']);

        return $this->etat($classe);
    }

    public function reinitialiser(Request $request, Classe $classe, ClasseEnfant $enfant): JsonResponse
    {
        $this->autoriser($classe, $enfant);
        $donnees = $request->validate([
            'images' => ['nullable', 'array', 'size:2'],
            'images.*' => ['distinct', Rule::in(array_keys(config('depot.images')))],
        ], ['images.size' => 'Choisissez exactement 2 images.']);
        $this->casiers->reinitialiser($enfant, $donnees['images'] ?? null);

        return $this->etat($classe);
    }

    public function retirer(Classe $classe, ClasseEnfant $enfant): JsonResponse
    {
        $this->autoriser($classe, $enfant);
        $enfant->delete();

        return $this->etat($classe);
    }

    /**
     * Vérifie les fichiers indiqués (ids), qui deviennent partageables. DEP-04 : un travail d'enfant sans enfant de la
     * liste est ignoré, sauf choix explicite `sans_casier` (visiteur).
     */
    public function verifier(Request $request, Classe $classe): JsonResponse
    {
        Gate::authorize('deposer', $classe);
        $donnees = $request->validate([
            'fichier_ids' => ['required', 'array', 'min:1'],
            'fichier_ids.*' => ['integer'],
            'sans_casier' => ['boolean'],
        ]);
        $this->fichiersDe($classe)->whereIn('id', $donnees['fichier_ids'])->whereNull('valide_le')
            ->when(! ($donnees['sans_casier'] ?? false), fn ($q) => $q->where(fn ($q) => $q->where('par_enfant', false)->orWhereNotNull('enfant_id')))
            ->update(['valide_le' => now()]);

        return response()->json(null, 204);
    }

    /** Rattache un travail d'enfant à un enfant de la liste, existant ou ajouté à partir d'un prénom. */
    public function attribuer(Request $request, Classe $classe, DepotFichier $fichier): JsonResponse
    {
        Gate::authorize('deposer', $classe);
        abort_unless($fichier->espace->classe_id === $classe->id, 404);
        $donnees = $request->validate([
            'enfant_id' => ['required_without:nouveau_prenom', 'prohibits:nouveau_prenom', Rule::exists('classe_enfants', 'id')->where('classe_id', $classe->id)],
            'nouveau_prenom' => ['nullable', 'string', 'max:40'],
            'aussi' => ['array', 'max:100'],
            'aussi.*' => ['integer', 'distinct'],
        ]);
        $fichier = $this->casiers->rattacher(
            $classe,
            $fichier,
            isset($donnees['enfant_id']) ? (int) $donnees['enfant_id'] : null,
            $donnees['nouveau_prenom'] ?? null,
            array_map('intval', $donnees['aussi'] ?? []),
        );

        return (new DepotFichierResource($fichier))->response();
    }

    private function fichiersDe(Classe $classe)
    {
        return DepotFichier::whereHas('espace', fn ($q) => $q->where('classe_id', $classe->id));
    }

    private function autoriser(Classe $classe, ClasseEnfant $enfant): void
    {
        Gate::authorize('deposer', $classe);
        abort_unless($enfant->classe_id === $classe->id, 404);
    }
}
