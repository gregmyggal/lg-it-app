<?php

namespace App\Services;

use App\Exceptions\RegleMetierException;
use App\Models\Timesheet;
use App\Models\TimesheetAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * TS-01 T1 : adaptation d'une saisie soumise ou confirmée par le directeur/admin, avec motif obligatoire et trace.
 * Le total du mois n'est pas contraint ici (c'est le lissage, TS-01 T3) ; la date reste dans le mois d'origine.
 * Une saisie confirmée perd la signature du professeur : il devra reconfirmer (statuts dédiés : TS-01 T4).
 */
class TimesheetAdaptationService
{
    public const CHAMPS = ['nombre_heures', 'date_prestation', 'type_activite'];

    public function __construct(private readonly TimesheetVersionService $versions) {}

    /** @param array<string, mixed> $changements sous-ensemble de CHAMPS */
    public function adapter(Timesheet $timesheet, User $auteur, array $changements, string $motif): Timesheet
    {
        return DB::transaction(function () use ($timesheet, $auteur, $changements, $motif) {
            $timesheet = Timesheet::lockForUpdate()->findOrFail($timesheet->id);

            if (! in_array($timesheet->statut_validation, [Timesheet::STATUT_BROUILLON, Timesheet::STATUT_SOUMIS, Timesheet::STATUT_CONFIRME, Timesheet::STATUT_CONTESTE], true)) {
                throw RegleMetierException::invalide('Les saisies générées (PDF) ne peuvent pas être adaptées.');
            }

            if (isset($changements['date_prestation'])) {
                if ($timesheet->course_session_id !== null) {
                    throw RegleMetierException::invalide('La date d\'une saisie liée à une session ne peut pas être modifiée.', ['date_prestation' => ['Date liée à la session.']]);
                }
                if (substr((string) $changements['date_prestation'], 0, 7) !== $timesheet->date_prestation->format('Y-m')) {
                    throw RegleMetierException::invalide('La date doit rester dans le mois de la saisie.', ['date_prestation' => ['Hors du mois.']]);
                }
            }

            $avant = $apres = [];
            foreach (self::CHAMPS as $champ) {
                if (! array_key_exists($champ, $changements)) {
                    continue;
                }
                $ancienne = $this->normaliser($champ, $timesheet->{$champ});
                $nouvelle = $this->normaliser($champ, $changements[$champ]);
                if ($ancienne !== $nouvelle) {
                    $avant[$champ] = $ancienne;
                    $apres[$champ] = $nouvelle;
                }
            }

            if ($apres === []) {
                throw RegleMetierException::invalide('Aucune modification à enregistrer.');
            }

            $timesheet->fill($apres);
            if ($timesheet->statut_validation === Timesheet::STATUT_CONFIRME) {
                $timesheet->signature_professeur = null;
            }
            $timesheet->save();

            TimesheetAudit::create([
                'timesheet_id' => $timesheet->id,
                'professeur_id' => $timesheet->professeur_id,
                'user_id' => $auteur->id,
                'action' => TimesheetAudit::ACTION_ADAPTATION,
                'avant' => $avant,
                'apres' => $apres,
                'motif' => $motif,
            ]);

            // TS-04 : un mois déjà validé change de contenu, nouvelle version validée (v+1) dans la même transaction.
            $this->versions->actualiserValidee($timesheet->professeur, (int) $timesheet->date_prestation->format('Y'), (int) $timesheet->date_prestation->format('n'), $auteur);

            return $timesheet;
        });
    }

    /**
     * TS-09 : suppression d'une ligne EN BROUILLON par la direction/admin. La trace (contenu de la ligne + motif) survit
     * à la ligne : `timesheet_id` passe à NULL.
     */
    public function supprimer(Timesheet $timesheet, User $auteur, string $motif): void
    {
        DB::transaction(function () use ($timesheet, $auteur, $motif) {
            $timesheet = Timesheet::lockForUpdate()->findOrFail($timesheet->id);
            if ($timesheet->statut_validation !== Timesheet::STATUT_BROUILLON) {
                throw RegleMetierException::invalide('Seule une ligne en brouillon peut être supprimée : remettez d\'abord le mois en brouillon.');
            }

            TimesheetAudit::create([
                'timesheet_id' => $timesheet->id,
                'professeur_id' => $timesheet->professeur_id,
                'user_id' => $auteur->id,
                'action' => TimesheetAudit::ACTION_SUPPRESSION_DIRECTION,
                'avant' => [
                    'date_prestation' => $timesheet->date_prestation->toDateString(),
                    'type_activite' => $timesheet->type_activite,
                    'nombre_heures' => round((float) $timesheet->nombre_heures, 2),
                    'course_session_id' => $timesheet->course_session_id,
                ],
                'apres' => [],
                'motif' => $motif,
            ]);
            $timesheet->delete();
        });
    }

    private function normaliser(string $champ, mixed $valeur): mixed
    {
        return match ($champ) {
            'nombre_heures' => round((float) $valeur, 2),
            'date_prestation' => substr((string) ($valeur instanceof \DateTimeInterface ? $valeur->format('Y-m-d') : $valeur), 0, 10),
            default => (string) $valeur,
        };
    }
}
