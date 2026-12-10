<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Services\Eleves;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Finances\Enums\CanalRelance;
use App\Domaine\Finances\Modeles\Relance;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Montant;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Inscriptions\NouvelleInscription;
use App\Livewire\Parametres\PiecesDossier;
use App\Livewire\Recherche;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Écrans P-SEC-1 (inscription), P-SEC-3 (recherche), ELV-01 (fiche), ELV-05 (pièces). */
class EcransElevesTest extends ElevesTestCase
{
    /** CA-ELV-01 : une inscription complète sur une seule page. */
    public function test_la_secretaire_inscrit_un_eleve_en_une_page(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $sixieme = Niveau::query()->where('code', '6e')->value('id');

        $this->get(route('inscriptions.nouvelle'))->assertOk()->assertSee('Inscrire un élève')->assertSee('Récapitulatif');

        Livewire::test(NouvelleInscription::class)
            ->set('nom', 'Kouassi')->set('prenoms', 'Aya')->set('sexe', 'F')->set('dateNaissance', '2014-05-12')
            ->set('responsables.0.telephone', '07 07 12 34 56')->set('responsables.0.nom', 'Kouassi')->set('responsables.0.prenoms', 'Jean')->set('responsables.0.lien', 'pere')
            ->set('niveauId', $sixieme)
            ->assertSet('classeId', $this->sixieme1->id)
            ->assertSee('Proposée')
            ->call('inscrire')
            ->assertHasNoErrors()
            ->assertSee('Aya KOUASSI est inscrite en 6e 1')
            ->assertSee('Dossier incomplet')
            ->call('inscrireUnAutre')
            ->assertSet('inscriptionCreee', null)
            ->assertSet('niveauId', $sixieme);

        $this->assertSame('26-00001', Eleve::query()->sole()->matricule);
    }

    /** CA-ELV-02 : saisir le téléphone d'un parent connu affiche ses autres enfants. */
    public function test_le_parent_connu_et_les_eleves_ressemblants_sont_proposes(): void
    {
        $this->inscrire();
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(NouvelleInscription::class)
            ->set('responsables.0.telephone', '0707123456')
            ->assertSee('Ce numéro est déjà celui de :')
            ->assertSee('KOUASSI Jean')->assertSee('enfants : Aya KOUASSI')
            ->set('nom', 'Kouas')
            ->assertSee('Déjà connus : est-ce l\'un d\'eux ?', false)
            ->set('nom', 'Kouassi')->set('prenoms', 'Aya')->set('dateNaissance', '2014-05-12')
            ->assertSee('Un élève porte déjà ce nom et cette date de naissance')
            ->call('choisirEleve', Eleve::query()->sole()->id)
            ->assertSet('type', 'reinscription')
            ->assertSee('Matricule 26-00001');
    }

    public function test_un_homonyme_confirme_est_inscrit(): void
    {
        $this->inscrire();
        $this->connecter($this->secretaire, $this->entite);

        $ecran = Livewire::test(NouvelleInscription::class)
            ->set('nom', 'Kouassi')->set('prenoms', 'Aya')->set('sexe', 'F')->set('dateNaissance', '2014-05-12')
            ->set('responsables.0.telephone', '0505050505')->set('responsables.0.nom', 'Yao')->set('responsables.0.prenoms', 'Akissi')->set('responsables.0.lien', 'mere')
            ->set('niveauId', Niveau::query()->where('code', '6e')->value('id'))
            ->call('inscrire')
            ->assertHasErrors('inscription');

        $ecran->set('autrePersonne', true)->call('inscrire')->assertHasNoErrors()->assertSee('est inscrite');
        $this->assertSame(2, Eleve::query()->count());
    }

    /** ELV-01, CA-SOC-04, RG-ELV-07 : la fiche, son cloisonnement et la santé réservée. */
    public function test_la_fiche_eleve_selon_les_roles(): void
    {
        $eleve = $this->inscrire()->eleve;
        app(Eleves::class)->modifier($eleve, ['nom' => 'Kouassi', 'prenoms' => 'Aya', 'sexe' => 'F', 'date_naissance' => '2014-05-12', 'sante' => 'Allergie aux arachides']);

        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('eleves.fiche', $eleve->id))->assertOk()
            ->assertSee('KOUASSI Aya')->assertSee('6e 1 · 2026-2027')->assertSee('Dossier incomplet')
            ->assertDontSee('Allergie aux arachides');

        $this->connecter($this->creerUtilisateur($this->entite, 'directeur'), $this->entite);
        $this->get(route('eleves.fiche', $eleve->id))->assertOk()->assertSee('Allergie aux arachides')->assertDontSee("Modifier l'identité", false);
        Livewire::test(FicheEleve::class, ['eleve' => $eleve->id])->call('editerIdentite')->assertForbidden();

        // Un compte d'un autre établissement du groupe ne trouve pas l'élève.
        $lycee = $this->creerEntite();
        $this->connecter($this->creerUtilisateur($lycee, 'secretaire'), $lycee);
        $this->get(route('eleves.fiche', $eleve->id))->assertNotFound();
        $this->get(route('eleves.photo', $eleve->id))->assertNotFound();
    }

    public function test_la_section_finances_respecte_le_droit_au_detail_ou_au_seul_solde(): void
    {
        $inscription = $this->inscrire();
        $eleve = $inscription->eleve;
        Relance::query()->create([
            'entite_id' => $this->entite->id,
            'inscription_id' => $inscription->id,
            'canal' => CanalRelance::Sms,
            'montant_du' => 10000,
            'creee_par' => $this->secretaire->id,
            'cree_le' => now(),
        ]);
        $url = route('eleves.fiche', ['eleve' => $eleve->id, 'section' => 'finances']);

        $this->connecter($this->secretaire, $this->entite);
        $this->get($url)->assertOk()
            ->assertSee('Solde restant')
            ->assertSee('Arriérés antérieurs')
            ->assertSee('Prochaine échéance')
            ->assertDontSee('Frais et échéances');

        $this->connecter($this->creerUtilisateur($this->entite, 'comptable'), $this->entite);
        $this->get($url)->assertOk()->assertSee('Frais et échéances')->assertSee('Échu à ce jour')
            ->assertSee('Historique des relances')
            ->assertSee(Montant::formater(10000), false);

        $this->connecter($this->creerUtilisateur($this->entite, 'surveillant'), $this->entite);
        $this->get($url)->assertForbidden();
    }

    public function test_modifier_la_fiche_pieces_responsables_et_photo(): void
    {
        $eleve = $this->inscrire()->eleve;
        $this->connecter($this->secretaire, $this->entite);
        $extrait = PieceRequise::query()->where('libelle', "Extrait d'acte de naissance")->firstOrFail();

        $fiche = Livewire::test(FicheEleve::class, ['eleve' => $eleve->id])
            ->call('marquerPiece', $extrait->id, true)
            ->assertSee('reçue le')
            ->call('editerIdentite')->set('identite.lieu_naissance', 'Bouaké')->call('enregistrerIdentite')->assertHasNoErrors()
            ->set('section', 'responsables')
            ->call('ajouterResponsable')->set('tuteur.telephone', '0505050505')->set('tuteur.nom', 'Yao')->set('tuteur.prenoms', 'Akissi')->set('lien.lien', 'mere')
            ->call('enregistrerNouveauResponsable')->assertHasNoErrors()
            ->assertSee('YAO Akissi');

        $this->assertSame('Bouaké', $eleve->refresh()->lieu_naissance);
        $this->assertSame(2, Responsabilite::query()->where('eleve_id', $eleve->id)->count());

        $image = imagecreatetruecolor(300, 300);
        ob_start();
        imagejpeg($image);
        $fiche->call('ouvrirPhoto')->call('enregistrerPhoto', 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean()))->assertHasNoErrors();

        $this->get(route('eleves.photo', $eleve->id))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        Storage::disk('local')->delete((string) $eleve->refresh()->photo_chemin);
    }

    /** P-SEC-3 : retrouver un élève en tapant son nom, et l'ouvrir avec Entrée. */
    public function test_recherche_globale(): void
    {
        $eleve = $this->inscrire()->eleve;
        $this->connecter($this->secretaire, $this->entite);

        Livewire::test(Recherche::class)
            ->set('terme', 'aya kouas')->assertSee('KOUASSI Aya')->assertSee('6e 1')
            ->set('terme', '07 07 12 34 56')->assertSee('KOUASSI Aya')
            ->set('terme', '26-0000')->assertSee('KOUASSI Aya')
            ->set('terme', 'inconnu')->assertSee('Aucun élève ne correspond')
            ->set('terme', 'kouassi')->call('ouvrirPremier')->assertRedirect(route('eleves.fiche', $eleve->id));

        $this->get(route('accueil'))->assertSee('Rechercher un élève');
    }

    public function test_listes_des_eleves_et_des_inscriptions(): void
    {
        $this->inscrire();
        $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Issa', 'sexe' => 'M']], $this->sixieme2);
        $this->connecter($this->secretaire, $this->entite);

        $this->get(route('eleves'))->assertOk()->assertSeeInOrder(['BAMBA Issa', 'KOUASSI Aya'])->assertSee('2 élèves en 2026-2027');
        $this->get(route('eleves', ['classe' => $this->sixieme2->id]))->assertSee('BAMBA Issa')->assertDontSee('KOUASSI Aya');
        $this->get(route('inscriptions'))->assertOk()->assertSee('Dossiers incomplets')->assertSee('2026-00002');

        // L'administrateur consulte les élèves mais n'inscrit pas (matrice des droits).
        $this->connecter($this->creerUtilisateur($this->entite, 'administrateur'), $this->entite);
        $this->get(route('eleves'))->assertOk()->assertDontSee('Inscrire un élève');
        $this->get(route('inscriptions'))->assertForbidden();
    }

    /** ELV-05 : la liste des pièces est paramétrable ; les dossiers ouverts sont recalculés. */
    public function test_parametrer_les_pieces_du_dossier(): void
    {
        $inscription = $this->inscrire();
        foreach (PieceRequise::query()->get() as $piece) {
            app(Inscriptions::class)->marquerPiece($inscription, $piece, true, $this->secretaire);
        }
        $this->assertTrue($inscription->refresh()->dossier_complet);
        $this->connecter($this->creerUtilisateur($this->entite, 'administrateur'), $this->entite);

        $this->get(route('parametres.pieces'))->assertOk()->assertSee("Extrait d'acte de naissance")->assertSee('Tous les élèves');

        Livewire::test(PiecesDossier::class)
            ->call('creer')->set('libelle', 'Certificat de vaccination')->set('portee', 'niveau-'.Niveau::query()->where('code', '6e')->value('id'))
            ->call('enregistrer')->assertHasNoErrors()->assertSee('Certificat de vaccination')->assertSee('6e');

        $this->assertFalse($inscription->refresh()->dossier_complet);
    }

    /** Passage dans le groupe : l'élève du collège garde sa fiche au lycée (RG-ELV-01). */
    public function test_un_eleve_du_groupe_garde_sa_fiche_en_changeant_d_etablissement(): void
    {
        $eleve = $this->inscrire()->eleve;
        $lycee = $this->creerEntite();
        $suivante = $this->creerAnnee('2027-2028', activer: false);
        $this->tarifsDeBase($suivante, $lycee);
        $classeLycee = app(EntiteCourante::class)->pour($lycee->id, fn () => app(Classes::class)->creerGroupe($suivante, Niveau::query()->where('code', '5e')->firstOrFail(), null, 1, 50)->first());
        $this->connecter($this->creerUtilisateur($lycee, 'secretaire'), $lycee);

        Livewire::withQueryParams(['annee' => $suivante->id])->test(NouvelleInscription::class)
            ->set('nom', 'Kouassi')->set('prenoms', 'Aya')->set('dateNaissance', '2014-05-12')
            ->assertSee('Un élève porte déjà ce nom')
            ->call('choisirEleve', $eleve->id)
            ->set('niveauId', $classeLycee->niveau_id)
            ->call('inscrire')->assertHasNoErrors();

        $this->assertSame(1, Eleve::query()->count());
        $this->assertSame(2, app(EntiteCourante::class)->sansCloisonnement(fn () => Inscription::query()->where('eleve_id', $eleve->id)->count()));
    }
}
