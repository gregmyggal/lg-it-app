<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** DEP-01 : fichier déposé (réalisation d'un enfant). Le contenu vit sur le disque privé, jamais servi tel quel. */
class DepotFichier extends Model
{
    protected $table = 'depot_fichiers';

    protected $fillable = ['depot_espace_id', 'nom_original', 'chemin', 'mime', 'taille', 'libelle', 'depose_par', 'enfant_id', 'valide_le', 'par_enfant'];

    protected function casts(): array
    {
        return ['taille' => 'integer', 'valide_le' => 'datetime', 'par_enfant' => 'boolean'];
    }

    /**
     * DEP-04 : à qui est ce travail ? Enfant de la liste, sinon prénom saisi par un enfant hors liste.
     * Null pour les fichiers déposés par l'équipe.
     */
    public function proprietaire(): ?string
    {
        if ($this->enfant_id !== null) {
            return 'enfant:'.$this->enfant_id;
        }

        return $this->par_enfant ? 'prenom:'.mb_strtolower((string) $this->libelle) : null;
    }

    public function espace(): BelongsTo
    {
        return $this->belongsTo(DepotEspace::class, 'depot_espace_id');
    }

    public function partages(): BelongsToMany
    {
        return $this->belongsToMany(DepotPartage::class, 'depot_partage_fichiers', 'fichier_id', 'partage_id');
    }

    public function deposePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'depose_par');
    }
}
