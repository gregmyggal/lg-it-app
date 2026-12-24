<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** DEP-02 : enfant d'une classe (prénom ou pseudo, avatar, 2 images secrètes hachées). Aucun nom de famille. */
class ClasseEnfant extends Model
{
    public const ESSAIS_MAX = 3;

    protected $table = 'classe_enfants';

    protected $fillable = ['classe_id', 'prenom', 'avatar', 'images_hash', 'echecs'];

    protected $hidden = ['images_hash'];

    protected function casts(): array
    {
        return ['echecs' => 'integer'];
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    public function bloque(): bool
    {
        return $this->echecs >= self::ESSAIS_MAX;
    }

    /** « 🦊 Léa » : libellé des fichiers, distinct même avec deux enfants du même prénom. */
    public function libelle(): string
    {
        return (config('depot.avatars')[$this->avatar] ?? '').' '.$this->prenom;
    }
}
