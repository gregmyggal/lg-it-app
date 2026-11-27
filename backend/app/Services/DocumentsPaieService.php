<?php

namespace App\Services;

use App\Models\AccesDonneeSensible;
use App\Models\Professeur;
use App\Models\TimesheetPdf;
use App\Models\TimesheetSignature;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * PAIE-01 : documents de paie consolidés d'un professeur (toutes années). Un « document » = la dernière version de la
 * fiche PDF d'un mois + l'état de sa signature ; les versions précédentes sont listées à part. Aucun stockage nouveau.
 */
class DocumentsPaieService
{
    public const STATUT_SIGNEE = 'signee';

    public const STATUT_A_SIGNER = 'a_signer';

    public const STATUT_FICHE_EN_ATTENTE = 'fiche_en_attente';

    public function __construct(private readonly SignatureNumeriqueService $signatures, private readonly JournalAccesService $journal) {}

    /** @return array{annees: list<int>, annee: int, documents: list<array<string, mixed>>} */
    public function liste(Professeur $prof, ?int $annee = null): array
    {
        $annees = $this->annees($prof);
        $annee ??= $annees[0] ?? (int) now()->year;

        $pdfs = TimesheetPdf::where(['professeur_id' => $prof->id, 'annee' => $annee])->orderByDesc('version')->get()->groupBy('mois');
        $mois = $pdfs->keys()->merge(
            TimesheetSignature::where(['professeur_id' => $prof->id, 'annee' => $annee, 'statut' => TimesheetSignature::STATUT_VALIDE])->pluck('mois')
        )->unique()->sortDesc()->values();

        $documents = $mois->map(function (int $m) use ($prof, $annee, $pdfs) {
            $versions = $pdfs->get($m, collect());
            /** @var TimesheetPdf|null $pdf */
            $pdf = $versions->first();
            $sig = $this->signatures->derniere($prof, $annee, $m);
            $valide = $sig !== null && ! $this->signatures->estPerimee($sig);

            return [
                'annee' => $annee,
                'mois' => $m,
                'statut' => match (true) {
                    $pdf === null => self::STATUT_FICHE_EN_ATTENTE,
                    $valide => self::STATUT_SIGNEE,
                    default => self::STATUT_A_SIGNER,
                },
                'pdf_id' => $pdf?->id,
                'version' => $pdf?->version,
                'total_eur' => $pdf?->total_eur,
                'employeur' => $pdf?->employeur_snapshot['nom'] ?? null,
                'genere_le' => $pdf?->generated_at,
                'signe_le' => $valide ? $sig->signed_at : null,
                'signature_id' => $valide ? $sig->public_id : null,
                'nom_fichier' => $pdf?->nomFichier(),
                'versions_precedentes' => $versions->slice(1)->values()->map(fn (TimesheetPdf $v) => [
                    'pdf_id' => $v->id, 'version' => $v->version, 'genere_le' => $v->generated_at, 'nom_fichier' => $v->nomFichier(),
                ])->all(),
            ];
        })->all();

        return ['annees' => $annees, 'annee' => $annee, 'documents' => $documents];
    }

    /** Années pour lesquelles le professeur a au moins une fiche ou une signature, la plus récente d'abord. */
    public function annees(Professeur $prof): array
    {
        return TimesheetPdf::where('professeur_id', $prof->id)->pluck('annee')
            ->merge(TimesheetSignature::where('professeur_id', $prof->id)->pluck('annee'))
            ->map(fn ($a) => (int) $a)->unique()->sortDesc()->values()->all();
    }

    /** Zip de l'année : dernière version de chaque mois + index.csv. Retourne null si aucun document. */
    public function zipAnnuel(Professeur $prof, int $annee, User $acteur): ?string
    {
        $dernieres = TimesheetPdf::where(['professeur_id' => $prof->id, 'annee' => $annee])->orderBy('mois')->orderByDesc('version')->get()
            ->unique('mois')->values();
        if ($dernieres->isEmpty()) {
            return null;
        }

        $chemin = tempnam(sys_get_temp_dir(), 'dossier');
        $zip = new ZipArchive;
        $zip->open($chemin, ZipArchive::OVERWRITE);
        $index = ["mois;version;employeur;total_eur;fichier"];
        foreach ($dernieres as $pdf) {
            if (! Storage::disk('local')->exists($pdf->chemin)) {
                continue;
            }
            $zip->addFromString($pdf->nomFichier(), Storage::disk('local')->get($pdf->chemin));
            $index[] = implode(';', [sprintf('%04d-%02d', $pdf->annee, $pdf->mois), $pdf->version, str_replace(';', ',', (string) ($pdf->employeur_snapshot['nom'] ?? '')), number_format((float) $pdf->total_eur, 2, ',', ''), $pdf->nomFichier()]);
        }
        $zip->addFromString('index.csv', "\xEF\xBB\xBF".implode("\r\n", $index)."\r\n");
        $zip->close();

        $this->journal->enregistrer($acteur, $prof, AccesDonneeSensible::EXPORT_ZIP);

        return $chemin;
    }
}
