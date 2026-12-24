<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\ClasseEnfant;
use App\Models\DepotFichier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PrepareScolarite;
use Tests\TestCase;

/** DEP-02 T2 : code d'activité, images secrètes, casier, vérification avant partage. */
class CasierEnfantsApiTest extends TestCase
{
    use PrepareScolarite, RefreshDatabase;

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-01 10:00:00');
        Storage::fake('local');
        $this->actingAsRole('admin');
        $this->classe = $this->classeAvecSessions($this->annee());
        $this->postJson($this->url('/enfants'), ['prenoms' => ['Léa', ' Léa ', 'Noah', '']])->assertOk()->assertJsonCount(3, 'data.enfants');
        // Première séance : mercredi 7 octobre, 14 h – 17 h (Bruxelles).
        Carbon::setTestNow(Carbon::parse('2026-10-07 14:30', 'Europe/Brussels'));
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

    private function ouvrir(): string
    {
        return $this->postJson($this->url('/ouverture'))->assertOk()->json('data.code');
    }

    private function enfant(string $prenom = 'Noah'): ClasseEnfant
    {
        return ClasseEnfant::where('prenom', $prenom)->orderBy('id')->firstOrFail();
    }

    private function jetonCode(string $code): string
    {
        return $this->postJson('/api/public/casier/code', ['code' => $code])->assertOk()->json('data.jeton');
    }

    private function identifier(string $jeton, array $images = ['fusee', 'pizza'], string $prenom = 'Noah')
    {
        return $this->postJson('/api/public/casier/identifier', ['enfant_id' => $this->enfant($prenom)->id, 'images' => $images], ['X-Casier-Jeton' => $jeton]);
    }

    private function casier(string $prenom = 'Noah'): string
    {
        return $this->identifier($this->jetonCode($this->ouvrir()), ['fusee', 'pizza'], $prenom)->assertOk()->json('data.jeton');
    }

    private function deposer(string $jeton, ?UploadedFile $fichier = null)
    {
        return $this->post('/api/public/casier/fichiers', ['fichier' => $fichier ?? UploadedFile::fake()->image('jeu.png')], ['X-Casier-Jeton' => $jeton, 'Accept' => 'application/json']);
    }

    public function test_deux_enfants_du_meme_prenom_ont_des_avatars_differents(): void
    {
        $this->assertCount(2, ClasseEnfant::where('prenom', 'Léa')->pluck('avatar')->unique());
    }

    public function test_le_depot_ne_s_ouvre_que_pendant_la_seance(): void
    {
        foreach (['2026-10-07 13:59', '2026-10-07 17:00', '2026-10-08 14:30'] as $moment) {
            Carbon::setTestNow(Carbon::parse($moment, 'Europe/Brussels'));
            $this->postJson($this->url('/ouverture'))->assertStatus(422);
        }
    }

    public function test_code_et_jeton_ne_valent_plus_apres_l_heure_de_fin_ou_la_fermeture(): void
    {
        $code = $this->ouvrir();
        $jeton = $this->identifier($this->jetonCode($code))->assertOk()->json('data.jeton');

        Carbon::setTestNow(Carbon::parse('2026-10-07 17:00', 'Europe/Brussels'));
        $this->postJson('/api/public/casier/code', ['code' => $code])->assertStatus(422);
        $this->deposer($jeton)->assertStatus(410);

        Carbon::setTestNow(Carbon::parse('2026-10-07 14:40', 'Europe/Brussels'));
        $this->deposer($jeton)->assertCreated();
        $this->deleteJson($this->url('/ouverture'))->assertOk();
        $this->deposer($jeton)->assertStatus(410);
    }

    public function test_images_trois_erreurs_bloquent_puis_l_adulte_reinitialise(): void
    {
        $code = $this->ouvrir();
        $jeton = $this->jetonCode($code);
        $casier = $this->identifier($jeton)->assertOk()->json('data.jeton'); // 1re visite : images enregistrées
        $this->identifier($jeton, ['pizza', 'fusee'])->assertOk(); // l'ordre ne compte pas

        foreach ([false, false, true] as $bloque) {
            $this->identifier($jeton, ['robot', 'glace'])->assertStatus(422)->assertJsonPath('bloque', $bloque);
        }
        $this->identifier($jeton)->assertStatus(422)->assertJsonPath('bloque', true);
        $this->deposer($casier)->assertStatus(410);

        $url = $this->url('/enfants/'.$this->enfant()->id.'/reinitialiser');
        $this->postJson($url, ['images' => ['robot']])->assertStatus(422);
        $this->postJson($url, ['images' => ['robot', 'glace']])->assertOk();
        $this->identifier($jeton)->assertStatus(422);
        $this->identifier($jeton, ['glace', 'robot'])->assertOk();

        $this->postJson($url)->assertOk(); // sans images : l'enfant choisit de nouveau
        $this->assertNull($this->enfant()->images_hash);
        $this->deposer($casier)->assertStatus(410);
    }

    public function test_chaque_enfant_ne_voit_et_ne_retire_que_ses_fichiers(): void
    {
        $noah = $this->casier('Noah');
        $id = $this->deposer($noah)->assertCreated()->json('data.id');
        $this->deposer($noah)->assertCreated()->assertJsonPath('data.nom', 'jeu (2).png');

        $lea = $this->identifier($this->jetonCode($this->postJson($this->url('/ouverture'))->json('data.code')), ['soleil', 'velo'], 'Léa')
            ->assertOk()->assertJsonCount(0, 'data.fichiers')->json('data.jeton');
        $this->deleteJson("/api/public/casier/fichiers/$id", [], ['X-Casier-Jeton' => $lea])->assertNotFound();
    }

    public function test_la_semaine_suivante_l_enfant_retrouve_et_reprend_son_travail(): void
    {
        $id = $this->deposer($this->casier('Noah'))->assertCreated()->assertJsonPath('data.de_cette_seance', true)->json('data.id');

        Carbon::setTestNow(Carbon::parse('2026-10-14 14:30', 'Europe/Brussels'));
        $code = $this->ouvrir();
        $reponse = $this->identifier($this->jetonCode($code))->assertOk()->assertJsonCount(1, 'data.fichiers')
            ->assertJsonPath('data.fichiers.0.date', '2026-10-07')->assertJsonPath('data.fichiers.0.de_cette_seance', false);
        $noah = ['X-Casier-Jeton' => $reponse->json('data.jeton')];

        $reprise = $this->get("/api/public/casier/fichiers/$id", $noah)->assertOk();
        $this->assertStringContainsString('attachment', $reprise->headers->get('Content-Disposition'));
        // Un travail d'une semaine passée ne se retire plus.
        $this->deleteJson("/api/public/casier/fichiers/$id", [], $noah)->assertNotFound();

        $lea = $this->identifier($this->jetonCode($code), ['soleil', 'velo'], 'Léa')->assertOk()->assertJsonCount(0, 'data.fichiers')->json('data.jeton');
        $this->getJson("/api/public/casier/fichiers/$id", ['X-Casier-Jeton' => $lea])->assertNotFound();

        Carbon::setTestNow(Carbon::parse('2026-10-14 17:00', 'Europe/Brussels'));
        $this->getJson("/api/public/casier/fichiers/$id", $noah)->assertStatus(410);
    }

    public function test_types_refuses_et_limite_de_cinq_fichiers(): void
    {
        $jeton = $this->casier();
        foreach ([UploadedFile::fake()->create('a.zip', 5, 'application/zip'), UploadedFile::fake()->create('a.sb3', 5, 'application/zip'), UploadedFile::fake()->create('a.png', 5, 'image/png')] as $refuse) {
            $this->deposer($jeton, $refuse)->assertStatus(422);
        }
        for ($i = 0; $i < 5; $i++) {
            $this->deposer($jeton)->assertCreated();
        }
        $this->deposer($jeton)->assertStatus(422);
        $this->assertSame(5, DepotFichier::count());
    }

    public function test_aucun_partage_avant_verification_ni_entre_deux_enfants(): void
    {
        $code = $this->ouvrir();
        $a = $this->deposer($this->identifier($this->jetonCode($code))->json('data.jeton'))->json('data.id');
        $b = $this->deposer($this->identifier($this->jetonCode($code), ['soleil', 'velo'], 'Léa')->json('data.jeton'))->json('data.id');

        $this->postJson($this->url('/partages'), ['fichier_ids' => [$a]])->assertStatus(422);
        $this->postJson($this->url('/fichiers/verifier'), ['fichier_ids' => [$a, $b]])->assertNoContent();
        $this->postJson($this->url('/partages'), ['fichier_ids' => [$a, $b]])->assertStatus(422);
        $this->postJson($this->url('/partages'), ['fichier_ids' => [$a]])->assertCreated();
    }

    public function test_hors_liste_depose_a_ranger_puis_l_adulte_attribue(): void
    {
        $jeton = $this->postJson('/api/public/casier/hors-liste', ['prenom' => 'Timéo'], ['X-Casier-Jeton' => $this->jetonCode($this->ouvrir())])
            ->assertOk()->assertJsonCount(0, 'data.fichiers')->json('data.jeton');
        $id = $this->deposer($jeton)->assertCreated()->json('data.id');

        $this->patchJson($this->url("/fichiers/$id"), ['enfant_id' => $this->enfant()->id])->assertOk()->assertJsonPath('data.enfant_id', $this->enfant()->id);
    }

    public function test_le_jeton_du_code_seul_ne_permet_pas_de_deposer(): void
    {
        $this->deposer($this->jetonCode($this->ouvrir()))->assertStatus(410);
    }

    public function test_les_echecs_de_code_sont_limites(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/public/casier/code', ['code' => 'abc'])->assertStatus(422);
        }
        $this->postJson('/api/public/casier/code', ['code' => 'abc'])->assertStatus(429);
    }

    public function test_professeur_non_assigne_n_a_aucun_acces_adulte(): void
    {
        $this->actingAsRole('professeur');
        $this->getJson($this->url('/enfants'))->assertForbidden();
        $this->postJson($this->url('/ouverture'))->assertForbidden();
        $this->postJson($this->url('/enfants/'.$this->enfant()->id.'/reinitialiser'))->assertForbidden();
    }

    public function test_la_liste_des_enfants_est_purgee_apres_la_classe(): void
    {
        $fin = Carbon::parse($this->classe->sessions()->max('date'));
        Carbon::setTestNow($fin->copy()->addDays(60));
        $this->artisan('depots:purger')->assertSuccessful();
        $this->assertSame(3, ClasseEnfant::count());

        Carbon::setTestNow($fin->copy()->addDays(61));
        $this->artisan('depots:purger')->assertSuccessful();
        $this->assertSame(0, ClasseEnfant::count());
    }
}
