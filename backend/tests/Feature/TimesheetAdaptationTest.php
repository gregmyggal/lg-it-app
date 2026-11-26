<?php

namespace Tests\Feature;

use App\Models\Professeur;
use App\Models\Timesheet;
use App\Models\TimesheetAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PrepareScolarite;
use Tests\TestCase;

/** TS-01 T1 : adaptation d'une saisie par le staff, motif obligatoire, historique. */
class TimesheetAdaptationTest extends TestCase
{
    use PrepareScolarite;
    use RefreshDatabase;

    private function saisie(string $statut = 'soumis', array $attrs = []): Timesheet
    {
        return Timesheet::create($attrs + [
            'professeur_id' => Professeur::factory()->create()->id,
            'date_prestation' => '2026-10-10', 'nombre_heures' => 1, 'type_activite' => 'preparation',
            'statut_validation' => $statut,
        ]);
    }

    public function test_le_directeur_adapte_les_heures_avec_motif_et_une_trace_est_creee(): void
    {
        $t = $this->saisie();
        $user = $this->actingAsRole('directeur');

        $this->postJson("/api/timesheets/{$t->id}/adapter", ['nombre_heures' => 2, 'motif' => 'Réunion confirmée'])
            ->assertOk()
            ->assertJsonPath('nombre_heures', '2.00');

        $audit = TimesheetAudit::firstOrFail();
        $this->assertSame($user->id, $audit->user_id);
        $this->assertEquals(1.0, $audit->avant['nombre_heures']);
        $this->assertEquals(2.0, $audit->apres['nombre_heures']);
        $this->assertSame('Réunion confirmée', $audit->motif);

        $this->getJson("/api/timesheets/{$t->id}/historique")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.motif', 'Réunion confirmée');
    }

    public function test_le_motif_est_obligatoire(): void
    {
        $t = $this->saisie();
        $this->actingAsRole('admin');

        $this->postJson("/api/timesheets/{$t->id}/adapter", ['nombre_heures' => 2])->assertStatus(422)->assertJsonValidationErrors('motif');
        $this->assertSame(0, TimesheetAudit::count());
    }

    public function test_une_adaptation_sans_changement_est_refusee(): void
    {
        $t = $this->saisie();
        $this->actingAsRole('admin');

        $this->postJson("/api/timesheets/{$t->id}/adapter", ['nombre_heures' => 1, 'motif' => 'rien'])->assertStatus(422);
    }

    public function test_adapter_une_saisie_confirmee_retire_la_signature_du_professeur(): void
    {
        $t = $this->saisie('confirme', ['signature_professeur' => now()]);
        $this->actingAsRole('directeur');

        $this->postJson("/api/timesheets/{$t->id}/adapter", ['type_activite' => 'animation', 'motif' => 'Type corrigé'])->assertOk();

        $this->assertNull($t->fresh()->signature_professeur);
        $this->assertSame('animation', $t->fresh()->type_activite);
    }

    public function test_une_ligne_en_brouillon_est_adaptable_par_le_staff_sans_notification_mais_pas_une_ligne_generee(): void
    {
        $this->actingAsRole('directeur');
        $t = $this->saisie('brouillon');
        $this->postJson("/api/timesheets/{$t->id}/adapter", ['nombre_heures' => 2, 'motif' => 'Corrigé après remise en brouillon'])->assertOk();
        $this->assertEquals(2.0, $t->fresh()->nombre_heures);
        $this->assertSame(0, $t->professeur->user->notifications()->count());

        $g = $this->saisie('genere');
        $this->postJson("/api/timesheets/{$g->id}/adapter", ['nombre_heures' => 2, 'motif' => 'test'])->assertForbidden();
    }

    public function test_la_direction_supprime_une_ligne_en_brouillon_avec_motif_et_la_trace_survit(): void
    {
        $user = $this->actingAsRole('directeur');
        $t = $this->saisie('brouillon');
        $prof = $t->professeur_id;

        $this->postJson("/api/timesheets/{$t->id}/supprimer-direction", ['motif' => ''])->assertStatus(422);
        $this->postJson("/api/timesheets/{$t->id}/supprimer-direction", ['motif' => 'Saisie en double'])->assertNoContent();

        $this->assertNull(Timesheet::find($t->id));
        $audit = TimesheetAudit::where('action', 'suppression_direction')->firstOrFail();
        $this->assertNull($audit->timesheet_id);
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('Saisie en double', $audit->motif);
        $this->assertSame('2026-10-10', $audit->avant['date_prestation']);

        $d = $this->getJson("/api/professeurs/{$prof}/timesheets-mois?annee=2026&mois=10")->assertOk();
        $this->assertSame('suppression_direction', $d->json('historique.0.action'));
    }

    public function test_la_suppression_directe_est_refusee_hors_brouillon_et_aux_professeurs(): void
    {
        $this->actingAsRole('admin');
        $s = $this->saisie('soumis');
        $this->postJson("/api/timesheets/{$s->id}/supprimer-direction", ['motif' => 'test'])->assertForbidden();

        $b = $this->saisie('brouillon');
        $this->actingAsRole('professeur');
        $this->postJson("/api/timesheets/{$b->id}/supprimer-direction", ['motif' => 'test'])->assertForbidden();
        $this->assertNotNull(Timesheet::find($b->id));
    }

    public function test_la_date_reste_dans_le_mois_et_n_est_pas_modifiable_sur_une_saisie_de_session(): void
    {
        $t = $this->saisie();
        $this->actingAsRole('directeur');

        $this->postJson("/api/timesheets/{$t->id}/adapter", ['date_prestation' => '2026-11-02', 'motif' => 'hors mois'])->assertStatus(422);
        $this->postJson("/api/timesheets/{$t->id}/adapter", ['date_prestation' => '2026-10-12', 'motif' => 'déplacée'])->assertOk();
        $this->assertSame('2026-10-12', $t->fresh()->date_prestation->toDateString());
    }

    public function test_un_professeur_ne_peut_ni_adapter_ni_lire_l_historique(): void
    {
        $t = $this->saisie();
        $this->actingAsRole('professeur');

        $this->postJson("/api/timesheets/{$t->id}/adapter", ['nombre_heures' => 2, 'motif' => 'test'])->assertForbidden();
        $this->getJson("/api/timesheets/{$t->id}/historique")->assertForbidden();
    }

    public function test_la_ressource_expose_can_adapt(): void
    {
        $t = $this->saisie();
        $this->actingAsRole('directeur');

        $this->getJson("/api/timesheets/{$t->id}")->assertJsonPath('can.adapt', true);
    }
}
