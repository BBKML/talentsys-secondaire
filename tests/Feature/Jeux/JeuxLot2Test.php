<?php

namespace Tests\Feature\Jeux;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Jeux\Modeles\DefiJeu;
use App\Domaine\Jeux\Modeles\PartieJeu;
use App\Domaine\Jeux\Services\DefisJeux;
use App\Domaine\Jeux\Services\JeuxEducatifs;
use App\Domaine\Jeux\Support\CatalogueJeux;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Livewire\Parametres\Jeux as OngletJeux;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * Jeux éducatifs, lot 2 (25/12/2026) : défi chrono, carte muette, dames et échecs ; heures de jeu choisies
 * par la direction ; parties entre camarades de la même classe (proposer, accepter ou refuser, jouer à
 * son tour, abandonner, expiration), jamais avec un élève d'une autre classe ni depuis un compte parent.
 */
class JeuxLot2Test extends ElevesTestCase
{
    private User $directeur;

    private Inscription $adou;

    private Inscription $bamba;

    private Inscription $kone;

    /** Mercredi 3 mars 2027 à 10 h, pendant les cours. */
    private const MERCREDI_MATIN = '2027-03-03 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->adou = $this->inscrire(['identite' => ['nom' => 'Adou', 'prenoms' => 'Marc', 'sexe' => 'M', 'date_naissance' => '2014-01-01'], 'responsables' => [['telephone' => '0701010101']]]);
        $this->bamba = $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Awa', 'sexe' => 'F', 'date_naissance' => '2014-02-01'], 'responsables' => [['telephone' => '0701010103']]]);
        $this->kone = $this->inscrire(['identite' => ['nom' => 'Koné', 'prenoms' => 'Ali', 'sexe' => 'M', 'date_naissance' => '2008-01-01'], 'responsables' => [['telephone' => '0701010102']]], $this->terminaleD);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        app(AccesEleves::class)->ouvrirClasse($this->terminaleD, $this->secretaire);
        User::query()->whereIn('eleve_id', [$this->adou->eleve_id, $this->bamba->eleve_id, $this->kone->eleve_id])->update(['doit_changer_mdp' => false]);
        app(Modules::class)->oublier();
        app(Modules::class)->basculer('jeux', true, $super, $this->entite->id);
        app(Modules::class)->oublier();
    }

    private function eleve(Inscription $inscription): static
    {
        return $this->connecter(User::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail(), $this->entite);
    }

    /** @param  array<string, mixed>  $donnees */
    private function partie(string $jeu, array $donnees)
    {
        return $this->postJson(route('portail.jeux.partie', ['jeu' => $jeu]), $donnees);
    }

    private function coup(DefiJeu $defi, int $numero, string $coup, ?string $fin = null)
    {
        return $this->postJson(route('portail.jeux.defi.coups', ['defi' => $defi->id]), ['numero' => $numero, 'coup' => $coup] + ($fin ? ['fin' => $fin] : []));
    }

    private function proposer(string $jeu, Inscription $adversaire)
    {
        return $this->post(route('portail.jeux.defis.proposer'), ['jeu' => $jeu, 'adversaire' => $adversaire->id]);
    }

    public function test_les_nouveaux_jeux_gardent_leurs_resultats(): void
    {
        $this->eleve($this->adou);
        $this->get(route('portail.jeux'))->assertOk()->assertSee('Défi chrono')->assertSee('Carte muette')->assertSee('Dames')->assertSee('Échecs')
            ->assertSee('Parties entre camarades')->assertSee('Aucune partie en cours.');

        // Défi chrono : toutes les listes pour « Tout mélangé », une seule sinon.
        $page = $this->get(route('portail.jeux.jouer', ['jeu' => 'defi-chrono']))->assertOk()->assertSee('data-jeu="defi-chrono"', false)->getContent();
        $this->assertStringContainsString('Yamoussoukro', (string) $page);
        $this->assertStringContainsString('Antananarivo', (string) $page);
        $this->assertStringContainsString('Fer', (string) $page);
        $this->assertStringNotContainsString('Yamoussoukro', (string) $this->get(route('portail.jeux.jouer', ['jeu' => 'defi-chrono', 'variante' => 'elements']))->getContent());
        $this->partie('defi-chrono', ['variante' => 'melange', 'score' => 18, 'duree' => 61])->assertOk()
            ->assertJson(['record' => true, 'message' => 'Nouveau record : 18 bonnes réponses !']);

        // Carte muette : la capitale de chaque pays arrive avec la page ; 12 pays au plus.
        $this->get(route('portail.jeux.jouer', ['jeu' => 'carte-muette', 'variante' => 'capitales']))->assertOk()->assertSee('Bamako');
        $this->partie('carte-muette', ['variante' => 'pays', 'score' => 9, 'duree' => 80])->assertOk()->assertJson(['records' => 'Record : 9 pays trouvés · 1 partie']);
        $this->partie('carte-muette', ['variante' => 'pays', 'score' => 13, 'duree' => 80])->assertStatus(422);

        // Dames et échecs : le jeu envoie le résultat ; le record, ce sont les victoires.
        $this->partie('dames', ['variante' => 'moyen', 'score' => 12, 'duree' => 600, 'resultat' => 'victoire'])->assertOk()
            ->assertJson(['record' => true, 'message' => 'Victoire enregistrée !', 'records' => '1 victoire sur 1 partie']);
        $this->partie('dames', ['variante' => 'moyen', 'score' => 4, 'duree' => 700, 'resultat' => 'defaite'])->assertOk()
            ->assertJson(['record' => false, 'message' => 'Partie enregistrée : la revanche vous attend.', 'records' => '1 victoire sur 2 parties']);
        $this->partie('echecs', ['variante' => 'facile', 'score' => 3, 'duree' => 900, 'resultat' => 'nul'])->assertOk()->assertJson(['message' => 'Match nul enregistré.']);
        $this->partie('echecs', ['variante' => 'facile', 'score' => 3, 'duree' => 900])->assertStatus(422)
            ->assertJson(['message' => 'Ce résultat n’a pas pu être gardé : rejouez la partie jusqu’au bout.']);
        $this->partie('echecs', ['variante' => 'facile', 'score' => 3, 'duree' => 900, 'resultat' => 'gagne'])->assertStatus(422)->assertJsonValidationErrors('resultat');
        $this->partie('echecs', ['variante' => 'facile', 'score' => 16, 'duree' => 900, 'resultat' => 'victoire'])->assertStatus(422);
        // Le résultat envoyé ne vaut que pour les dames et les échecs : l'awalé le déduit toujours des graines.
        $this->partie('awale', ['variante' => 'moyen', 'score' => 20, 'duree' => 300, 'resultat' => 'victoire'])->assertOk();
        $this->assertSame(['victoire', 'defaite', 'nul', 'defaite'], PartieJeu::query()->whereIn('jeu', ['dames', 'echecs', 'awale'])->orderBy('id')->pluck('resultat')->all());

        // Chaque jeu a sa vignette, sa famille et des bornes cohérentes.
        foreach (CatalogueJeux::JEUX as $cle => $jeu) {
            $this->assertArrayHasKey($jeu['famille'], CatalogueJeux::FAMILLES, $cle);
            $this->assertLessThan($jeu['score_max'], $jeu['score_min'], $cle);
            $this->assertSame(isset($jeu['resultat']), $jeu['contre_ordinateur'] ?? false, $cle);
        }
        $this->assertSame(['awale', 'dames', 'echecs'], CatalogueJeux::jeuxDeDefi());
    }

    public function test_les_heures_de_jeu(): void
    {
        $jeux = app(JeuxEducatifs::class);
        $this->assertTrue($jeux->ouvertMaintenant($this->entite->id, CarbonImmutable::parse(self::MERCREDI_MATIN)));

        $this->connecter($this->directeur, $this->entite);
        Livewire::test(OngletJeux::class)->assertSet('limiterHeures', false)->assertSee('Les élèves jouent à toute heure.')
            ->set('limiterHeures', true)->set('debut', '16:00')->set('fin', '16:00')->call('enregistrerHeures')
            ->assertHasErrors('fin')->assertSee('L’heure de fin doit venir après l’heure de début')
            ->set('fin', '21:00:00')->call('enregistrerHeures')->assertHasNoErrors()
            ->assertDispatched('notifier', message: 'Heures enregistrées : les élèves jouent de 16 h à 21 h en semaine, toute la journée le samedi et le dimanche.');
        $this->assertSame(['debut' => '16:00', 'fin' => '21:00', 'week_end' => true], $jeux->horaires($this->entite->id));

        $quand = fn (string $moment, int $grace = 0) => $jeux->ouvertMaintenant($this->entite->id, CarbonImmutable::parse($moment), $grace);
        $this->assertFalse($quand(self::MERCREDI_MATIN));
        $this->assertTrue($quand('2027-03-03 16:00:00'));
        $this->assertFalse($quand('2027-03-03 21:00:00'));
        $this->assertTrue($quand('2027-03-03 21:20:00', JeuxEducatifs::GRACE_MINUTES));
        $this->assertFalse($quand('2027-03-03 21:40:00', JeuxEducatifs::GRACE_MINUTES));
        $this->assertTrue($quand('2027-03-06 10:00:00'), 'Samedi : toute la journée.');

        // Pendant les cours : la page le dit, le jeu ne se charge pas, une partie ne se garde pas.
        $this->travelTo(CarbonImmutable::parse(self::MERCREDI_MATIN));
        $this->eleve($this->adou);
        $this->get(route('portail.jeux'))->assertOk()->assertSee('Les jeux sont fermés pour le moment. Ils sont ouverts de 16 h à 21 h en semaine, toute la journée le samedi et le dimanche.');
        $this->get(route('portail.jeux.jouer', ['jeu' => 'calcul-mental']))->assertOk()->assertSee('Les jeux sont fermés pour le moment')->assertDontSee('data-jeu=', false);
        $this->partie('calcul-mental', ['variante' => 'niveau-1', 'score' => 12, 'duree' => 60])->assertStatus(422)
            ->assertJson(['message' => 'Les jeux sont fermés à cette heure : la partie n’a pas été gardée.']);
        $this->proposer('dames', $this->bamba)->assertSessionHas('erreur', 'Les jeux sont fermés à cette heure : vous reprendrez plus tard.');

        // Le soir ; après la fermeture, une partie commencée se garde encore 30 minutes.
        $this->travelTo(CarbonImmutable::parse('2027-03-03 17:00:00'));
        $this->get(route('portail.jeux'))->assertOk()->assertDontSee('Les jeux sont fermés pour le moment')
            ->assertSee('Les jeux sont ouverts de 16 h à 21 h en semaine');
        $this->travelTo(CarbonImmutable::parse('2027-03-03 21:10:00'));
        $this->get(route('portail.jeux'))->assertOk()->assertSee('Les jeux sont fermés pour le moment');
        $this->partie('calcul-mental', ['variante' => 'niveau-1', 'score' => 12, 'duree' => 60])->assertOk();

        // Sans limite : à toute heure.
        $jeux->modifierHoraires($this->entite->id, null);
        $this->assertNull($jeux->horaires($this->entite->id));
        $this->assertTrue($quand(self::MERCREDI_MATIN));
        $this->expectException(RegleMetierException::class);
        $jeux->modifierHoraires($this->entite->id, ['debut' => '25:00', 'fin' => '26:00', 'week_end' => true]);
    }

    public function test_une_partie_entre_camarades(): void
    {
        // Marc défie Awa, de sa classe, aux dames.
        $this->eleve($this->adou);
        $this->get(route('portail.jeux.jouer', ['jeu' => 'dames']))->assertOk()->assertSee('Défier un camarade')->assertSee('Awa BAMBA')->assertDontSee('Ali KONÉ');
        $this->get(route('portail.jeux.jouer', ['jeu' => 'calcul-mental']))->assertOk()->assertDontSee('Défier un camarade');
        $this->proposer('dames', $this->bamba)->assertSessionHas('succes');
        $defi = DefiJeu::query()->sole();
        $this->assertSame([DefiJeu::PROPOSE, $this->adou->id, $this->bamba->id], [$defi->statut, $defi->inscription_id, $defi->adversaire_inscription_id]);
        $this->get(route('portail.jeux.defi', ['defi' => $defi->id]))->assertOk()->assertSee('Dames contre Awa BAMBA')->assertSee('En attente de la réponse de Awa BAMBA')
            ->assertSee('Annuler le défi');
        // Un seul défi ouvert par jeu entre deux camarades, dans un sens ou dans l'autre.
        $this->proposer('dames', $this->bamba)->assertSessionHas('erreur', 'Une partie de dames est déjà ouverte avec Awa BAMBA : retrouvez-la dans « Mes défis ».');

        // Awa le voit (pastille du menu) et l'accepte.
        $this->eleve($this->bamba);
        $this->get(route('portail.jeux'))->assertOk()->assertSee('Marc ADOU vous défie')->assertSee('Accepter')->assertSee('défis en attente');
        $this->proposer('dames', $this->adou)->assertSessionHas('erreur');
        $this->post(route('portail.jeux.defi.accepter', ['defi' => $defi->id]))->assertRedirect(route('portail.jeux.defi', ['defi' => $defi->id]));
        $this->assertSame(DefiJeu::EN_COURS, $defi->fresh()->statut);
        $page = $this->get(route('portail.jeux.defi', ['defi' => $defi->id]))->assertOk()->assertSee('Au tour de Marc ADOU')->assertSee('Abandonner la partie')->getContent();
        $this->assertStringContainsString('&quot;moi&quot;:1', (string) $page);

        // Chacun à son tour, coup après coup.
        $this->coup($defi, 1, '63-54')->assertStatus(422)->assertJson(['message' => 'Ce n’est pas à vous de jouer : attendez le coup de votre adversaire.']);
        $this->eleve($this->adou);
        $this->coup($defi, 1, '63-54')->assertOk()->assertJson(['statut' => 'en_cours', 'nombre' => 1]);
        $this->coup($defi, 2, '61-52')->assertStatus(422);
        $this->eleve($this->bamba);
        $this->getJson(route('portail.jeux.defi.etat', ['defi' => $defi->id, 'depuis' => 0]))->assertOk()->assertExactJson(['statut' => 'en_cours', 'trait' => 1, 'nombre' => 1, 'coups' => ['63-54']]);
        $this->coup($defi, 1, '36-45')->assertStatus(422)->assertJson(['message' => 'La partie a avancé sur un autre appareil : la page se met à jour.']);
        $this->coup($defi, 2, '36-45')->assertOk();
        $this->eleve($this->adou);
        $this->coup($defi, 3, 'x;drop table')->assertStatus(422)->assertJson(['message' => 'Ce coup n’a pas pu être lu : rechargez la page.']);
        $this->getJson(route('portail.jeux.defi.etat', ['defi' => $defi->id, 'depuis' => 1]))->assertJson(['coups' => ['36-45'], 'trait' => 0]);
        $this->assertSame(1, app(DefisJeux::class)->aTraiter($this->adou));

        // Un élève d'une autre classe ne voit ni ne joue la partie, et ne défie pas hors de sa classe.
        $this->eleve($this->kone);
        $this->get(route('portail.jeux.defi', ['defi' => $defi->id]))->assertNotFound();
        $this->getJson(route('portail.jeux.defi.etat', ['defi' => $defi->id]))->assertNotFound();
        $this->coup($defi, 3, '54-43')->assertNotFound();
        $this->post(route('portail.jeux.defi.abandonner', ['defi' => $defi->id]))->assertNotFound();
        $this->proposer('dames', $this->adou)->assertSessionHas('erreur', 'Choisissez un camarade de votre classe qui a son compte élève.');

        // Le coup qui finit la partie dit qui gagne.
        $this->eleve($this->adou);
        $this->coup($defi, 3, '54-43', 'premier')->assertOk()->assertJson(['statut' => 'termine']);
        $this->assertSame([DefiJeu::TERMINE, DefiJeu::PREMIER, 'partie'], [$defi->fresh()->statut, $defi->fresh()->resultat, $defi->fresh()->fin_par]);
        $this->get(route('portail.jeux'))->assertOk()->assertSee('Dernières parties terminées (1)')->assertSee('Vous avez gagné');
        $this->eleve($this->bamba);
        $this->get(route('portail.jeux.defi', ['defi' => $defi->id]))->assertOk()->assertSee('Marc ADOU a gagné')->assertDontSee('Abandonner la partie');
        $this->coup($defi, 4, '45-34')->assertStatus(422)->assertJson(['message' => 'Cette partie est terminée : la page se met à jour.']);
        $this->assertSame(3, $defi->coups()->count());
    }

    public function test_refuser_annuler_abandonner_et_expirer(): void
    {
        $defis = app(DefisJeux::class);
        $this->eleve($this->adou);
        $this->proposer('echecs', $this->bamba);
        $this->proposer('awale', $this->bamba);
        [$echecs, $awale] = DefiJeu::query()->orderBy('id')->get()->all();

        // Awa refuse les échecs ; Marc annule l'awalé.
        $this->eleve($this->bamba);
        $this->post(route('portail.jeux.defi.refuser', ['defi' => $echecs->id]))->assertRedirect(route('portail.jeux'))->assertSessionHas('succes', 'Défi refusé.');
        $this->post(route('portail.jeux.defi.annuler', ['defi' => $awale->id]))->assertSessionHas('erreur', 'Ce défi ne peut plus être annulé.');
        $this->eleve($this->adou);
        $this->post(route('portail.jeux.defi.annuler', ['defi' => $awale->id]))->assertSessionHas('succes', 'Défi annulé.');
        $this->assertSame([DefiJeu::REFUSE, DefiJeu::ANNULE], [$echecs->fresh()->statut, $awale->fresh()->statut]);
        $this->assertSame('Awa BAMBA a refusé le défi', DefisJeux::issue($echecs->fresh(), $this->adou));
        $this->assertSame('Vous avez refusé le défi', DefisJeux::issue($echecs->fresh(), $this->bamba));

        // Une nouvelle partie d'awalé : Awa abandonne, Marc la gagne.
        $this->proposer('awale', $this->bamba);
        $partie = DefiJeu::query()->where('jeu', 'awale')->where('statut', DefiJeu::PROPOSE)->sole();
        $this->eleve($this->bamba);
        $this->post(route('portail.jeux.defi.accepter', ['defi' => $partie->id]));
        $this->post(route('portail.jeux.defi.abandonner', ['defi' => $partie->id]))->assertSessionHas('succes', 'Partie abandonnée.');
        $this->assertSame(DefiJeu::PREMIER, $partie->fresh()->resultat);
        $this->assertSame('Awa BAMBA a abandonné : vous gagnez', DefisJeux::issue($partie->fresh(), $this->adou));
        $this->assertSame('Vous avez abandonné : Marc ADOU gagne', DefisJeux::issue($partie->fresh(), $this->bamba));

        // Sans réponse en 7 jours, le défi expire ; sans coup en 14 jours, la partie s'arrête.
        $this->eleve($this->adou);
        $this->proposer('dames', $this->bamba);
        $this->proposer('echecs', $this->bamba);
        $dames = DefiJeu::query()->where('jeu', 'dames')->sole();
        $echecs2 = DefiJeu::query()->where('jeu', 'echecs')->where('statut', DefiJeu::PROPOSE)->sole();
        $defis->accepter($this->bamba, $echecs2->id);
        $this->travelTo(now()->addDays(8));
        $defis->mesDefis($this->adou);
        $this->assertSame([DefiJeu::EXPIRE, DefiJeu::EN_COURS], [$dames->fresh()->statut, $echecs2->fresh()->statut]);
        $this->assertSame('Défi expiré : pas de réponse en 7 jours', DefisJeux::issue($dames->fresh(), $this->adou));
        $this->travelTo(now()->addDays(7));
        $this->assertNull($defis->trouver($this->kone, $echecs2->id));
        $this->assertSame(DefiJeu::EXPIRE, $defis->trouver($this->bamba, $echecs2->id)?->statut);
        $this->assertSame('Partie arrêtée : aucun coup en 14 jours', DefisJeux::issue($echecs2->fresh(), $this->bamba));
        $this->assertSame(0, $defis->aTraiter($this->bamba));

        // Dix défis ouverts au plus.
        foreach (range(1, DefisJeux::OUVERTS_MAX) as $n) {
            DefiJeu::query()->create(['entite_id' => $this->entite->id, 'jeu' => 'essai-'.$n, 'inscription_id' => $this->adou->id, 'adversaire_inscription_id' => $this->kone->id,
                'statut' => DefiJeu::PROPOSE, 'propose_le' => now()]);
        }
        $this->expectExceptionMessage('Vous avez déjà 10 défis ouverts : terminez ou annulez-en un avant d’en proposer un autre.');
        $defis->proposer($this->adou, 'dames', $this->bamba->id);
    }

    public function test_ni_les_parents_ni_un_jeu_ferme(): void
    {
        $this->eleve($this->adou);
        $this->proposer('dames', $this->bamba);
        $defi = DefiJeu::query()->sole();

        // La direction retire les dames : le défi n'est plus visible, plus jouable.
        app(JeuxEducatifs::class)->modifierChoix($this->entite->id, ['dames' => false]);
        $this->get(route('portail.jeux'))->assertOk()->assertDontSee('Dames ·');
        $this->get(route('portail.jeux.defi', ['defi' => $defi->id]))->assertNotFound();
        $this->proposer('dames', $this->bamba)->assertNotFound();
        $this->assertSame(0, app(DefisJeux::class)->aTraiter($this->bamba));
        // Le calcul mental ne se joue pas entre camarades.
        $this->proposer('calcul-mental', $this->bamba)->assertSessionHas('erreur', 'Ce jeu ne se joue pas entre camarades dans votre établissement.');

        // Un compte parent n'a aucune page de jeu, aucun défi.
        $responsabilite = Responsabilite::query()->where('eleve_id', $this->adou->eleve_id)->firstOrFail();
        $parent = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $parent->forceFill(['doit_changer_mdp' => false])->save();
        $this->connecter($parent->fresh(), $this->entite);
        $this->get(route('portail.jeux.defi', ['defi' => $defi->id]))->assertNotFound();
        $this->post(route('portail.jeux.defis.proposer'), ['jeu' => 'awale', 'adversaire' => $this->bamba->id])->assertNotFound();
    }
}
