<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\CourseSession;
use App\Models\Professeur;
use App\Models\Timesheet;
use App\Models\TimesheetAudit;
use App\Notifications\NotificationTimesheet;
use App\Services\ClasseProfesseurAssignmentService;
use App\Services\SessionReplacementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PrepareScolarite;
use Tests\TestCase;

/** TS-08 : la direction/admin voit les séances allouées sans heures et les encode au nom du professeur (motif commun, brouillon). */
class TimesheetEncodageDirectionTest extends TestCase
{
    use PrepareScolarite;
    use RefreshDatabase;

    private Classe $classe;

    private Professeur $alice;

    private Professeur $bob;

    /** @var list<CourseSession> */
    private array $s = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-30 10:00:00');
        $this->classe = $this->classeAvecSessions($this->annee());
        $this->alice = Professeur::factory()->create();
        $this->bob = Professeur::factory()->create();
        $service = app(ClasseProfesseurAssignmentService::class);
        $service->assigner($this->classe, $this->alice);
        $service->assigner($this->classe, $this->bob);
        $this->s = $this->classe->sessions()->where('bis_rang', 0)->orderBy('seance_numero')->get()->all();
        // Par défaut : fin du mois de la première séance (séances du mois passées, mois encore « courant »).
        Carbon::setTestNow($this->s[0]->date->copy()->endOfMonth()->setTime(23, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Se place le soir de la séance n et renvoie (annee, mois) du mois de cette séance. */
    private function mois(CourseSession $s): array
    {
        return [$s->date->year, $s->date->month];
    }

    private function etat(Professeur $p, CourseSession $s): \Illuminate\Testing\TestResponse
    {
        [$a, $m] = $this->mois($s);

        return $this->getJson("/api/professeurs/{$p->id}/timesheets-mois?annee=$a&mois=$m");
    }

    private function encoder(Professeur $p, CourseSession $mois, array $seances, array $extra = []): \Illuminate\Testing\TestResponse
    {
        [$a, $m] = $this->mois($mois);

        return $this->postJson("/api/professeurs/{$p->id}/timesheets-mois/encoder-seances", $extra + ['annee' => $a, 'mois' => $m, 'motif' => 'Séance non encodée par le professeur', 'seances' => $seances]);
    }

    public function test_le_detail_liste_les_seances_allouees_sans_heures_du_mois(): void
    {
        $this->actingAsRole('directeur');
        $premiere = $this->s[0];
        $meme = collect($this->s)->filter(fn ($x) => $this->mois($x) === $this->mois($premiere))->count();

        $d = $this->etat($this->alice, $premiere)->assertOk();
        $this->assertTrue($d->json('encodage_seances.possible'));
        $this->assertCount($meme, $d->json('encodage_seances.seances'));
        $this->assertTrue($d->json('encodage_seances.seances.0.encodable'));
        $this->assertGreaterThan(0, $d->json('encodage_seances.seances.0.duree_par_defaut'));
    }

    public function test_la_direction_encode_en_lot_au_nom_du_professeur_avec_duree_libre(): void
    {
        $dir = $this->actingAsRole('directeur');
        $r = $this->encoder($this->alice, $this->s[0], [
            ['course_session_id' => $this->s[0]->id],
            ['course_session_id' => $this->s[1]->id, 'nombre_heures' => 2.5],
        ])->assertCreated();

        $this->assertCount(2, $r->json('lignes'));
        $this->assertSame([], $r->json('rejetees'));
        $this->assertSame('brouillon', $r->json('lignes.0.statut_validation'));
        $this->assertSame($dir->id, $r->json('lignes.0.ajoute_par.id'));
        $this->assertEquals(2.5, $r->json('lignes.1.nombre_heures'));
        $this->assertSame('Séance non encodée par le professeur', $r->json('lignes.1.commentaire'));
        $this->assertSame(2, Timesheet::where('professeur_id', $this->alice->id)->whereNotNull('course_session_id')->count());
        $this->assertSame(2, TimesheetAudit::where('action', 'ajout_direction')->count());

        // La séance encodée disparaît de la liste.
        $ids = collect($this->etat($this->alice, $this->s[0])->json('encodage_seances.seances'))->pluck('id');
        $this->assertFalse($ids->contains($this->s[0]->id));
    }

    public function test_l_admin_peut_encoder_et_le_professeur_est_notifie(): void
    {
        $this->actingAsRole('admin');
        $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[0]->id]])->assertCreated();

        $codes = $this->alice->user->notifications()->get()->pluck('data.code')->all();
        $this->assertContains(NotificationTimesheet::HEURES_AJOUTEES, $codes);
    }

    public function test_un_professeur_ne_peut_pas_encoder_pour_un_collegue(): void
    {
        $this->actingAsRole('professeur');
        $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[0]->id]])->assertForbidden();
        $this->assertSame(0, Timesheet::count());
    }

    public function test_motif_obligatoire_et_duree_valide(): void
    {
        $this->actingAsRole('directeur');
        $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[0]->id]], ['motif' => ''])->assertStatus(422)->assertJsonValidationErrors('motif');
        foreach ([0.25, 25, 1.1] as $h) {
            $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[0]->id, 'nombre_heures' => $h]])->assertStatus(422)->assertJsonValidationErrors('seances.0.nombre_heures');
        }
        $this->encoder($this->alice, $this->s[0], [])->assertStatus(422);
        $this->assertSame(0, Timesheet::count());
    }

    public function test_les_seances_a_venir_du_mois_courant_sont_encodables(): void
    {
        $this->actingAsRole('directeur');
        Carbon::setTestNow($this->s[0]->date->copy()->startOfMonth()->setTime(8, 0));

        $d = $this->etat($this->alice, $this->s[0])->assertOk();
        $this->assertTrue($d->json('encodage_seances.seances.0.est_a_venir'));
        $this->assertTrue($d->json('encodage_seances.seances.0.encodable'));
        $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[0]->id]])->assertCreated();
    }

    public function test_au_dela_du_mois_courant_refuse(): void
    {
        $this->actingAsRole('directeur');
        Carbon::setTestNow($this->s[0]->date->copy()->subMonths(2)->setTime(8, 0));

        $this->assertFalse($this->etat($this->alice, $this->s[0])->json('encodage_seances.seances.0.encodable'));
        $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[0]->id]])->assertStatus(422);
        $this->assertSame(0, Timesheet::count());
    }

    public function test_succes_partiel_si_une_seance_est_deja_encodee(): void
    {
        $this->actingAsRole('directeur');
        Timesheet::create(['professeur_id' => $this->alice->id, 'course_session_id' => $this->s[0]->id, 'date_prestation' => $this->s[0]->date, 'type_activite' => 'animation', 'nombre_heures' => 3, 'statut_validation' => 'brouillon']);

        $r = $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[0]->id], ['course_session_id' => $this->s[1]->id]])->assertCreated();
        $this->assertCount(1, $r->json('lignes'));
        $this->assertSame([['course_session_id' => $this->s[0]->id, 'raison' => 'deja_encodee']], $r->json('rejetees'));

        $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[0]->id]])->assertStatus(422);
    }

    public function test_seance_non_allouee_annulee_ou_hors_mois_est_rejetee(): void
    {
        $this->actingAsRole('directeur');
        $autre = Professeur::factory()->create();
        $this->s[1]->update(['statut' => CourseSession::STATUT_ANNULEE]);

        $this->encoder($autre, $this->s[0], [['course_session_id' => $this->s[0]->id]])->assertStatus(422);
        $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[1]->id]])->assertStatus(422);
        $this->assertSame(0, Timesheet::count());
    }

    public function test_annulees_masquees_et_remplacees_listees(): void
    {
        $this->actingAsRole('directeur');
        $this->s[1]->update(['statut' => CourseSession::STATUT_ANNULEE]);
        $carol = Professeur::factory()->create();
        app(SessionReplacementService::class)->remplacer($this->s[0], $this->alice->id, $carol->id);

        $e = $this->etat($this->alice, $this->s[0])->assertOk()->json('encodage_seances');
        $this->assertContains($this->s[0]->id, collect($e['remplacees'])->pluck('id')->all());
        $this->assertNotContains($this->s[0]->id, collect($e['seances'])->pluck('id')->all());
        $this->assertNotContains($this->s[1]->id, collect($e['seances'])->pluck('id')->all());
        $this->assertGreaterThanOrEqual(1, $e['annulees_masquees']);

        // Le remplaçant, lui, peut encoder la séance.
        $this->assertContains($this->s[0]->id, collect($this->etat($carol, $this->s[0])->json('encodage_seances.seances'))->pluck('id')->all());
    }

    public function test_un_mois_soumis_refuse_l_encodage(): void
    {
        $this->actingAsRole('directeur');
        Timesheet::create(['professeur_id' => $this->alice->id, 'date_prestation' => $this->s[0]->date, 'type_activite' => 'preparation', 'nombre_heures' => 1, 'statut_validation' => 'soumis']);

        $this->assertFalse($this->etat($this->alice, $this->s[0])->json('encodage_seances.possible'));
        $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[0]->id]])->assertStatus(422);
        $this->assertSame(1, Timesheet::count());
    }

    public function test_le_professeur_voit_les_lignes_avec_motif_dans_son_mois(): void
    {
        $this->actingAsRole('directeur');
        $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[0]->id]])->assertCreated();

        Sanctum::actingAs($this->alice->user);
        [$a, $m] = $this->mois($this->s[0]);
        $sessions = collect($this->getJson("/api/timesheets/mon-mois?annee=$a&mois=$m")->assertOk()->json('sessions'));
        $mienne = $sessions->firstWhere('id', $this->s[0]->id);
        $this->assertSame('brouillon', $mienne['encodage']);
        $this->assertNotNull($mienne['mes_timesheets'][0]['ajoute_par']['nom']);
    }

    public function test_la_synthese_expose_le_nombre_de_seances_a_encoder(): void
    {
        $this->actingAsRole('directeur');
        [$a, $m] = $this->mois($this->s[0]);
        $nb = collect($this->s)->filter(fn ($x) => $this->mois($x) === [$a, $m])->count();

        $ligne = fn () => collect($this->getJson("/api/timesheets/mois-synthese?annee=$a&mois=$m")->assertOk()->json('professeurs'))->firstWhere('professeur_id', $this->alice->id);
        Carbon::setTestNow($this->s[0]->date->copy()->endOfMonth()->setTime(23, 0));
        $this->assertSame($nb, $ligne()['seances_a_encoder']);

        $this->encoder($this->alice, $this->s[0], [['course_session_id' => $this->s[0]->id]])->assertCreated();
        $this->assertSame($nb - 1, $ligne()['seances_a_encoder']);
    }
}
