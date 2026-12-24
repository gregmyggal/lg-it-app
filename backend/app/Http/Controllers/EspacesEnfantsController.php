<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ClasseEnfant;
use App\Services\EspacesEnfantsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** DEP-03 : suppression des espaces enfants. Direction seulement : les professeurs n'y ont pas accès. */
class EspacesEnfantsController extends Controller
{
    public function __construct(private readonly EspacesEnfantsService $espaces) {}

    public function apercu(Classe $classe): JsonResponse
    {
        Gate::authorize('update', $classe);

        return response()->json(['data' => $this->espaces->apercu($classe)]);
    }

    public function supprimer(Classe $classe, ClasseEnfant $enfant): JsonResponse
    {
        Gate::authorize('update', $classe);
        abort_unless($enfant->classe_id === $classe->id, 404);
        $this->espaces->supprimerEnfant($enfant);

        return response()->json(null, 204);
    }

    public function supprimerTout(Classe $classe): JsonResponse
    {
        Gate::authorize('update', $classe);

        return response()->json(['data' => $this->espaces->supprimerTout($classe)]);
    }

    public function apercuAnnee(AnneeScolaire $annee): JsonResponse
    {
        abort_unless(request()->user()->isStaff(), 403);

        return response()->json(['data' => $this->espaces->apercuAnnee($annee)]);
    }

    public function supprimerAnnee(AnneeScolaire $annee): JsonResponse
    {
        abort_unless(request()->user()->isStaff(), 403);

        return response()->json(['data' => $this->espaces->supprimerAnnee($annee)]);
    }
}
