<?php

namespace Tests\Feature\Forum;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Services\CharteForum;
use App\Domaine\Forum\Services\GroupesForum;
use App\Domaine\Forum\Services\MessagesForum;
use App\Domaine\Forum\Services\ModerationForum;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Données communes des tests du forum : module ouvert (avec l'E-learning), comptes élèves de la 6e 1
 * (Adou, Brou, Coulibaly) ; Kouassi enseigne en 6e 1 (mathématiques, espagnol), Bamba en 6e 2.
 */
abstract class ForumTestCase extends EvaluationsTestCase
{
    /** @var array<int, User> comptes élèves, par identifiant d'élève */
    protected array $comptes = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(Parametres::class)->definir(Modules::ACTIVES, ['elearning', 'forum'], $this->entite->id);
        app(Modules::class)->oublier();
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        foreach ($this->eleves as $inscription) {
            $compte = User::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
            $compte->forceFill(['doit_changer_mdp' => false])->save();
            $this->comptes[$inscription->eleve_id] = $compte;
        }
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    protected function eleve(int $rang): User
    {
        return $this->comptes[$this->eleves[$rang]->eleve_id]->fresh();
    }

    protected function groupes(): GroupesForum
    {
        return app(GroupesForum::class);
    }

    protected function messages(): MessagesForum
    {
        return app(MessagesForum::class);
    }

    protected function moderation(): ModerationForum
    {
        return app(ModerationForum::class);
    }

    protected function groupe(string $cle): GroupeForum
    {
        $this->groupes()->synchroniser($this->entite->id);

        return GroupeForum::query()->where('entite_id', $this->entite->id)->where('cle', $cle)->firstOrFail();
    }

    protected function classe1(): GroupeForum
    {
        return $this->groupe('classe-'.$this->sixieme1->id);
    }

    protected function accepterCharte(User $eleve): void
    {
        app(CharteForum::class)->accepter($eleve, $this->entite->id);
    }

    protected function refuse(callable $action, string $extrait): void
    {
        try {
            $action();
            $this->fail("Refus attendu : « $extrait ».");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($extrait, $erreur->getMessage());
        }
    }

    protected function photo(string $nom = 'tableau.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    }
}
