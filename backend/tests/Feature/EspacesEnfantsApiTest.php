<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\ClasseEnfant;
use App\Models\DepotFichier;
use App\Models\DepotPartage;
use App\Models\Professeur;
use App\Services\ClasseProfesseurAssignmentService;
use App\Services\DepotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PrepareScolarite;
use Tests\TestCase;

/** DEP-03 : la direction supprime les espaces enfants, un par un ou tous. */
class EspacesEnfantsApiTest extends TestCase
{
    use PrepareScolarite, RefreshDatabase;

    private Classe $classe;

    private \App\Models\AnneeScolaire $anneeScolaire;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-07 14:30', 'Europe/Brussels'));
        Storage::fake('local');
        $this->actingAsRole('admin');
        $this->anneeScolaire = $this->annee();
        $this->classe = $this->classeAvecSessions($this->anneeScolaire);
        $this->postJson($this->url('/enfants'), ['prenoms' => ['Léa', 'Noah']])->assertOk();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function url(string $suffixe): string
    {
        return '/api/classes/'.$this->classe->id.'/depot'.$suffixe;
    }

    private function enfant(string $prenom): ClasseEnfant
    {
        return ClasseEnfant::where('prenom', $prenom)->firstOrFail();
    }

    private function fichierEnfant(?string $prenom, string $libelle = '❓ Timéo'): DepotFichier
    {
        $enfant = $prenom ? $this->enfant($prenom) : null;
        $fichier = app(DepotService::class)->deposerPourEnfant($this->classe->sessions()->first(), UploadedFile::fake()->image('jeu.png'), $enfant?->libelle() ?? $libelle, $enfant, 5);
        $fichier->update(['valide_le' => now()]);

        return $fichier;
    }

    private function fichierEquipe(): DepotFichier
    {
        $this->postJson($this->url('/fichiers'), ['fichiers' => [UploadedFile::fake()->create('consignes.pdf', 10, 'application/pdf')]])->assertCreated();

        return DepotFichier::where('par_enfant', false)->firstOrFail();
    }

    private function partager(DepotFichier ...$fichiers): DepotPartage
    {
        $id = $this->postJson($this->url('/partages'), ['fichier_ids' => collect($fichiers)->pluck('id')->all()])->assertCreated()->json('data.id');

        return DepotPartage::findOrFail($id);
    }

    public function test_un_enfant_fiche_et_fichiers_partent_et_le_lien_vide_est_desactive(): void
    {
        $lea = $this->fichierEnfant('Léa');
        $noah = $this->fichierEnfant('Noah');
        $lien = $this->partager($lea);

        $this->getJson($this->url('/espaces'))->assertOk()->assertJsonPath('data.enfants.0.nb_fichiers', 1)
            ->assertJsonPath('data.enfants.0.nb_liens_desactives', 1);
        $this->deleteJson($this->url('/espaces/'.$this->enfant('Léa')->id))->assertNoContent();

        Storage::disk('local')->assertMissing($lea->chemin);
        Storage::disk('local')->assertExists($noah->chemin);
        $this->assertSame(['Noah'], ClasseEnfant::pluck('prenom')->all());
        $this->assertSame('revoque', $lien->fresh()->statut());
        $this->assertNull($lien->fresh()->libelle);
    }

    public function test_tout_supprimer_garde_les_fichiers_de_l_equipe_et_ferme_le_depot(): void
    {
        $this->postJson($this->url('/ouverture'))->assertOk();
        $lea = $this->fichierEnfant('Léa');
        $this->fichierEnfant(null);
        $equipe = $this->fichierEquipe();
        $lien = $this->partager($lea, $equipe);

        $this->getJson($this->url('/espaces'))->assertOk()->assertJsonPath('data.nb_fiches', 2)->assertJsonPath('data.nb_fichiers', 2)
            ->assertJsonPath('data.nb_a_ranger', 1)->assertJsonPath('data.nb_equipe', 1)->assertJsonPath('data.depot_ouvert', true)
            ->assertJsonPath('data.nb_liens_touches', 1)->assertJsonPath('data.nb_liens_desactives', 0);
        $this->deleteJson($this->url('/espaces'))->assertOk()->assertJsonPath('data.fiches', 2)->assertJsonPath('data.fichiers', 2);

        $this->assertSame([$equipe->id], DepotFichier::pluck('id')->all());
        $this->assertSame('actif', $lien->fresh()->statut());
        $this->getJson($this->url('/enfants'))->assertOk()->assertJsonPath('data.code', null);
    }

    public function test_un_professeur_de_la_classe_ne_peut_pas_supprimer_les_espaces(): void
    {
        $prof = Professeur::factory()->create();
        app(ClasseProfesseurAssignmentService::class)->assigner($this->classe, $prof, ['role' => 'principal']);
        Sanctum::actingAs($prof->user);

        $this->getJson($this->url('/espaces'))->assertForbidden();
        $this->deleteJson($this->url('/espaces'))->assertForbidden();
        $this->deleteJson($this->url('/espaces/'.$this->enfant('Léa')->id))->assertForbidden();
        $this->deleteJson('/api/annees-scolaires/'.$this->anneeScolaire->id.'/espaces')->assertForbidden();
        $this->assertSame(2, ClasseEnfant::count());
    }

    public function test_archiver_ne_supprime_rien(): void
    {
        $this->fichierEnfant('Léa');
        $this->putJson('/api/classes/'.$this->classe->id, ['statut' => Classe::STATUT_ARCHIVEE])->assertOk();

        $this->assertSame(2, ClasseEnfant::count());
        $this->assertSame(1, DepotFichier::count());
    }

    public function test_annee_seules_les_classes_sans_seance_a_venir_sont_videes(): void
    {
        $url = '/api/annees-scolaires/'.$this->anneeScolaire->id.'/espaces';
        $this->getJson($url)->assertOk()->assertJsonPath('data.nb_classes', 0)->assertJsonPath('data.nb_classes_en_cours', 1);
        $this->deleteJson($url)->assertOk()->assertJsonPath('data.fiches', 0);
        $this->assertSame(2, ClasseEnfant::count());

        Carbon::setTestNow(Carbon::parse($this->classe->sessions()->max('date'))->addDay());
        $this->getJson($url)->assertOk()->assertJsonPath('data.nb_classes', 1)->assertJsonPath('data.nb_fiches', 2);
        $this->deleteJson($url)->assertOk()->assertJsonPath('data.fiches', 2);
        $this->assertSame(0, ClasseEnfant::count());
    }
}
