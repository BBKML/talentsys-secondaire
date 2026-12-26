<?php

namespace Tests\Feature\Bibliotheque;

use App\Domaine\Bibliotheque\Modeles\Emprunt;
use App\Domaine\Bibliotheque\Modeles\Exemplaire;
use App\Domaine\Bibliotheque\Modeles\Ressource;
use App\Domaine\Bibliotheque\Services\Catalogue;
use App\Domaine\Bibliotheque\Services\Emprunts;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Bibliotheque\Bibliotheque;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Bibliothèque (décision du client du 06/12/2026) : visible dans tous les espaces ; le bibliothécaire
 * tient le catalogue papier et les prêts ; l'enseignant publie des ressources numériques pour ses
 * classes et ses matières ; une famille ne voit que ce qui lui est destiné.
 */
class BibliothequeTest extends EvaluationsTestCase
{
    /** Petite vidéo MP4 et petit son MP3, reconnus comme tels par leur contenu. */
    private const MP4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00";

    private const MP3 = "ID3\x03\x00\x00\x00\x00\x00\x00\xff\xfb\x90\x64\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xfb\x90\x64";

    private User $bibliothecaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bibliothecaire = $this->creerUtilisateur($this->entite, 'bibliothecaire', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function pdf(string $nom = 'document.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    }

    private function parent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    /** @param  array<string, mixed>  $donnees */
    private function publier(array $donnees, User $auteur, ?UploadedFile $fichier = null): Ressource
    {
        return app(Catalogue::class)->publier($donnees + ['categorie' => 'cours'], $fichier ?? $this->pdf(), $auteur);
    }

    private function refuse(callable $action, string $extrait): void
    {
        try {
            $action();
            $this->fail("Refus attendu : « $extrait ».");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($extrait, $erreur->getMessage());
        }
    }

    public function test_le_bibliothecaire_tient_le_catalogue_et_les_prets(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-05 09:00'));
        $this->connecter($this->bibliothecaire, $this->entite);
        $catalogue = app(Catalogue::class);
        $emprunts = app(Emprunts::class);

        $livre = $catalogue->ajouterOuvrage(['titre' => 'Une si longue lettre', 'auteurs' => 'Mariama Bâ', 'categorie' => 'lecture', 'cote' => 'R BA'], 2, $this->bibliothecaire);
        [$premier, $second] = $livre->exemplaires()->orderBy('id')->get()->all();
        $this->assertSame('L'.str_pad((string) $livre->id, 4, '0', STR_PAD_LEFT).'-2', $second->code);

        $emprunt = $emprunts->preter($premier, ['type' => 'eleve', 'inscription_id' => $this->eleves[0]->id], $this->bibliothecaire);
        $this->assertSame('2026-10-19', $emprunt->retour_prevu_le->toDateString(), '14 jours par défaut.');
        $this->refuse(fn () => $emprunts->preter($premier, ['type' => 'eleve', 'inscription_id' => $this->eleves[1]->id], $this->bibliothecaire), 'déjà prêté');
        $this->assertSame([$livre->id => 1], $emprunts->disponibles([$livre->id]));

        // Règles réglables : un seul livre par élève.
        $this->refuse(fn () => $emprunts->reglerRegles(['duree' => '0', 'eleve' => '1', 'personnel' => '5'], $this->bibliothecaire), 'entre 1 et 90');
        $emprunts->reglerRegles(['duree' => '14', 'eleve' => '1', 'personnel' => '5'], $this->bibliothecaire);
        $this->refuse(fn () => $emprunts->preter($second, ['type' => 'eleve', 'inscription_id' => $this->eleves[0]->id], $this->bibliothecaire), 'le maximum');
        $emprunts->reglerRegles(['duree' => '14', 'eleve' => '3', 'personnel' => '5'], $this->bibliothecaire);

        // En retard : il rend avant d'emprunter ; le prêt se prolonge une fois, depuis aujourd'hui.
        $this->travelTo(CarbonImmutable::parse('2026-10-22 09:00'));
        $this->assertTrue($emprunt->fresh()->enRetard());
        $this->refuse(fn () => $emprunts->preter($second, ['type' => 'eleve', 'inscription_id' => $this->eleves[0]->id], $this->bibliothecaire), 'en retard');
        $this->assertSame('2026-11-05', $emprunts->prolonger($emprunt, $this->bibliothecaire)->retour_prevu_le->toDateString());
        $this->refuse(fn () => $emprunts->prolonger($emprunt, $this->bibliothecaire), 'déjà été prolongé');

        $emprunts->rendre($emprunt, Exemplaire::ABIME, $this->bibliothecaire);
        $this->assertSame(Emprunt::RENDU, $emprunt->fresh()->issue);
        $this->assertSame(Exemplaire::ABIME, $premier->fresh()->etat);

        // Livre perdu : l'exemplaire quitte le catalogue.
        $perdu = $emprunts->preter($second, ['type' => 'personnel', 'personnel_id' => $this->kouassi->id], $this->bibliothecaire);
        $this->refuse(fn () => $catalogue->retirerExemplaire($second, 'Désherbage', $this->bibliothecaire), 'est prêté');
        $emprunts->declarerPerdu($perdu, 'Perdu en sortie scolaire', $this->bibliothecaire);
        $this->assertNotNull($second->fresh()->retire_le);
        $this->assertSame([$livre->id => 1], $emprunts->disponibles([$livre->id]));
        $this->assertDatabaseHas('journal_audit', ['sujet_type' => 'emprunt_bibliotheque', 'sujet_id' => $perdu->id]);

        // Un enseignant ne prête pas, et ne tient pas le catalogue papier.
        $this->connecter($this->professeur, $this->entite);
        $this->refuse(fn () => $emprunts->preter($premier, ['type' => 'eleve', 'inscription_id' => $this->eleves[1]->id], $this->professeur), 'bibliothécaire');
        $this->refuse(fn () => $catalogue->ajouterOuvrage(['titre' => 'Autre', 'categorie' => 'lecture'], 1, $this->professeur), 'bibliothécaire');
    }

    public function test_l_ecran_des_prets_par_la_vraie_requete(): void
    {
        $this->connecter($this->bibliothecaire, $this->entite);
        $livre = app(Catalogue::class)->ajouterOuvrage(['titre' => 'L’enfant noir', 'categorie' => 'lecture'], 1, $this->bibliothecaire);

        $this->get(route('bibliotheque', ['onglet' => 'papier']))->assertOk()->assertSee('L’enfant noir', false)->assertSee('1 sur 1');
        Livewire::test(Bibliotheque::class)->call('ouvrirPret', $livre->id)
            ->call('choisirEleve', $this->eleves[2]->id)->call('preter')->assertHasNoErrors();
        $this->assertSame(1, Emprunt::query()->nonRendus()->where('inscription_id', $this->eleves[2]->id)->count());
        $this->get(route('bibliotheque', ['onglet' => 'prets']))->assertOk()->assertSee('L’enfant noir', false)->assertSee('En cours');
        $this->get(route('accueil'))->assertOk()->assertSee('Livres prêtés');
    }

    /** Défaut D-36 : la liste affichait une catégorie, mais rien n'était choisi. */
    public function test_ajouter_un_livre_garde_la_categorie_affichee(): void
    {
        $this->connecter($this->bibliothecaire, $this->entite);

        Livewire::test(Bibliotheque::class)->call('ouvrirOuvrage')
            ->assertSet('fiche.categorie', 'lecture')
            ->set('fiche.titre', 'Les soleils des indépendances')->set('nombre', '2')
            ->call('enregistrerOuvrage')->assertHasNoErrors()->assertSet('panneau', null);

        $livre = Ressource::query()->where('titre', 'Les soleils des indépendances')->sole();
        $this->assertSame('lecture', $livre->categorie->value);
        $this->assertSame(2, $livre->exemplaires()->count());
    }

    public function test_un_enseignant_publie_pour_ses_classes_et_ses_matieres(): void
    {
        $this->stockageIsole();
        $this->connecter($this->professeur, $this->entite);
        $autreMatiere = Matiere::query()->whereNotIn('id', [$this->maths->id, $this->espagnol->id])->firstOrFail();

        $fiche = $this->publier(['titre' => 'Théorème de Thalès', 'matiere_id' => $this->maths->id, 'visibilite' => 'classes', 'classes' => [$this->sixieme1->id]], $this->professeur);
        $this->assertSame([$this->sixieme1->id], $fiche->classes()->pluck('classes.id')->all());
        $this->assertSame('application/pdf', $fiche->fichier_type);

        $this->refuse(fn () => $this->publier(['titre' => 'Autre classe', 'matiere_id' => $this->maths->id, 'visibilite' => 'classes', 'classes' => [$this->sixieme2->id]], $this->professeur), 'où vous enseignez');
        $this->refuse(fn () => $this->publier(['titre' => 'Autre matière', 'matiere_id' => $autreMatiere->id, 'visibilite' => 'classes', 'classes' => [$this->sixieme1->id]], $this->professeur), 'cette matière');
        $this->refuse(fn () => $this->publier(['titre' => 'Pour tous', 'visibilite' => 'tous'], $this->professeur), 'bibliothécaire');
        $this->refuse(fn () => $this->publier(['titre' => 'Faux PDF', 'visibilite' => 'personnel'], $this->professeur, UploadedFile::fake()->createWithContent('cours.pdf', '<?php echo 1;')), 'Format non accepté');
        $this->refuse(fn () => app(Catalogue::class)->publier(['titre' => 'Sans fichier', 'categorie' => 'cours', 'visibilite' => 'personnel'], null, $this->professeur), 'Joignez le fichier');

        // Par l'écran, comme l'enseignant le fait.
        Livewire::test(Bibliotheque::class)->call('ouvrirRessource')
            ->set('fiche.titre', 'Sujet BEPC 2024')->set('fiche.categorie', 'sujet_examen')->set('fiche.matiere_id', (string) $this->espagnol->id)
            ->set('fiche.visibilite', 'classes')->set('classesChoisies', [(string) $this->sixieme1->id])->set('fichier', $this->pdf('bepc-2024.pdf'))
            ->call('enregistrerRessource')->assertHasNoErrors();
        $this->assertTrue(Ressource::query()->where('titre', 'Sujet BEPC 2024')->exists());

        // Le secrétariat lit mais ne publie pas ; un collègue ne touche pas à la ressource d'un autre.
        $this->connecter($this->secretaire, $this->entite);
        $this->refuse(fn () => $this->publier(['titre' => 'Note', 'visibilite' => 'personnel'], $this->secretaire), 'bibliothécaire et les enseignants');
        $this->get(route('bibliotheque.fichier', $fiche->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->connecter($this->professeur2, $this->entite);
        $this->refuse(fn () => app(Catalogue::class)->archiver($fiche, 'Plus utile', $this->professeur2), 'que vous avez publiées');

        $this->connecter($this->professeur, $this->entite);
        $this->refuse(fn () => app(Catalogue::class)->archiver($fiche, '', $this->professeur), 'pourquoi');
        app(Catalogue::class)->archiver($fiche, 'Nouvelle version', $this->professeur);
        $this->get(route('bibliotheque.fichier', $fiche->id))->assertNotFound();
    }

    public function test_la_famille_ne_voit_que_ce_qui_lui_est_destine(): void
    {
        $this->stockageIsole();
        $this->connecter($this->bibliothecaire, $this->entite);
        $pourTous = $this->publier(['titre' => 'Annales du BAC', 'visibilite' => 'tous'], $this->bibliothecaire);
        $personnel = $this->publier(['titre' => 'Livre du maître', 'visibilite' => 'personnel'], $this->bibliothecaire);
        $sixieme1 = $this->publier(['titre' => 'Cours de la 6e 1', 'visibilite' => 'classes', 'classes' => [$this->sixieme1->id]], $this->bibliothecaire);
        $sixieme2 = $this->publier(['titre' => 'Cours de la 6e 2', 'visibilite' => 'classes', 'classes' => [$this->sixieme2->id]], $this->bibliothecaire);
        $livre = app(Catalogue::class)->ajouterOuvrage(['titre' => 'Le vieux nègre et la médaille', 'categorie' => 'lecture'], 1, $this->bibliothecaire);
        app(Emprunts::class)->preter($livre->exemplaires()->firstOrFail(), ['type' => 'eleve', 'inscription_id' => $this->eleves[0]->id], $this->bibliothecaire);

        $parent = $this->parent($this->eleves[0]);
        $this->connecter($parent, $this->entite);
        $this->get(route('portail'))->assertOk()->assertSee(route('portail.bibliotheque'), false);
        $this->get(route('portail.bibliotheque'))->assertOk()
            ->assertSee('Annales du BAC')->assertSee('Cours de la 6e 1')
            ->assertDontSee('Livre du maître')->assertDontSee('Cours de la 6e 2');
        $this->get(route('portail.bibliotheque', ['onglet' => 'numerique', 'q' => 'annales']))->assertOk()->assertSee('Annales du BAC')->assertDontSee('Cours de la 6e 1');
        $this->get(route('portail.bibliotheque', ['onglet' => ['papier'], 'q' => ['x']]))->assertOk()->assertSee('Annales du BAC');
        $this->get(route('portail.bibliotheque', ['onglet' => 'papier']))->assertOk()->assertSee('Le vieux nègre et la médaille')->assertSee('Tous prêtés');
        $this->get(route('portail.bibliotheque', ['onglet' => 'emprunts']))->assertOk()->assertSee('Le vieux nègre et la médaille')->assertSee('À rendre le');

        $this->get(route('portail.bibliotheque.fichier', $pourTous->id))->assertOk();
        $this->get(route('portail.bibliotheque.fichier', $sixieme1->id))->assertOk();
        $this->get(route('portail.bibliotheque.fichier', $personnel->id))->assertNotFound();
        $this->get(route('portail.bibliotheque.fichier', $sixieme2->id))->assertNotFound();
        // L'adresse du personnel lui est fermée.
        $this->get(route('bibliotheque.fichier', $personnel->id))->assertForbidden();
    }

    public function test_les_ressources_se_lisent_dans_la_plateforme(): void
    {
        $this->stockageIsole();
        $this->connecter($this->bibliothecaire, $this->entite);
        $video = $this->publier(['titre' => 'Leçon filmée', 'visibilite' => 'tous'], $this->bibliothecaire, UploadedFile::fake()->createWithContent('lecon.mp4', self::MP4));
        $son = $this->publier(['titre' => 'Dictée enregistrée', 'visibilite' => 'tous'], $this->bibliothecaire, UploadedFile::fake()->createWithContent('dictee.mp3', self::MP3));
        $texte = $this->publier(['titre' => 'Résumé du cours', 'visibilite' => 'tous'], $this->bibliothecaire,
            UploadedFile::fake()->createWithContent('resume.txt', mb_convert_encoding("Leçon : le théorème de Thalès\nSi 2 < 3 et 5 > 4 & co\n", 'Windows-1252', 'UTF-8')));
        $pdf = $this->publier(['titre' => 'Manuel de maths', 'visibilite' => 'tous'], $this->bibliothecaire);
        $youtube = app(Catalogue::class)->publier(['titre' => 'Cours en vidéo', 'categorie' => 'cours', 'visibilite' => 'tous', 'lien' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42'], null, $this->bibliothecaire);
        $site = app(Catalogue::class)->publier(['titre' => 'Dictionnaire en ligne', 'categorie' => 'documentaire', 'visibilite' => 'tous', 'lien' => 'https://fr.wiktionary.org/'], null, $this->bibliothecaire);

        // Seuls les formats que la plateforme sait lire ; un document Word s'enregistre en PDF.
        $this->refuse(fn () => $this->publier(['titre' => 'Cours Word', 'visibilite' => 'tous'], $this->bibliothecaire, UploadedFile::fake()->createWithContent('cours.docx', "PK\x03\x04".str_repeat("\x00", 64))), 'Enregistrer sous › PDF');
        $this->refuse(fn () => $this->publier(['titre' => 'Gros PDF', 'visibilite' => 'tous'], $this->bibliothecaire, UploadedFile::fake()->create('gros.pdf', 11 * 1024)), '10 Mo au plus');
        $this->refuse(fn () => $this->publier(['titre' => 'Longue vidéo', 'visibilite' => 'tous'], $this->bibliothecaire, UploadedFile::fake()->create('longue.mp4', 51 * 1024)), '50 Mo au plus');

        // La liste ouvre le lecteur, avec le bon verbe.
        $this->get(route('bibliotheque'))->assertOk()
            ->assertSee(route('bibliotheque.lire', $video->id), false)->assertSee('Regarder')->assertSee('Écouter')
            ->assertDontSee(route('bibliotheque.fichier', $pdf->id), false);

        $this->get(route('bibliotheque.lire', $pdf->id))->assertOk()->assertSee('Manuel de maths')
            ->assertSee('data-lecteur-pdf="'.route('bibliotheque.fichier', $pdf->id).'"', false)->assertSee('x-data="lecteurPdf"', false);
        $this->get(route('bibliotheque.lire', $video->id))->assertOk()->assertSee('<video controls preload="metadata" playsinline src="'.route('bibliotheque.fichier', $video->id).'"', false);
        $this->get(route('bibliotheque.lire', $son->id))->assertOk()->assertSee('<audio controls', false);
        $this->get(route('bibliotheque.lire', $texte->id))->assertOk()->assertSee('Leçon : le théorème de Thalès')
            ->assertSee('Si 2 &lt; 3 et 5 &gt; 4 &amp; co', false);
        $this->get(route('bibliotheque.lire', $youtube->id))->assertOk()->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false);
        $this->get(route('bibliotheque.lire', $site->id))->assertOk()->assertSee('fr.wiktionary.org')->assertSee('Ouvrir le site');

        // Le fichier s'affiche dans la page et se lit par morceaux (avance dans une vidéo, iPhone).
        $reponse = $this->get(route('bibliotheque.fichier', $video->id))->assertOk()->assertHeader('Content-Type', 'video/mp4')->assertHeader('Accept-Ranges', 'bytes');
        $this->assertStringStartsWith('inline', (string) $reponse->headers->get('Content-Disposition'));
        $morceau = $this->get(route('bibliotheque.fichier', $video->id), ['Range' => 'bytes=0-9'])->assertStatus(206);
        $this->assertSame('bytes 0-9/'.strlen(self::MP4), $morceau->headers->get('Content-Range'));
        $this->assertStringStartsWith('attachment', (string) $this->get(route('bibliotheque.fichier', $pdf->id).'?telecharger=1')->assertOk()->headers->get('Content-Disposition'));

        // Fichier publié avant la règle (format non lisible) : il se télécharge ; ressource archivée : introuvable.
        $pdf->forceFill(['fichier_nom' => 'ancien.docx'])->save();
        $this->get(route('bibliotheque.lire', $pdf->id))->assertOk()->assertSee('ne s’affiche pas dans la plateforme', false);
        $this->assertStringStartsWith('attachment', (string) $this->get(route('bibliotheque.fichier', $pdf->id))->headers->get('Content-Disposition'));
        app(Catalogue::class)->archiver($video, 'Remplacée', $this->bibliothecaire);
        $this->get(route('bibliotheque.lire', $video->id))->assertNotFound();
    }

    public function test_la_famille_lit_dans_son_portail(): void
    {
        $this->stockageIsole();
        $this->connecter($this->bibliothecaire, $this->entite);
        $pdf = $this->publier(['titre' => 'Annales du BEPC', 'visibilite' => 'tous'], $this->bibliothecaire);
        $video = $this->publier(['titre' => 'Cours de la 6e 1', 'visibilite' => 'classes', 'classes' => [$this->sixieme1->id]], $this->bibliothecaire, UploadedFile::fake()->createWithContent('cours.mp4', self::MP4));
        $personnel = $this->publier(['titre' => 'Livre du maître', 'visibilite' => 'personnel'], $this->bibliothecaire);
        $autreClasse = $this->publier(['titre' => 'Cours de la 6e 2', 'visibilite' => 'classes', 'classes' => [$this->sixieme2->id]], $this->bibliothecaire);

        $this->connecter($this->parent($this->eleves[0]), $this->entite);
        $this->get(route('portail.bibliotheque'))->assertOk()->assertSee(route('portail.bibliotheque.lire', $pdf->id), false)->assertSee('Regarder');
        $this->get(route('portail.bibliotheque.lire', $pdf->id))->assertOk()->assertSee('Annales du BEPC')
            ->assertSee('data-lecteur-pdf="'.route('portail.bibliotheque.fichier', $pdf->id).'"', false);
        $this->get(route('portail.bibliotheque.lire', $video->id))->assertOk()->assertSee('<video', false)->assertSee(route('portail.bibliotheque.fichier', $video->id), false);
        $this->get(route('portail.bibliotheque.fichier', $video->id), ['Range' => 'bytes=4-11'])->assertStatus(206);
        $this->get(route('portail.bibliotheque.lire', $personnel->id))->assertNotFound();
        $this->get(route('portail.bibliotheque.lire', $autreClasse->id))->assertNotFound();
        // Le lecteur du personnel renvoie la famille vers le sien.
        $this->get(route('bibliotheque.lire', $pdf->id))->assertRedirect(route('portail.bibliotheque.lire', $pdf->id));
    }

    public function test_la_bibliotheque_est_dans_tous_les_espaces(): void
    {
        foreach (array_keys(config('talensys.roles')) as $role) {
            if (in_array($role, ['super_administrateur', 'parent', 'eleve'], true)) {
                continue;
            }
            $compte = $this->creerUtilisateur($this->entite, $role);
            $this->connecter($compte, $this->entite);
            $cles = array_column(array_merge(Menu::pour($compte), Menu::secondaires($compte)), 'cle');
            $this->assertContains('bibliotheque', $cles, "Bibliothèque absente pour le rôle $role.");
        }
        $this->connecter($this->bibliothecaire, $this->entite);
        $this->assertSame(['accueil', 'bibliotheque'], array_column(Menu::pour($this->bibliothecaire), 'cle'));

        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('bibliotheque'))->assertOk()->assertSee('Ressources numériques')->assertDontSee('Publier une ressource');
    }

    /** Décision du client du 08/12/2026 : les programmes officiels publiés en une fois, rangés par matière et niveau. */
    public function test_importer_les_programmes_officiels_dans_la_bibliotheque(): void
    {
        $racine = $this->stockageIsole();
        $dossier = $racine.'/source/6eme';
        mkdir($dossier, 0777, true);
        $contenu = '%PDF-1.4
1 0 obj << /Type /Catalog >> endobj
trailer << /Root 1 0 R >>
%%EOF
';
        foreach (['SVT_6eme.pdf', '01. Prog Éduct MATHS 6e CND 0923.pdf', 'inconnu.pdf'] as $nom) {
            file_put_contents($dossier.'/'.$nom, $contenu);
        }
        file_put_contents($racine.'/source/EM_CYCLES_SECONDAIRES.pdf', 'pas un pdf');
        $this->bibliothecaire->forceFill(['email' => 'bibliotheque@exemple.ci'])->save();
        $this->secretaire->forceFill(['email' => 'secretariat@exemple.ci'])->save();

        $this->artisan('talensys:importer-programmes', ['dossier' => $racine.'/source', '--entite' => $this->entite->code, '--auteur' => $this->bibliothecaire->email])
            ->expectsOutputToContain('2 programme(s) publié(s)')
            ->expectsOutputToContain('Fichier non identifié, non publié : 6eme'.DIRECTORY_SEPARATOR.'inconnu.pdf')
            ->expectsOutputToContain('EM_CYCLES_SECONDAIRES.pdf')
            ->assertFailed();

        $ressources = Ressource::query()->where('categorie', 'programme_officiel')->orderBy('titre')->get();
        $this->assertSame(['Programme éducatif – Mathématiques – 6e', 'Programme éducatif – Sciences de la vie et de la Terre – 6e'], $ressources->pluck('titre')->all());
        $this->assertSame([Ressource::VISIBLE_PERSONNEL], $ressources->pluck('visibilite')->unique()->values()->all());
        $this->assertSame(Matiere::query()->where('code', 'MATH')->value('id'), $ressources->first()->matiere_id);
        $this->assertNotNull($ressources->first()->niveau_id);
        $this->assertSame('01. Prog Educt MATHS 6e CND 0923.pdf', $ressources->first()->fichier_nom);

        // Relancer ne publie pas deux fois.
        unlink($racine.'/source/EM_CYCLES_SECONDAIRES.pdf');
        $this->artisan('talensys:importer-programmes', ['dossier' => $racine.'/source', '--entite' => $this->entite->code, '--auteur' => $this->bibliothecaire->email])
            ->expectsOutputToContain('0 programme(s) publié(s)')->expectsOutputToContain('2 déjà présent(s)')->assertSuccessful();
        $this->assertSame(2, Ressource::query()->where('categorie', 'programme_officiel')->count());

        // Un compte qui ne publie pas dans la bibliothèque est refusé.
        $this->artisan('talensys:importer-programmes', ['dossier' => $racine.'/source', '--entite' => $this->entite->code, '--auteur' => $this->secretaire->email])
            ->expectsOutputToContain('ne publie pas dans la bibliothèque')->assertFailed();
    }
}
