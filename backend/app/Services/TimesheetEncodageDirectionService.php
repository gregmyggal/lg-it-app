<?php

namespace App\Services;

use App\Exceptions\RegleMetierException;
use App\Models\CourseSession;
use App\Models\Professeur;
use App\Models\SessionProfesseur;
use App\Models\Timesheet;
use App\Models\TimesheetAudit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * TS-08 : la direction/admin voit les séances allouées d'un professeur sans aucune heure encodée (passées ou à venir)
 * et les encode à sa place, en brouillon, avec un motif commun. Mois déjà soumis : interdit (remise en brouillon d'abord).
 */
class TimesheetEncodageDirectionService
{
    public const MOTIF_ANNULEE = 'annulee';

    public function __construct(private readonly TimesheetService $timesheets, private readonly TimesheetAjoutDirectionService $ajout) {}

    /**
     * @return array{possible: bool, raison_impossible: ?string, seances: list<array<string, mixed>>, remplacees: list<array<string, mixed>>, annulees_masquees: int}
     */
    public function etat(Professeur $prof, int $annee, int $mois): array
    {
        $etat = $this->ajout->etat($prof, $annee, $mois);
        [$debut, $fin] = TimesheetVersionService::bornes($annee, $mois);

        $sessions = CourseSession::query()
            ->horsArchivesAVenir()
            ->whereBetween('date', [$debut, $fin])
            ->whereHas('sessionProfesseurs', fn ($l) => $l->where('professeur_id', $prof->id))
            ->with(['classe', 'classePeriode.cours', 'classePeriode.periode', 'sessionProfesseurs.professeur', 'timesheets' => fn ($t) => $t->where('professeur_id', $prof->id)->select('id', 'course_session_id', 'professeur_id')])
            ->orderBy('date')->orderBy('heure_debut')->get();

        $seances = [];
        $remplacees = [];
        $annulees = 0;
        foreach ($sessions as $s) {
            $mienne = $s->sessionProfesseurs->firstWhere('professeur_id', $prof->id);
            if ($s->timesheets->isNotEmpty()) {
                continue;
            }
            if ($mienne->remplace) {
                $remplaceur = $s->sessionProfesseurs->firstWhere('professeur_id', $mienne->remplace_par_professeur_id)?->professeur;
                $remplacees[] = ['id' => $s->id, 'libelle_complet' => $s->libelleComplet(), 'date' => $s->date->toDateString(), 'remplace_par' => $remplaceur ? ['id' => $remplaceur->id, 'nom' => trim($remplaceur->prenom.' '.$remplaceur->nom)] : null];

                continue;
            }
            if ($s->isAnnulee()) {
                $annulees++;

                continue;
            }
            $seances[] = [
                'id' => $s->id,
                'libelle_complet' => $s->libelleComplet(),
                'classe_id' => $s->classe_id,
                'date' => $s->date->toDateString(),
                'heure_debut' => substr($s->heure_debut, 0, 5),
                'heure_fin' => substr($s->heure_fin, 0, 5),
                'duree_par_defaut' => $this->timesheets->dureeParDefaut($s),
                'duree_seance' => $this->timesheets->dureeSeance($s),
                'est_a_venir' => $this->timesheets->estAVenir($s),
                'encodable' => ! $this->auDelaDuMoisCourant($s),
            ];
        }

        return $etat + ['seances' => $seances, 'remplacees' => $remplacees, 'annulees_masquees' => $annulees];
    }

    /** Nombre de séances à encoder par professeur pour un mois (synthèse) : séances non annulées, non remplacées, sans saisie. @return Collection<int, int> */
    public function comptes(string $debut, string $fin): Collection
    {
        $compteur = collect();
        CourseSession::query()
            ->horsArchivesAVenir()
            ->where('statut', '!=', CourseSession::STATUT_ANNULEE)
            ->whereBetween('date', [$debut, $fin])
            ->with(['sessionProfesseurs' => fn ($l) => $l->where('remplace', false), 'timesheets:id,course_session_id,professeur_id'])
            ->get()
            ->each(function (CourseSession $s) use ($compteur) {
                $encode = $s->timesheets->pluck('professeur_id')->all();
                foreach ($s->sessionProfesseurs as $l) {
                    if (! in_array($l->professeur_id, $encode, true)) {
                        $compteur[$l->professeur_id] = ($compteur[$l->professeur_id] ?? 0) + 1;
                    }
                }
            });

        return $compteur;
    }

    /**
     * @param  list<array{course_session_id: int, nombre_heures?: float|int|string|null}>  $seances
     * @return array{creees: Collection<int, Timesheet>, rejetees: list<array{course_session_id: int, raison: string}>}
     *
     * @throws RegleMetierException 422 mois déjà soumis ou aucune séance encodable
     */
    public function encoder(Professeur $prof, int $annee, int $mois, User $auteur, string $motif, array $seances): array
    {
        [$debut, $fin] = TimesheetVersionService::bornes($annee, $mois);
        $motif = trim($motif);

        return DB::transaction(function () use ($prof, $annee, $mois, $auteur, $motif, $seances, $debut, $fin) {
            Timesheet::where('professeur_id', $prof->id)->whereBetween('date_prestation', [$debut, $fin])->lockForUpdate()->get();
            if (! $this->ajout->etat($prof, $annee, $mois)['possible']) {
                throw RegleMetierException::invalide('Ce mois est déjà soumis : remettez-le en brouillon pour encoder des séances.', ['seances' => ['Mois déjà soumis.']]);
            }

            $creees = collect();
            $rejetees = [];
            $vues = [];
            foreach ($seances as $ligne) {
                $id = (int) $ligne['course_session_id'];
                $raison = in_array($id, $vues, true) ? 'doublon_dans_la_demande' : null;
                $vues[] = $id;
                $session = $raison ? null : CourseSession::with('classePeriode')->find($id);

                $raison ??= match (true) {
                    $session === null || $session->date->toDateString() < $debut || $session->date->toDateString() > $fin => 'hors_mois',
                    $session->isAnnulee() => self::MOTIF_ANNULEE,
                    ! $this->timesheets->peutEncoder($prof, $session) => 'non_allouee',
                    $this->auDelaDuMoisCourant($session) => 'au_dela_du_mois_courant',
                    Timesheet::where('professeur_id', $prof->id)->where('course_session_id', $session->id)->exists() => 'deja_encodee',
                    default => null,
                };
                if ($raison) {
                    $rejetees[] = ['course_session_id' => $id, 'raison' => $raison];

                    continue;
                }

                $heures = $ligne['nombre_heures'] ?? $this->timesheets->dureeParDefaut($session);
                $t = Timesheet::create([
                    'professeur_id' => $prof->id,
                    'course_session_id' => $session->id,
                    'date_prestation' => $session->date->toDateString(),
                    'cours_id' => $session->classePeriode->cours_id,
                    'type_activite' => TimesheetService::TYPE_ANIMATION,
                    'nombre_heures' => $heures,
                    'commentaire' => $motif,
                    'ajoute_par_user_id' => $auteur->id,
                    'statut_validation' => Timesheet::STATUT_BROUILLON,
                ]);
                TimesheetAudit::create([
                    'timesheet_id' => $t->id, 'professeur_id' => $prof->id, 'user_id' => $auteur->id,
                    'action' => TimesheetAudit::ACTION_AJOUT_DIRECTION,
                    'avant' => [], 'apres' => ['course_session_id' => $session->id, 'date_prestation' => $t->date_prestation->toDateString(), 'type_activite' => $t->type_activite, 'nombre_heures' => (float) $heures],
                    'motif' => $motif,
                ]);
                $creees->push($t);
            }

            if ($creees->isEmpty()) {
                throw RegleMetierException::invalide('Aucune séance n\'a pu être encodée.', ['seances' => collect($rejetees)->pluck('raison')->unique()->values()->all() ?: ['Aucune séance.']]);
            }

            return ['creees' => $creees, 'rejetees' => $rejetees];
        });
    }

    /** Comme pour le professeur, on n'encode pas au-delà de la fin du mois en cours (Europe/Brussels). */
    private function auDelaDuMoisCourant(CourseSession $s): bool
    {
        return $s->date->toDateString() > Carbon::now('Europe/Brussels')->endOfMonth()->toDateString();
    }
}
