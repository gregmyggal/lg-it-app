<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\CourseSession;
use App\Models\Professeur;
use App\Models\Timesheet;
use App\Models\TimesheetAudit;
use App\Services\ClasseProfesseurAssignmentService;
use App\Services\TimesheetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\PrepareScolarite;
use Tests\TestCase;

/** TS-10 : la direction/admin rattache une ligne d'heures libres à une séance allouée sans heures. */
class TimesheetAssociationSeanceTest extends TestCase
{
    use PrepareScolarite;
    use RefreshDatabase;

    private Classe $classe;

    private Professeur $alice;

    /** @var list<CourseSession> */
    private array $s = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-30 10:00:00');
        $this->classe = $this->classeAvecSessions($this->annee());
        $this->alice = Professeur::factory()->create();
        app(ClasseProfesseurAssignmentService::class)->assigner($this->classe, $this->alice);
        $this->s = $this->classe->sessions()->where('bis_rang', 0)->orderBy('seance_numero')->get()->all();
        Carbon::setTestNow($this->s[0]->date->copy()->endOfMonth()->setTime(23, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function libre(string $statut = 'brouillon', array $attrs = []): Timesheet
    {
        return Timesheet::create($attrs + [
            'professeur_id' => $this->alice->id, 'date_prestation' => $this->s[0]->date->toDateString(),
            'type_activite' => 'animation', 'nombre_heures' => 3.5, 'statut_validation' => $statut,
        ]);
    }

    private function duree(CourseSession $s): float
    {
        return app(TimesheetService::class)->dureeParDefaut($s);
    }

    private function associer(Timesheet $t, CourseSession $s, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson("/api/professeurs/{$this->alice->id}/timesheets-mois/associer-seance", $extra + ['timesheet_id' => $t->id, 'course_session_id' => $s->id, 'motif' => 'Heures libres rattachées à la séance']);
    }

    private function detail(): \Illuminate\Testing\TestResponse
    {
        return $this->getJson("/api/professeurs/{$this->alice->id}/timesheets-mois?annee={$this->s[0]->date->year}&mois={$this->s[0]->date->month}");
    }

    public function test_la_direction_rattache_une_ligne_libre_en_brouillon_la_ligne_est_mise_a_jour(): void
    {
        $dir = $this->actingAsRole('directeur');
        $t = $this->libre('brouillon', ['type_activite' => 'preparation', 'date_prestation' => $this->s[0]->date->copy()->addDay()->toDateString()]);

        $this->associer($t, $this->s[0])->assertOk()->assertJsonPath('ligne.id', $t->id);

        $t->refresh();
        $this->assertSame($this->s[0]->id, $t->course_session_id);
        $this->assertSame($this->s[0]->date->toDateString(), $t->date_prestation->toDateString());
        $this->assertSame('animation', $t->type_activite);
        $this->assertEquals(3.5, $t->nombre_heures);
        $this->assertSame(1, Timesheet::count());
        $audit = TimesheetAudit::where('action', 'association_seance')->firstOrFail();
        $this->assertSame($dir->id, $audit->user_id);
        $this->assertNull($audit->avant['course_session_id']);
        $this->assertSame('preparation', $audit->avant['type_activite']);
        $this->assertSame($this->s[0]->id, $audit->apres['course_session_id']);
        // Aucune notification au professeur.
        $this->assertSame(0, $this->alice->user->notifications()->count());
    }

    public function test_option_duree_de_la_seance(): void
    {
        $this->actingAsRole('admin');
        $t = $this->libre();
        $this->associer($t, $this->s[0], ['heures' => 'seance'])->assertOk();
        $this->assertEquals($this->duree($this->s[0]), $t->fresh()->nombre_heures);
    }

    public function test_la_seance_rattachee_sort_de_la_liste_a_encoder(): void
    {
        $this->actingAsRole('directeur');
        $t = $this->libre();
        $avant = collect($this->detail()->json('encodage_seances.seances'))->pluck('id');
        $this->assertTrue($avant->contains($this->s[0]->id));

        $this->associer($t, $this->s[0])->assertOk();
        $apres = collect($this->detail()->json('encodage_seances.seances'))->pluck('id');
        $this->assertFalse($apres->contains($this->s[0]->id));
    }

    public function test_le_detail_expose_lignes_possibles_et_suggestions(): void
    {
        $this->actingAsRole('directeur');
        $t = $this->libre();
        $loin = $this->libre('brouillon', ['date_prestation' => $this->s[0]->date->copy()->endOfMonth()->toDateString(), 'nombre_heures' => 9]);

        $a = $this->detail()->assertOk()->json('association_seances');
        $this->assertCount(2, $a['lignes_libres']);
        $this->assertContains($this->s[0]->id, $a['lignes_libres'][0]['seances_possibles']);
        $sugg = collect($a['suggestions'])->firstWhere('timesheet_id', $t->id);
        $this->assertSame($this->s[0]->id, $sugg['course_session_id']);
        $this->assertSame('forte', $sugg['score']);
        $this->assertNull(collect($a['suggestions'])->firstWhere('timesheet_id', $loin->id));
    }

    public function test_mois_soumis_heures_identiques_et_animation_sans_remise_en_brouillon(): void
    {
        $this->actingAsRole('directeur');
        $t = $this->libre('soumis', ['nombre_heures' => $this->duree($this->s[0])]);

        $this->associer($t, $this->s[0])->assertOk();
        $this->assertSame($this->s[0]->id, $t->fresh()->course_session_id);
        $this->assertSame('soumis', $t->fresh()->statut_validation);
    }

    public function test_mois_soumis_autre_type_mais_memes_heures_est_corrige_en_animation(): void
    {
        $this->actingAsRole('directeur');
        $prep = $this->libre('soumis', ['nombre_heures' => $this->duree($this->s[0]), 'type_activite' => 'preparation']);

        $this->associer($prep, $this->s[0])->assertOk();
        $this->assertSame('animation', $prep->fresh()->type_activite);
        $this->assertSame('soumis', $prep->fresh()->statut_validation);
    }

    public function test_mois_soumis_heures_differentes_refuse(): void
    {
        $this->actingAsRole('directeur');
        $diff = $this->libre('soumis', ['nombre_heures' => $this->duree($this->s[0]) + 1]);
        $this->associer($diff, $this->s[0])->assertStatus(422);
        $this->associer($diff, $this->s[0], ['heures' => 'seance'])->assertStatus(422);

        $this->assertNull($diff->fresh()->course_session_id);
        $this->assertSame([], collect($this->detail()->json('association_seances.lignes_libres'))->flatMap(fn ($l) => $l['seances_possibles'])->all());
    }

    public function test_ligne_contestee_ou_generee_refusee(): void
    {
        $this->actingAsRole('directeur');
        foreach (['conteste', 'genere'] as $statut) {
            $t = $this->libre($statut, ['nombre_heures' => $this->duree($this->s[0])]);
            $this->associer($t, $this->s[0])->assertStatus(422);
        }
    }

    public function test_ligne_confirmee_meme_date_et_heures_lien_pur_sans_changer_le_type(): void
    {
        $this->actingAsRole('directeur');
        $t = $this->libre('confirme', ['type_activite' => 'cours', 'nombre_heures' => $this->duree($this->s[0])]);
        $this->associer($t, $this->s[0])->assertOk();
        $this->assertSame($this->s[0]->id, $t->fresh()->course_session_id);
        $this->assertSame('cours', $t->fresh()->type_activite);
        $this->assertSame('confirme', $t->fresh()->statut_validation);
    }

    public function test_autre_mois_refuse(): void
    {
        $this->actingAsRole('directeur');
        $t = $this->libre('brouillon', ['date_prestation' => $this->s[0]->date->copy()->subMonth()->toDateString()]);
        $autreMois = collect($this->s)->first(fn ($x) => $x->date->format('Y-m') !== $this->s[0]->date->format('Y-m'));
        $this->associer($t, $autreMois ?? $this->s[0])->assertStatus(422);
        $this->assertNull($t->fresh()->course_session_id);
    }

    public function test_seance_deja_encodee_annulee_ou_non_allouee_refusee(): void
    {
        $this->actingAsRole('directeur');
        $t = $this->libre();

        Timesheet::create(['professeur_id' => $this->alice->id, 'course_session_id' => $this->s[0]->id, 'date_prestation' => $this->s[0]->date, 'type_activite' => 'animation', 'nombre_heures' => 3, 'statut_validation' => 'brouillon']);
        $this->associer($t, $this->s[0])->assertStatus(409);

        $this->s[1]->update(['statut' => CourseSession::STATUT_ANNULEE]);
        $this->associer($t, $this->s[1])->assertStatus(422);

        $autre = Professeur::factory()->create();
        $this->postJson("/api/professeurs/{$autre->id}/timesheets-mois/associer-seance", ['timesheet_id' => $t->id, 'course_session_id' => $this->s[0]->id, 'motif' => 'test'])->assertStatus(422);
        $this->assertNull($t->fresh()->course_session_id);
    }

    public function test_une_ligne_deja_rattachee_ou_un_deplacement_est_refuse(): void
    {
        $this->actingAsRole('directeur');
        $t = $this->libre();
        $this->associer($t, $this->s[0])->assertOk();
        $this->associer($t, $this->s[1])->assertStatus(422);

        $dep = $this->libre('brouillon', ['type_activite' => 'deplacement', 'nombre_heures' => 1]);
        $this->associer($dep, $this->s[1])->assertStatus(422);
    }

    public function test_motif_obligatoire_et_droits(): void
    {
        $this->actingAsRole('directeur');
        $t = $this->libre();
        $this->associer($t, $this->s[0], ['motif' => ''])->assertStatus(422)->assertJsonValidationErrors('motif');

        $this->actingAsRole('professeur');
        $this->associer($t, $this->s[0])->assertForbidden();
        $this->assertNull($t->fresh()->course_session_id);
    }
}
