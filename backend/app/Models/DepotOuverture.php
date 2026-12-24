<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** DEP-02 : dépôt ouvert pour une séance. Le code ne vaut que pendant la séance. */
class DepotOuverture extends Model
{
    protected $table = 'depot_ouvertures';

    protected $fillable = ['course_session_id', 'code_hash', 'code_chiffre', 'ferme_le', 'ouvert_par'];

    protected $hidden = ['code_hash', 'code_chiffre'];

    protected function casts(): array
    {
        return ['ferme_le' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(CourseSession::class, 'course_session_id');
    }

    /** La séance a-t-elle lieu en ce moment (heure de Bruxelles) ? */
    public static function enCours(CourseSession $session): bool
    {
        $maintenant = Carbon::now('Europe/Brussels');
        $heure = $maintenant->format('H:i:s');

        return $session->statut !== CourseSession::STATUT_ANNULEE
            && $session->date->toDateString() === $maintenant->toDateString()
            && $heure >= substr($session->heure_debut.':00', 0, 8)
            && $heure < substr($session->heure_fin.':00', 0, 8);
    }

    /** Revérifié à chaque requête enfant : non fermé, séance en cours, classe non archivée. */
    public function active(): bool
    {
        return $this->ferme_le === null && $this->session !== null && self::enCours($this->session)
            && $this->session->classe->statut !== Classe::STATUT_ARCHIVEE;
    }
}
