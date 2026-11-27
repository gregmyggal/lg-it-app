<?php

namespace App\Http\Controllers;

use App\Http\Resources\TimesheetResource;
use App\Models\Professeur;
use App\Models\ProfesseurTarif;
use App\Models\Timesheet;
use App\Models\TimesheetAudit;
use App\Models\TimesheetPdf;
use App\Services\EmployeurMoisService;
use App\Services\SignatureNumeriqueService;
use App\Services\TarifResolver;
use App\Services\TimesheetParametreService;
use App\Services\TimesheetPdfService;
use App\Services\TimesheetSyntheseMoisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** TS-01 T3 : détail d'un professeur pour un mois (saisies, jauge par jour, historique). Staff uniquement. */
class TimesheetDetailMoisController extends Controller
{
    public function show(Request $request, Professeur $professeur, TimesheetSyntheseMoisService $synthese, TimesheetParametreService $parametres, TarifResolver $tarifs, TimesheetPdfService $pdfs, SignatureNumeriqueService $signatures, EmployeurMoisService $employeurs): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403, 'Action non autorisée.');

        $v = $request->validate([
            'annee' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mois' => ['required', 'integer', 'between:1,12'],
        ]);
        $debut = Carbon::create((int) $v['annee'], (int) $v['mois'], 1);
        $fin = $debut->copy()->endOfMonth();

        $lignes = Timesheet::with('professeur', 'cours', 'session.classe', 'session.classePeriode.cours', 'session.classePeriode.periode')
            ->where('professeur_id', $professeur->id)
            ->whereBetween('date_prestation', [$debut->toDateString(), $fin->toDateString()])
            ->orderBy('date_prestation')->orderBy('id')->get();

        $plafond = $parametres->plafondJournalier((int) $v['annee']);
        $tarifsProf = ProfesseurTarif::where('professeur_id', $professeur->id)->get();
        // Jour par jour : heures de toutes les saisies (brouillons inclus, affichées en jaune) ; montant et
        // plafond ne portent que sur les saisies soumises ou validées.
        $jours = $lignes->groupBy(fn (Timesheet $t) => $t->date_prestation->toDateString())
            ->map(function ($l, $date) use ($tarifs, $tarifsProf, $plafond) {
                $soumises = $l->where('statut_validation', '!=', Timesheet::STATUT_BROUILLON);
                $montant = round((float) $soumises->sum(fn (Timesheet $t) => (float) $tarifs->montant($t, $tarifsProf)), 2);

                return [
                    'date' => $date,
                    'heures' => round((float) $l->sum(fn (Timesheet $t) => (float) $t->nombre_heures), 2),
                    'montant' => $montant,
                    'brouillon' => $l->contains(fn (Timesheet $t) => $t->statut_validation === Timesheet::STATUT_BROUILLON),
                    'depasse' => $montant > $plafond,
                ];
            })
            ->values();

        $historique = TimesheetAudit::with('auteur:id,name', 'timesheet:id,date_prestation,type_activite')
            ->where(fn ($q) => $q->whereIn('timesheet_id', $lignes->pluck('id'))
                // TS-09 : lignes supprimées par la direction (timesheet_id nul), rattachées au mois par la date de la ligne.
                ->orWhere(fn ($s) => $s->where('professeur_id', $professeur->id)->where('action', TimesheetAudit::ACTION_SUPPRESSION_DIRECTION)
                    ->whereBetween('avant->date_prestation', [$debut->toDateString(), $fin->toDateString()])))
            ->latest('id')->get()
            ->map(fn (TimesheetAudit $a) => [
                'id' => $a->id,
                'timesheet_id' => $a->timesheet_id,
                'date_prestation' => $a->timesheet?->date_prestation?->toDateString() ?? ($a->avant['date_prestation'] ?? null),
                'action' => $a->action,
                'avant' => $a->avant,
                'apres' => $a->apres,
                'motif' => $a->motif,
                'auteur' => $a->auteur?->name,
                'created_at' => $a->created_at,
            ]);

        $resume = collect($synthese->synthese((int) $v['annee'], (int) $v['mois'], $request->user())['professeurs'])->firstWhere('professeur_id', $professeur->id);

        $encodage = app(\App\Services\TimesheetEncodageDirectionService::class)->etat($professeur, (int) $v['annee'], (int) $v['mois']);

        return response()->json([
            'professeur' => ['id' => $professeur->id, 'nom' => trim($professeur->prenom.' '.$professeur->nom)],
            'periode' => ['annee' => (int) $v['annee'], 'mois' => (int) $v['mois'], 'plafond_journalier_eur' => $plafond],
            'resume' => $resume,
            'employeur' => $employeurs->pourProfesseur($professeur, (int) $v['annee'], (int) $v['mois'], $request->user()),
            'lignes' => TimesheetResource::collection($lignes)->resolve($request),
            'jours' => $jours,
            'historique' => $historique,
            // TS-06 : notes internes, jamais renvoyées hors de cet écran staff.
            'notes_internes' => app(\App\Services\TimesheetNoteService::class)->pourMois($professeur, (int) $v['annee'], (int) $v['mois'], $request->user()),
            'soumission_forcee' => app(\App\Services\TimesheetSoumissionForceeService::class)->etat($professeur, (int) $v['annee'], (int) $v['mois']),
            'ajout_heures' => app(\App\Services\TimesheetAjoutDirectionService::class)->etat($professeur, (int) $v['annee'], (int) $v['mois']),
            'encodage_seances' => $encodage,
            'association_seances' => app(\App\Services\TimesheetAssociationSeanceService::class)->etat($professeur, (int) $v['annee'], (int) $v['mois'], $encodage['seances']),
            'remise_brouillon' => app(\App\Services\TimesheetConfirmationService::class)->etatRemiseBrouillon($professeur, (int) $v['annee'], (int) $v['mois']),
            'signature' => ($sig = $signatures->derniere($professeur, (int) $v['annee'], (int) $v['mois'])) ? $signatures->preuve($sig, $request->user()) : null,
            'pdf' => [
                'bloquants' => $pdfs->bloquants($professeur, (int) $v['annee'], (int) $v['mois']),
                'versions' => TimesheetPdf::where(['professeur_id' => $professeur->id, 'annee' => (int) $v['annee'], 'mois' => (int) $v['mois']])
                    ->orderByDesc('version')->get(['id', 'version', 'total_eur', 'generated_at']),
            ],
        ]);
    }
}
