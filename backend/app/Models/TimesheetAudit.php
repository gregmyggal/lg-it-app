<?php

namespace App\Models;

use App\Models\Concerns\SansUpdatedAt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimesheetAudit extends Model
{
    use SansUpdatedAt;

    public const UPDATED_AT = null;

    public const ACTION_ADAPTATION = 'adaptation';

    public const ACTION_LISSAGE = 'lissage';

    public const ACTION_CONTESTATION = 'contestation';

    public const ACTION_REPONSE = 'reponse_contestation';

    /** TS-02 : mois renvoyé en brouillon au professeur par la direction. */
    public const ACTION_REMISE_BROUILLON = 'remise_brouillon';

    public const ACTION_DEVERROUILLAGE = 'deverrouillage';

    /** TS-05 : mois soumis par la direction à la place du professeur (une trace par saisie). */
    public const ACTION_SOUMISSION_FORCEE = 'soumission_forcee';

    /** TS-07 : heures ajoutées par la direction/admin au mois en brouillon d'un professeur (motif = commentaire de la ligne). */
    public const ACTION_AJOUT_DIRECTION = 'ajout_direction';

    /** Ligne supprimée par la direction/admin (mois en brouillon) ; `avant` garde le contenu de la ligne, motif obligatoire. */
    public const ACTION_SUPPRESSION_DIRECTION = 'suppression_direction';

    /** TS-10 : ligne d'heures libres rattachée à une séance par la direction/admin (avant/après : séance, date, cours, type, heures). */
    public const ACTION_ASSOCIATION_SEANCE = 'association_seance';

    /** CLS-08 : heure détachée de sa séance lors de la suppression forcée de la classe. */
    public const ACTION_CLASSE_SUPPRIMEE = 'classe_supprimee';

    protected $fillable = ['timesheet_id', 'professeur_id', 'user_id', 'action', 'avant', 'apres', 'motif'];

    protected $casts = ['avant' => 'array', 'apres' => 'array'];

    public function timesheet(): BelongsTo
    {
        return $this->belongsTo(Timesheet::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
