<?php

namespace App\Http\Controllers;

use App\Models\Professeur;
use App\Services\DocumentsPaieService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** PAIE-01 : documents de paie consolidés — « Mes documents » (professeur) et dossier d'un professeur (staff). */
class DocumentsPaieController extends Controller
{
    public function __construct(private readonly DocumentsPaieService $service) {}

    public function moi(Request $request): JsonResponse
    {
        $prof = $request->user()->professeur;
        abort_if($prof === null, 403, 'Action non autorisée.');

        return response()->json($this->service->liste($prof, $this->annee($request)));
    }

    public function index(Request $request, Professeur $professeur): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403, 'Action non autorisée.');

        return response()->json($this->service->liste($professeur, $this->annee($request)));
    }

    public function zip(Request $request, Professeur $professeur)
    {
        abort_unless($request->user()->isStaff(), 403, 'Action non autorisée.');
        $annee = $this->annee($request);
        abort_if($annee === null, 422, 'Année requise.');

        $chemin = $this->service->zipAnnuel($professeur, $annee, $request->user());
        abort_if($chemin === null, 404, 'Aucun document pour cette année.');

        $nom = sprintf('dossier-paie-%s-%d.zip', preg_replace('/[^A-Za-z0-9]+/', '-', trim($professeur->nom)), $annee);

        return response()->download($chemin, $nom, ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }

    private function annee(Request $request): ?int
    {
        $v = $request->validate(['annee' => ['nullable', 'integer', 'min:2020', 'max:2100']]);

        return isset($v['annee']) ? (int) $v['annee'] : null;
    }
}
