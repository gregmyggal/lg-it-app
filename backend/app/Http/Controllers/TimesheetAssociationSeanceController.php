<?php

namespace App\Http\Controllers;

use App\Http\Resources\TimesheetResource;
use App\Models\Professeur;
use App\Services\TimesheetAssociationSeanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** TS-10 : la direction et l'admin rattachent une ligne d'heures libres à une séance allouée sans heures. */
class TimesheetAssociationSeanceController extends Controller
{
    public function store(Request $request, Professeur $professeur, TimesheetAssociationSeanceService $service): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403, 'Action non autorisée.');
        $v = $request->validate([
            'timesheet_id' => ['required', 'integer'],
            'course_session_id' => ['required', 'integer'],
            'motif' => ['required', 'string', 'min:3', 'max:500'],
            'heures' => ['nullable', Rule::in([TimesheetAssociationSeanceService::HEURES_CONSERVER, TimesheetAssociationSeanceService::HEURES_SEANCE])],
        ], ['motif.required' => 'Le motif est obligatoire.', 'motif.min' => 'Le motif doit faire au moins 3 caractères.']);

        $t = $service->associer($professeur, (int) $v['timesheet_id'], (int) $v['course_session_id'], $request->user(), $v['motif'], $v['heures'] ?? TimesheetAssociationSeanceService::HEURES_CONSERVER);

        return response()->json(['ligne' => (new TimesheetResource($t->load('professeur', 'cours', 'ajoutePar', 'session.classe', 'session.classePeriode.cours', 'session.classePeriode.periode')))->resolve($request)]);
    }
}
