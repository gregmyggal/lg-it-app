<?php

namespace App\Http\Controllers;

use App\Http\Requests\DestroyClasseRequest;
use App\Http\Requests\ListClassesRequest;
use App\Http\Requests\StoreClasseRequest;
use App\Http\Requests\UpdateClasseRequest;
use App\Http\Resources\ClasseResource;
use App\Models\Classe;
use App\Services\ClasseDuplicationService;
use App\Services\ClasseService;
use App\Services\ClasseSessionGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ClasseController extends Controller
{
    public function __construct(
        private readonly ClasseSessionGenerator $generator,
        private readonly ClasseService $service,
        private readonly ClasseDuplicationService $duplication,
    ) {}

    public function index(ListClassesRequest $request): AnonymousResourceCollection
    {
        $query = Classe::query()->visiblePour($request->user())
            ->with(Classe::relationsResource())
            ->withCount('sessionsActives');

        foreach (['annee_scolaire_id', 'type', 'jour_semaine'] as $champ) {
            if ($request->filled($champ)) {
                $query->where($champ, $request->input($champ));
            }
        }
        // cours_id : P1 ou P2 ; periode_id : classes ayant cette période (CLS-02).
        foreach (['cours_id', 'periode_id'] as $champ) {
            if ($request->filled($champ)) {
                $filtre = fn ($q) => $q->where($champ, $request->integer($champ));
                // STG-01 : un stage n'a pas de période scolaire, il reste visible quel que soit le filtre de période.
                $query->where(fn ($w) => $w->whereHas('periodes', $filtre)
                    ->when($champ === 'periode_id', fn ($x) => $x->orWhere('type', Classe::TYPE_STAGE)));
            }
        }

        // CLS-09 : les archivées sont masquées par défaut, leur nombre est annoncé à l'écran.
        $statut = $request->input('statut');
        $masquees = 0;
        if ($statut === null) {
            $masquees = (clone $query)->where('statut', Classe::STATUT_ARCHIVEE)->count();
            $query->where('statut', '!=', Classe::STATUT_ARCHIVEE);
        } elseif ($statut !== 'toutes') {
            $query->where('statut', $statut);
        }

        return ClasseResource::collection(
            $query->orderBy('annee_scolaire_id')->orderBy('jour_semaine')->orderBy('heure_debut')->orderBy('id')
                ->paginate((int) $request->input('per_page', 25))
        )->additional(['meta' => ['archivees_masquees' => $masquees]]);
    }

    public function store(StoreClasseRequest $request): JsonResponse
    {
        $classe = $this->generator->create($request->validated());

        return (new ClasseResource(self::charger($classe)))->response()->setStatusCode(201);
    }

    /** Aperçu sans persistance : par période, 14 dates, dates sautées, avertissements, blocage éventuel. */
    public function apercu(StoreClasseRequest $request): JsonResponse
    {
        $data = $request->validated();
        $apercu = $this->generator->preview($data);

        return response()->json(['data' => empty($data['source_classe_id']) ? $apercu : $this->duplication->enrichirApercu($apercu, $data)]);
    }

    /** CLS-07 : formulaire « Nouvelle classe » pré-rempli depuis une classe existante (dates transposées, aucun professeur). */
    public function duplication(Request $request, Classe $classe): JsonResponse
    {
        Gate::authorize('create', Classe::class);
        Gate::authorize('view', $classe);
        $data = $request->validate([
            'jour_semaine' => ['sometimes', 'integer', 'between:1,7'],
            'heure_debut' => ['sometimes', 'date_format:H:i'],
            'heure_fin' => ['sometimes', 'date_format:H:i'],
        ]);

        return response()->json(['data' => $this->duplication->proposer(
            $classe,
            isset($data['jour_semaine']) ? (int) $data['jour_semaine'] : null,
            $data['heure_debut'] ?? null,
            $data['heure_fin'] ?? null,
        )]);
    }

    public function show(Classe $classe): ClasseResource
    {
        Gate::authorize('view', $classe);

        return new ClasseResource(self::charger($classe));
    }

    /** UI-M7 : combien de séances à venir une modification de créneau/lieu touchera (aucune écriture). */
    public function apercuModification(UpdateClasseRequest $request, Classe $classe): JsonResponse
    {
        return response()->json(['data' => $this->service->apercuModification($classe, $request->validated())]);
    }

    public function update(UpdateClasseRequest $request, Classe $classe): ClasseResource
    {
        return new ClasseResource(self::charger($this->service->modifier($classe, $request->validated())));
    }

    /** CLS-08 : `force` + `motif` + `confirmation_nom` pour supprimer une classe ayant un historique. */
    public function destroy(DestroyClasseRequest $request, Classe $classe): JsonResponse
    {
        $this->service->supprimer($classe, $request->forcer() ? $request->validated('motif') : null, $request->user());

        return response()->json(null, 204);
    }

    public static function charger(Classe $classe): Classe
    {
        return $classe->unsetRelations()->load(Classe::relationsResource())->loadCount('sessionsActives');
    }
}
