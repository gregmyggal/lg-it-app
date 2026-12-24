<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Professeur;
use App\Models\Timesheet;
use App\Services\ClasseProfesseurAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PrepareScolarite;
use Tests\TestCase;

/** CLS-09 : les classes archivées sont masquées par défaut, leur historique reste visible. */
class ClasseArchiveeMasqueeTest extends TestCase
{
    use PrepareScolarite;
    use RefreshDatabase;

    private Classe $classe;

    private Professeur $alice;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-15 10:00:00');
        $this->classe = $this->classeAvecSessions($this->annee());
        $this->alice = Professeur::factory()->create();
        app(ClasseProfesseurAssignmentService::class)->assigner($this->classe, $this->alice, ['date_debut' => '2026-10-01']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function archiver(): void
    {
        $this->classe->update(['statut' => Classe::STATUT_ARCHIVEE]);
    }

    /** @return list<int> */
    private function ids(string $url): array
    {
        return collect($this->getJson($url)->assertOk()->json('data'))->pluck('id')->all();
    }

    public function test_la_liste_exclut_les_archivees_sauf_demande(): void
    {
        $this->actingAsRole('directeur');
        $this->archiver();

        $this->getJson('/api/classes')->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.archivees_masquees', 1);
        $this->assertSame([$this->classe->id], $this->ids('/api/classes?statut=toutes'));
        $this->assertSame([$this->classe->id], $this->ids('/api/classes?statut=archivee'));
    }

    public function test_les_seances_a_venir_sont_masquees_puis_reviennent_a_la_reactivation(): void
    {
        $this->actingAsRole('directeur');
        $toutes = $this->ids('/api/sessions?per_page=100');
        $passees = $this->classe->sessions()->where('date', '<', '2026-10-15')->pluck('id')->all();
        $this->assertNotEmpty($passees);

        $this->archiver();
        $this->assertEqualsCanonicalizing($passees, $this->ids('/api/sessions?per_page=100'));
        // Classe demandée explicitement : tout reste consultable.
        $this->assertCount(count($toutes), $this->ids("/api/sessions?per_page=100&classe_id={$this->classe->id}"));

        $this->classe->update(['statut' => Classe::STATUT_ACTIVE]);
        $this->assertCount(count($toutes), $this->ids('/api/sessions?per_page=100'));
    }

    public function test_une_seance_a_venir_avec_des_heures_reste_visible(): void
    {
        $seance = $this->classe->sessions()->where('date', '>', '2026-10-15')->firstOrFail();
        Timesheet::create([
            'professeur_id' => $this->alice->id,
            'course_session_id' => $seance->id,
            'cours_id' => $seance->classePeriode->cours_id,
            'date_prestation' => $seance->date->toDateString(),
            'nombre_heures' => 3,
        ]);
        $this->archiver();
        $this->actingAsRole('directeur');

        $this->assertContains($seance->id, $this->ids('/api/sessions?per_page=100'));
    }

    public function test_mes_classes_masque_les_archivees_sauf_case_cochee(): void
    {
        $this->archiver();
        Sanctum::actingAs($this->alice->user);

        $this->getJson('/api/mes-classes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/mes-classes?inclure_terminees=1')->assertOk()->assertJsonCount(1, 'data');
    }
}
