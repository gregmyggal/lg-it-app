<?php

namespace App\Services;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ClasseEnfant;
use App\Models\DepotFichier;
use App\Models\DepotOuverture;
use App\Models\DepotPartage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * DEP-03 : suppression définitive des espaces enfants (fiche + fichiers déposés par l'enfant), à la demande de la direction.
 * Les fichiers ajoutés par l'équipe ne sont jamais touchés. Un lien parent actif vidé de ses fichiers est désactivé.
 */
class EspacesEnfantsService
{
    public function __construct(
        private readonly DepotService $depot,
        private readonly DepotPartageService $partages,
    ) {}

    /** Ce que la suppression emporterait, pour l'annoncer avant de confirmer. */
    public function apercu(Classe $classe): array
    {
        $enfants = ClasseEnfant::where('classe_id', $classe->id)->orderBy('prenom')->orderBy('id')->get();
        $fichiers = $this->fichiers($classe)->with('partages')->get();

        return [
            'nb_fiches' => $enfants->count(),
            'nb_fichiers' => $fichiers->count(),
            'nb_a_ranger' => $fichiers->whereNull('enfant_id')->count(),
            'nb_non_verifies' => $fichiers->whereNull('valide_le')->count(),
            'nb_equipe' => DepotFichier::where('par_enfant', false)->whereHas('espace', fn ($q) => $q->where('classe_id', $classe->id))->count(),
            'depot_ouvert' => DepotOuverture::whereIn('course_session_id', $classe->sessions()->pluck('id'))->whereNull('ferme_le')
                ->with('session.classe')->get()->contains(fn (DepotOuverture $o) => $o->active()),
            ...$this->liens($fichiers),
            'enfants' => $enfants->map(function (ClasseEnfant $e) use ($fichiers) {
                $siens = $fichiers->where('enfant_id', $e->id);

                return [
                    'id' => $e->id,
                    'nb_fichiers' => $siens->count(),
                    // Fichiers « à ranger » au même prénom : ils ne partent pas avec cet enfant.
                    'nb_a_ranger' => $fichiers->whereNull('enfant_id')->filter(fn ($f) => mb_strtolower((string) $f->libelle) === mb_strtolower('❓ '.$e->prenom))->count(),
                    ...$this->liens($siens),
                ];
            })->values(),
        ];
    }

    public function supprimerEnfant(ClasseEnfant $enfant): void
    {
        DB::transaction(function () use ($enfant) {
            $this->supprimerFichiers($this->fichiers($enfant->classe)->where('enfant_id', $enfant->id)->with('partages')->get());
            $enfant->delete();
        });
    }

    /** @return array{fiches: int, fichiers: int} */
    public function supprimerTout(Classe $classe): array
    {
        return DB::transaction(function () use ($classe) {
            DepotOuverture::whereIn('course_session_id', $classe->sessions()->pluck('id'))->whereNull('ferme_le')->update(['ferme_le' => now()]);
            $fichiers = $this->fichiers($classe)->with('partages')->get();
            $this->supprimerFichiers($fichiers);
            $fiches = ClasseEnfant::where('classe_id', $classe->id)->delete();

            return ['fiches' => $fiches, 'fichiers' => $fichiers->count()];
        });
    }

    /** Classes de l'année sans séance à venir qui ont encore des espaces ; les autres (en cours) sont seulement comptées. */
    public function apercuAnnee(AnneeScolaire $annee): array
    {
        [$terminees, $enCours] = $this->classesAvecEspaces($annee)->partition(fn (Classe $c) => $this->terminee($c));
        $apercus = $terminees->map(fn (Classe $c) => $this->apercu($c));

        return [
            'nb_classes' => $terminees->count(),
            'nb_classes_en_cours' => $enCours->count(),
            'nb_fiches' => $apercus->sum('nb_fiches'),
            'nb_fichiers' => $apercus->sum('nb_fichiers'),
            'nb_liens_touches' => $apercus->sum('nb_liens_touches'),
            'nb_liens_desactives' => $apercus->sum('nb_liens_desactives'),
        ];
    }

    /** @return array{classes: int, fiches: int, fichiers: int} */
    public function supprimerAnnee(AnneeScolaire $annee): array
    {
        $resultats = $this->classesAvecEspaces($annee)->filter(fn (Classe $c) => $this->terminee($c))->map(fn (Classe $c) => $this->supprimerTout($c));

        return ['classes' => $resultats->count(), 'fiches' => $resultats->sum('fiches'), 'fichiers' => $resultats->sum('fichiers')];
    }

    private function classesAvecEspaces(AnneeScolaire $annee): Collection
    {
        return Classe::where('annee_scolaire_id', $annee->id)->get()
            ->filter(fn (Classe $c) => ClasseEnfant::where('classe_id', $c->id)->exists() || $this->fichiers($c)->exists())->values();
    }

    private function terminee(Classe $classe): bool
    {
        return ! $classe->sessionsActives()->whereDate('date', '>=', now('Europe/Brussels')->toDateString())->exists();
    }

    private function fichiers(Classe $classe)
    {
        return DepotFichier::where('par_enfant', true)->whereHas('espace', fn ($q) => $q->where('classe_id', $classe->id));
    }

    /** Liens actifs qui perdraient des fichiers, dont ceux qui n'en auraient plus aucun. */
    private function liens(Collection $fichiers): array
    {
        $touches = $this->liensActifs($fichiers);

        return [
            'nb_liens_touches' => $touches->count(),
            'nb_liens_desactives' => $touches->filter(fn (DepotPartage $p) => $this->seraitVide($p, $fichiers))->count(),
        ];
    }

    private function liensActifs(Collection $fichiers): Collection
    {
        return $fichiers->flatMap->partages->unique('id')->filter(fn (DepotPartage $p) => $p->statut() === DepotPartage::STATUT_ACTIF)->values();
    }

    private function seraitVide(DepotPartage $partage, Collection $fichiers): bool
    {
        return ! $partage->fichiers()->whereNotIn('depot_fichiers.id', $fichiers->pluck('id'))->exists();
    }

    private function supprimerFichiers(Collection $fichiers): void
    {
        foreach ($fichiers->flatMap->partages->unique('id') as $partage) {
            if ($this->seraitVide($partage, $fichiers)) {
                $this->partages->revoquer($partage);
                $partage->update(['libelle' => null]); // Le libellé porte le prénom de l'enfant.
            }
        }
        $fichiers->each(fn (DepotFichier $f) => $this->depot->supprimer($f));
    }
}
