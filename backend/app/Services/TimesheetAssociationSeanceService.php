<?php

namespace App\Services;

use App\Exceptions\RegleMetierException;
use App\Models\CourseSession;
use App\Models\Professeur;
use App\Models\Timesheet;
use App\Models\TimesheetAudit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * TS-10 : la direction/admin rattache une ligne d'heures libres du professeur à une séance qui lui est allouée et
 * qui n'a pas encore d'heures. La ligne est mise à jour (id stable) : séance, date de la séance, cours de la séance,
 * type « animation ». Mois en brouillon : heures conservées (ou durée de la séance). Ligne soumise : possible seulement
 * si les heures sont identiques à celles de la séance (et le type déjà « animation »), sans remise en brouillon.
 */
class TimesheetAssociationSeanceService
{
    public const HEURES_CONSERVER = 'conserver';

    public const HEURES_SEANCE = 'seance';

    public function __construct(private readonly TimesheetService $timesheets, private readonly TimesheetVersionService $versions) {}

    /**
     * @param  list<array<string, mixed>>  $seances `seances` de TimesheetEncodageDirectionService::etat
     * @return array{lignes_libres: list<array<string, mixed>>, suggestions: list<array<string, mixed>>}
     */
    public function etat(Professeur $prof, int $annee, int $mois, array $seances): array
    {
        [$debut, $fin] = TimesheetVersionService::bornes($annee, $mois);
        $lignes = Timesheet::where('professeur_id', $prof->id)->whereNull('course_session_id')
            ->whereBetween('date_prestation', [$debut, $fin])
            ->whereIn('statut_validation', [Timesheet::STATUT_BROUILLON, Timesheet::STATUT_SOUMIS])
            ->where('type_activite', '!=', TimesheetService::TYPE_DEPLACEMENT)
            ->with('ajoutePar')
            ->orderBy('date_prestation')->orderBy('id')->get();

        $sortie = [];
        $paires = [];
        foreach ($lignes as $l) {
            $possibles = [];
            foreach ($seances as $s) {
                if (! ($s['encodable'] ?? true) || $this->refus($l, $s['duree_par_defaut']) !== null) {
                    continue;
                }
                $possibles[] = $s['id'];
                $ecartJours = (int) abs(Carbon::parse($l->date_prestation->toDateString())->diffInDays(Carbon::parse($s['date'])));
                $ecartHeures = abs((float) $l->nombre_heures - (float) $s['duree_par_defaut']);
                if ($ecartJours === 0 || ($ecartJours <= 3 && $ecartHeures <= 0.5)) {
                    $paires[] = ['timesheet_id' => $l->id, 'course_session_id' => $s['id'], 'score' => $ecartJours === 0 ? 'forte' : 'moyenne', 'rang' => ($ecartJours === 0 ? 0 : 10) + $ecartJours + $ecartHeures];
                }
            }
            $sortie[] = [
                'id' => $l->id,
                'date_prestation' => $l->date_prestation->toDateString(),
                'type_activite' => $l->type_activite,
                'nombre_heures' => (float) $l->nombre_heures,
                'statut_validation' => $l->statut_validation,
                'commentaire' => $l->commentaire,
                'ajoute_par' => $l->ajoutePar?->name,
                'seances_possibles' => $possibles,
            ];
        }

        // Suggestions : meilleur couple d'abord, une ligne et une séance au plus une fois.
        usort($paires, fn ($a, $b) => $a['rang'] <=> $b['rang']);
        $suggestions = [];
        $lignesVues = $seancesVues = [];
        foreach ($paires as $p) {
            if (isset($lignesVues[$p['timesheet_id']]) || isset($seancesVues[$p['course_session_id']])) {
                continue;
            }
            $lignesVues[$p['timesheet_id']] = $seancesVues[$p['course_session_id']] = true;
            $suggestions[] = ['timesheet_id' => $p['timesheet_id'], 'course_session_id' => $p['course_session_id'], 'score' => $p['score']];
        }

        return ['lignes_libres' => $sortie, 'suggestions' => $suggestions];
    }

    /** Motif de refus pour une ligne et une séance de durée proposée donnée (null = association possible). */
    private function refus(Timesheet $ligne, float|int|string $dureeSeance): ?string
    {
        if ($ligne->statut_validation === Timesheet::STATUT_BROUILLON) {
            return null;
        }
        if ($ligne->statut_validation !== Timesheet::STATUT_SOUMIS) {
            return 'Seules les lignes en brouillon ou soumises peuvent être rattachées.';
        }
        if ($ligne->type_activite !== TimesheetService::TYPE_ANIMATION || round((float) $ligne->nombre_heures, 2) !== round((float) $dureeSeance, 2)) {
            return 'Mois soumis : le rattachement n\'est possible que si la ligne est de type animation et que ses heures sont identiques à celles de la séance. Sinon, remettez le mois en brouillon.';
        }

        return null;
    }

    /**
     * @throws RegleMetierException 422 règle non respectée, 409 séance déjà encodée entre-temps
     */
    public function associer(Professeur $prof, int $timesheetId, int $sessionId, User $auteur, string $motif, string $heures = self::HEURES_CONSERVER): Timesheet
    {
        return DB::transaction(function () use ($prof, $timesheetId, $sessionId, $auteur, $motif, $heures) {
            $t = Timesheet::where('professeur_id', $prof->id)->whereNull('course_session_id')->lockForUpdate()->find($timesheetId);
            if (! $t) {
                throw RegleMetierException::invalide('Cette ligne n\'est plus une heure libre de ce professeur.', ['timesheet_id' => ['Ligne introuvable ou déjà rattachée.']]);
            }
            if ($t->type_activite === TimesheetService::TYPE_DEPLACEMENT) {
                throw RegleMetierException::invalide('Les frais de déplacement ne se rattachent pas à une séance.', ['timesheet_id' => ['Type non éligible.']]);
            }

            $session = CourseSession::with('classePeriode')->find($sessionId);
            if (! $session) {
                throw RegleMetierException::invalide('Séance introuvable.', ['course_session_id' => ['Séance introuvable.']]);
            }
            if ($session->date->format('Y-m') !== $t->date_prestation->format('Y-m')) {
                throw RegleMetierException::invalide('La ligne et la séance doivent être dans le même mois : corrigez d\'abord la date de la ligne.', ['course_session_id' => ['Autre mois.']]);
            }
            if ($session->isAnnulee() || ! $this->timesheets->peutEncoder($prof, $session)) {
                throw RegleMetierException::invalide('Cette séance est annulée ou n\'est pas allouée à ce professeur.', ['course_session_id' => ['Séance non éligible.']]);
            }
            if (Timesheet::where('professeur_id', $prof->id)->where('course_session_id', $session->id)->lockForUpdate()->exists()) {
                throw RegleMetierException::conflit('Cette séance a déjà des heures : le détail a changé, rechargez-le.');
            }

            $duree = $this->timesheets->dureeParDefaut($session);
            if ($refus = $this->refus($t, $duree)) {
                throw RegleMetierException::invalide($refus, ['timesheet_id' => ['Rattachement impossible.']]);
            }
            if ($heures === self::HEURES_SEANCE && $t->statut_validation !== Timesheet::STATUT_BROUILLON) {
                throw RegleMetierException::invalide('Les heures ne se modifient pas ici sur un mois soumis.', ['heures' => ['Mois soumis.']]);
            }

            $avant = $this->contenu($t);
            $t->fill([
                'course_session_id' => $session->id,
                'date_prestation' => $session->date->toDateString(),
                'cours_id' => $session->classePeriode->cours_id,
                'type_activite' => TimesheetService::TYPE_ANIMATION,
                'nombre_heures' => $heures === self::HEURES_SEANCE ? $duree : $t->nombre_heures,
            ])->save();

            TimesheetAudit::create([
                'timesheet_id' => $t->id, 'professeur_id' => $prof->id, 'user_id' => $auteur->id,
                'action' => TimesheetAudit::ACTION_ASSOCIATION_SEANCE,
                'avant' => $avant, 'apres' => $this->contenu($t), 'motif' => trim($motif),
            ]);

            $this->versions->actualiserValidee($prof, (int) $t->date_prestation->format('Y'), (int) $t->date_prestation->format('n'), $auteur);

            return $t;
        });
    }

    /** @return array<string, mixed> */
    private function contenu(Timesheet $t): array
    {
        return [
            'course_session_id' => $t->course_session_id,
            'date_prestation' => $t->date_prestation->toDateString(),
            'cours_id' => $t->cours_id,
            'type_activite' => $t->type_activite,
            'nombre_heures' => round((float) $t->nombre_heures, 2),
        ];
    }
}
