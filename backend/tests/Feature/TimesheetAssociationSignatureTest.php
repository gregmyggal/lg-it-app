<?php

namespace Tests\Feature;

use App\Models\CourseSession;
use App\Models\Professeur;
use App\Models\ProfesseurTarif;
use App\Models\Timesheet;
use App\Models\TimesheetSignature;
use App\Models\TimesheetVersion;
use App\Services\ClasseProfesseurAssignmentService;
use App\Services\SignatureNumeriqueService;
use App\Services\TimesheetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PrepareScolarite;
use Tests\Concerns\SigneMois;
use Tests\TestCase;

/** TS-10 : sur une ligne confirmée (signée), le rattachement est un lien pur : la signature est conservée. */
class TimesheetAssociationSignatureTest extends TestCase
{
    use PrepareScolarite;
    use RefreshDatabase;
    use SigneMois;

    private Professeur $alice;

    private CourseSession $seance;

    private Timesheet $libre;

    private int $annee;

    private int $mois;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-09-30 10:00:00');
        $classe = $this->classeAvecSessions($this->annee());
        $this->alice = Professeur::factory()->create(['compte_bancaire' => 'BE68539007547034']);
        app(ClasseProfesseurAssignmentService::class)->assigner($classe, $this->alice);
        ProfesseurTarif::create(['professeur_id' => $this->alice->id, 'tarif_horaire_eur' => 20, 'date_debut' => '2026-01-01']);
        $this->creerSignature($this->alice->user);

        $this->seance = $classe->sessions()->where('bis_rang', 0)->orderBy('seance_numero')->firstOrFail();
        $this->annee = $this->seance->date->year;
        $this->mois = $this->seance->date->month;
        Carbon::setTestNow($this->seance->date->copy()->endOfMonth()->setTime(23, 0));

        $this->libre = Timesheet::create([
            'professeur_id' => $this->alice->id, 'date_prestation' => $this->seance->date->toDateString(),
            'type_activite' => 'cours', 'nombre_heures' => app(TimesheetService::class)->dureeParDefaut($this->seance), 'statut_validation' => 'brouillon',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function validerEtSigner(): TimesheetSignature
    {
        Sanctum::actingAs($this->alice->user);
        $this->postJson('/api/timesheets/soumettre-mois', ['annee' => $this->annee, 'mois' => $this->mois])->assertOk();
        $this->actingAsRole('directeur');
        $this->postJson('/api/timesheets/valider-lot', ['ids' => [$this->libre->id]])->assertOk();
        Sanctum::actingAs($this->alice->user);
        $this->signerMois($this->alice->id, $this->annee, $this->mois)->assertOk();

        return TimesheetSignature::where('professeur_id', $this->alice->id)->firstOrFail();
    }

    private function associer(): \Illuminate\Testing\TestResponse
    {
        $this->actingAsRole('directeur');

        return $this->postJson("/api/professeurs/{$this->alice->id}/timesheets-mois/associer-seance", [
            'timesheet_id' => $this->libre->id, 'course_session_id' => $this->seance->id, 'motif' => 'Heures libres rattachées à la séance',
        ]);
    }

    public function test_lien_pur_sur_ligne_signee_la_signature_est_conservee_et_suit_la_nouvelle_version(): void
    {
        $sig = $this->validerEtSigner();
        $this->assertSame('confirme', $this->libre->fresh()->statut_validation);
        $v1 = TimesheetVersion::where(['professeur_id' => $this->alice->id, 'type' => 'validee', 'statut' => 'active'])->firstOrFail();
        $this->assertSame($v1->id, $sig->version_id);

        $this->associer()->assertOk();

        $t = $this->libre->fresh();
        $this->assertSame($this->seance->id, $t->course_session_id);
        $this->assertSame('cours', $t->type_activite);
        $this->assertSame($this->seance->date->toDateString(), $t->date_prestation->toDateString());
        $this->assertSame('confirme', $t->statut_validation);
        $this->assertNotNull($t->signature_professeur);

        $v2 = TimesheetVersion::where(['professeur_id' => $this->alice->id, 'type' => 'validee', 'statut' => 'active'])->firstOrFail();
        $this->assertSame(2, $v2->numero);
        $sig->refresh();
        $this->assertSame('valide', $sig->statut);
        $this->assertSame($v2->id, $sig->version_id);
        $this->assertSame($v2->content_hash, $sig->version_hash);

        $service = app(SignatureNumeriqueService::class);
        $this->assertFalse($service->estPerimee($sig));
        $this->assertFalse($service->aResigner($this->alice, $this->annee, $this->mois));
        $this->assertTrue($service->sceauValide($sig));
    }

    public function test_ligne_signee_a_une_autre_date_ou_heures_differentes_refusee(): void
    {
        $this->validerEtSigner();

        Timesheet::whereKey($this->libre->id)->update(['nombre_heures' => 1.0]);
        $this->associer()->assertStatus(422);

        Timesheet::whereKey($this->libre->id)->update(['nombre_heures' => app(TimesheetService::class)->dureeParDefaut($this->seance), 'date_prestation' => $this->seance->date->copy()->addDay()->toDateString()]);
        $this->associer()->assertStatus(422);
        $this->assertNull($this->libre->fresh()->course_session_id);
    }
}
