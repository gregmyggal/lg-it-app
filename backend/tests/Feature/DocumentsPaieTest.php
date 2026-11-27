<?php

namespace Tests\Feature;

use App\Models\AccesDonneeSensible;
use App\Models\Professeur;
use App\Models\ProfesseurTarif;
use App\Models\Timesheet;
use App\Models\TimesheetPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PrepareScolarite;
use Tests\Concerns\SigneMois;
use Tests\TestCase;

/** PAIE-01 : documents de paie consolidés (professeur : les siens ; staff : dossier d'un professeur) et zip annuel. */
class DocumentsPaieTest extends TestCase
{
    use PrepareScolarite;
    use RefreshDatabase;
    use SigneMois;

    private Professeur $prof;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->prof = Professeur::factory()->create(['compte_bancaire' => 'BE68539007547034']);
        ProfesseurTarif::create(['professeur_id' => $this->prof->id, 'tarif_horaire_eur' => 11.75, 'date_debut' => '2026-01-01']);
    }

    private function ligne(string $date): void
    {
        Timesheet::create([
            'professeur_id' => $this->prof->id, 'date_prestation' => $date, 'nombre_heures' => 2,
            'type_activite' => 'animation', 'statut_validation' => 'confirme',
        ]);
    }

    /** Mois signé par le professeur puis fiche générée par la direction. */
    private function moisSigneEtGenere(string $date, int $annee, int $mois): void
    {
        $this->ligne($date);
        Sanctum::actingAs($this->prof->user);
        $this->signerMois($this->prof->id, $annee, $mois)->assertOk();
        $this->actingAsRole('directeur');
        $this->postJson("/api/professeurs/{$this->prof->id}/timesheet-pdfs", ['annee' => $annee, 'mois' => $mois])->assertCreated();
    }

    public function test_le_professeur_voit_ses_documents_consolides_et_signes(): void
    {
        $this->creerSignature($this->prof->user);
        $this->moisSigneEtGenere('2026-10-05', 2026, 10);

        Sanctum::actingAs($this->prof->user);
        $r = $this->getJson('/api/mes-documents')->assertOk();
        $r->assertJsonPath('annee', 2026)->assertJsonPath('documents.0.mois', 10)
            ->assertJsonPath('documents.0.statut', 'signee')->assertJsonPath('documents.0.version', 1);
        $this->assertNotNull($r->json('documents.0.signe_le'));
    }

    public function test_un_mois_modifie_apres_signature_redevient_a_signer(): void
    {
        $this->creerSignature($this->prof->user);
        $this->moisSigneEtGenere('2026-10-05', 2026, 10);
        $this->ligne('2026-10-20'); // contenu différent de ce qui a été signé

        Sanctum::actingAs($this->prof->user);
        $this->getJson('/api/mes-documents?annee=2026')->assertOk()->assertJsonPath('documents.0.statut', 'a_signer');
    }

    public function test_les_versions_precedentes_sont_listees_sous_la_version_active(): void
    {
        $this->creerSignature($this->prof->user);
        $this->moisSigneEtGenere('2026-10-05', 2026, 10);
        $v1 = TimesheetPdf::where('professeur_id', $this->prof->id)->firstOrFail();
        TimesheetPdf::create([
            'professeur_id' => $this->prof->id, 'annee' => 2026, 'mois' => 10, 'version' => 2, 'chemin' => $v1->chemin,
            'total_eur' => 99, 'generated_at' => now(),
        ]);

        Sanctum::actingAs($this->prof->user);
        $this->getJson('/api/mes-documents')->assertOk()
            ->assertJsonPath('documents.0.version', 2)->assertJsonPath('documents.0.versions_precedentes.0.version', 1);
    }

    public function test_sans_document_la_liste_est_vide(): void
    {
        Sanctum::actingAs($this->prof->user);
        $this->getJson('/api/mes-documents')->assertOk()->assertJsonPath('documents', [])->assertJsonPath('annees', []);
    }

    public function test_un_compte_sans_fiche_professeur_est_refuse(): void
    {
        $this->actingAsRole('directeur');
        $this->getJson('/api/mes-documents')->assertForbidden();
    }

    public function test_le_staff_ouvre_le_dossier_d_un_professeur_mais_pas_un_autre_professeur(): void
    {
        $this->creerSignature($this->prof->user);
        $this->moisSigneEtGenere('2026-10-05', 2026, 10);

        $this->getJson("/api/professeurs/{$this->prof->id}/documents")->assertOk()->assertJsonPath('documents.0.statut', 'signee');

        $autre = Professeur::factory()->create();
        Sanctum::actingAs($autre->user);
        $this->getJson("/api/professeurs/{$this->prof->id}/documents")->assertForbidden();
        $this->getJson("/api/professeurs/{$this->prof->id}/documents/zip?annee=2026")->assertForbidden();
        $this->getJson('/api/mes-documents')->assertOk()->assertJsonPath('documents', []); // jamais ceux d'un autre
    }

    public function test_zip_annuel_reserve_au_staff_journalise_et_404_sans_document(): void
    {
        $this->creerSignature($this->prof->user);
        $this->moisSigneEtGenere('2026-10-05', 2026, 10);

        $r = $this->get("/api/professeurs/{$this->prof->id}/documents/zip?annee=2026")->assertOk();
        $this->assertStringContainsString('dossier-paie-', $r->headers->get('content-disposition'));
        $this->assertDatabaseHas('acces_donnees_sensibles', ['professeur_id' => $this->prof->id, 'action' => AccesDonneeSensible::EXPORT_ZIP]);

        $this->getJson("/api/professeurs/{$this->prof->id}/documents/zip?annee=2025")->assertNotFound();
        $this->getJson("/api/professeurs/{$this->prof->id}/documents/zip")->assertStatus(422);
    }
}
