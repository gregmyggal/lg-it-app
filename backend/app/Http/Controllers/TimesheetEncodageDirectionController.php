<?php

namespace App\Http\Controllers;

use App\Http\Resources\TimesheetResource;
use App\Models\Professeur;
use App\Models\Timesheet;
use App\Rules\PasDeQuinzeMinutes;
use App\Services\TimesheetEncodageDirectionService;
use App\Services\TimesheetNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** TS-08 : la direction et l'admin encodent, au nom du professeur, ses séances allouées sans heures. */
class TimesheetEncodageDirectionController extends Controller
{
    public function store(Request $request, Professeur $professeur, TimesheetEncodageDirectionService $service, TimesheetNotifier $notifier): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403, 'Action non autorisée.');
        $v = $request->validate([
            'annee' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mois' => ['required', 'integer', 'between:1,12'],
            'motif' => ['required', 'string', 'min:3', 'max:500'],
            'seances' => ['required', 'array', 'min:1', 'max:50'],
            'seances.*.course_session_id' => ['required', 'integer'],
            'seances.*.nombre_heures' => ['nullable', 'numeric', 'between:0.5,24', new PasDeQuinzeMinutes],
        ], ['motif.required' => 'Le motif est obligatoire.', 'motif.min' => 'Le motif doit faire au moins 3 caractères.']);

        $r = $service->encoder($professeur, (int) $v['annee'], (int) $v['mois'], $request->user(), $v['motif'], $v['seances']);
        $notifier->heuresAjoutees($professeur, (int) $v['annee'], (int) $v['mois'], $request->user(), $r['creees']->count(), round((float) $r['creees']->sum('nombre_heures'), 2));

        $lignes = Timesheet::with('ajoutePar', 'cours', 'session.classe', 'session.classePeriode.cours', 'session.classePeriode.periode')
            ->whereIn('id', $r['creees']->pluck('id'))->orderBy('id')->get();

        return response()->json(['lignes' => TimesheetResource::collection($lignes)->resolve($request), 'rejetees' => $r['rejetees']], 201);
    }
}
