<?php

namespace App\Services;

use App\Models\ClasseEnfant;
use App\Models\CourseSession;
use App\Models\DepotEspace;
use App\Models\DepotFichier;
use App\Models\DepotPartage;
use Illuminate\Support\Carbon;

/**
 * DEP-01/02 : durée de conservation des fichiers.
 * - Stage : 60 jours après l'expiration (ou la révocation) du dernier lien, ou après le dépôt si jamais partagé.
 * - Cours : 60 jours après la dernière séance de la période (du cours entier pour un fichier sans séance), partagé ou non,
 *   mais jamais tant qu'un lien est encore actif ni moins de 60 jours après le dépôt.
 * Les copies chiffrées de token des liens échus sont effacées.
 */
class DepotPurgeService
{
    public const RETENTION_JOURS = 60;

    public function __construct(private readonly DepotService $depot) {}

    /** @return array{fichiers: int, partages: int, tokens: int} */
    public function purger(bool $simulation = false): array
    {
        $limite = now()->subDays(self::RETENTION_JOURS);
        $this->fins = [];
        $fichiers = 0;

        DepotFichier::where('created_at', '<', $limite)->with(['partages', 'espace.classe', 'espace.session'])
            ->chunkById(100, function ($lot) use ($limite, $simulation, &$fichiers) {
                foreach ($lot as $fichier) {
                    if ($this->estPerime($fichier, $limite)) {
                        $fichiers++;
                        if (! $simulation) {
                            $this->depot->supprimer($fichier);
                        }
                    }
                }
            });

        // Liens échus depuis plus de 60 jours et vidés de leurs fichiers : on supprime aussi leurs statistiques et leur journal d'envoi.
        $partagesVides = DepotPartage::where('expire_le', '<', $limite)->whereDoesntHave('fichiers');
        $partages = $simulation ? $partagesVides->count() : $partagesVides->delete();

        // Copie chiffrée du token : inutile dès que le lien est échu.
        $tokensEchus = DepotPartage::whereNotNull('token_chiffre')->where('expire_le', '<', now());
        $tokens = $simulation ? $tokensEchus->count() : $tokensEchus->update(['token_chiffre' => null]);

        if (! $simulation) {
            DepotEspace::whereDoesntHave('fichiers')->delete();
        }

        // DEP-02 : la liste des enfants (prénoms, images) part 60 jours après la dernière séance de la classe.
        if (! $simulation) {
            ClasseEnfant::whereDoesntHave('classe.sessions', fn ($q) => $q->where('date', '>=', $limite->toDateString()))
                ->where('created_at', '<', $limite)->delete();
        }

        return ['fichiers' => $fichiers, 'partages' => $partages, 'tokens' => $tokens];
    }

    /** @var array<string, ?string> dernière séance par classe ou période, mise en cache le temps d'une purge */
    private array $fins = [];

    private function estPerime(DepotFichier $fichier, Carbon $limite): bool
    {
        $finLien = $fichier->partages->map->finEffective()->max();
        if ($fichier->espace->classe->isStage()) {
            return ($finLien ?? $fichier->created_at)->lt($limite);
        }

        if ($finLien !== null && $finLien->isFuture()) {
            return false;
        }
        $finCours = $this->derniereSeance($fichier);

        // Classe sans aucune séance : on retombe sur la date de dépôt (déjà antérieure à la limite).
        return $finCours === null || $finCours < $limite->toDateString();
    }

    private function derniereSeance(DepotFichier $fichier): ?string
    {
        $periode = $fichier->espace->session?->classe_periode_id;
        $cle = $periode !== null ? "p$periode" : 'c'.$fichier->espace->classe_id;

        if (! array_key_exists($cle, $this->fins)) {
            $date = CourseSession::where('statut', '!=', CourseSession::STATUT_ANNULEE)
                ->when($periode !== null, fn ($q) => $q->where('classe_periode_id', $periode), fn ($q) => $q->where('classe_id', $fichier->espace->classe_id))
                ->max('date');
            $this->fins[$cle] = $date === null ? null : substr((string) $date, 0, 10);
        }

        return $this->fins[$cle];
    }
}
