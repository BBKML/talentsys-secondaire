<?php

namespace Tests\Feature\Socle;

use App\Domaine\Communication\Jobs\EnvoyerMessage;
use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

/**
 * CA-SOC-02 : serveur sans internet. Aucune page ne charge de ressource extérieure (pas de CDN), et
 * les e-mails abandonnés pendant la coupure repartent d'eux-mêmes au retour de la connexion.
 */
class HorsConnexionTest extends FeatureTestCase
{
    public function test_aucune_vue_ni_ressource_compilee_ne_charge_un_fichier_depuis_internet(): void
    {
        $fichiers = collect(File::allFiles(resource_path('views')))->merge(File::allFiles(resource_path('css')))->merge(File::allFiles(resource_path('js')));
        $externes = [];
        foreach ($fichiers as $fichier) {
            // <script src>, <link href> d'une feuille ou d'une police, @import et url() vers un autre serveur.
            if (preg_match_all('/(?:<script[^>]+src|<link[^>]+href|@import|url\()\s*=?\s*["\']?(https?:)?\/\/[^"\')\s]+/i', $fichier->getContents(), $trouves)) {
                $externes[] = $fichier->getRelativePathname().' : '.implode(', ', $trouves[0]);
            }
        }

        $this->assertSame([], $externes, 'Ces ressources ne se chargeraient pas sans internet.');
        $this->get(route('connexion'))->assertOk()->assertDontSee('fonts.googleapis.com')->assertDontSee('cdn.');
    }

    public function test_les_emails_abandonnes_pendant_la_coupure_repartent_au_retour_de_la_connexion(): void
    {
        Queue::fake();
        $messagerie = app(Messagerie::class);
        $recent = $messagerie->email('parent@example.test', 'Absence', 'Votre enfant était absent.');
        $ancien = $messagerie->email('vieux@example.test', 'Ancien', 'Message ancien.');
        $envoye = $messagerie->email('ok@example.test', 'Envoyé', 'Déjà parti.');
        $recent->update(['statut' => MessageSortant::ABANDONNE]);
        $ancien->update(['statut' => MessageSortant::ABANDONNE]);
        $ancien->forceFill(['created_at' => now()->subHours(73)])->save();
        $envoye->update(['statut' => MessageSortant::ENVOYE]);
        Queue::fake();

        $this->artisan('talensys:relancer-emails')->expectsOutputToContain('1 e-mail(s) remis dans la file.')->assertSuccessful();

        Queue::assertPushed(EnvoyerMessage::class, 1);
        $statuts = app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->orderBy('id')->pluck('statut')->all());
        $this->assertSame([MessageSortant::EN_ATTENTE, MessageSortant::ABANDONNE, MessageSortant::ENVOYE], $statuts,
            'Au-delà de 72 heures, l’adresse est sans doute fausse : le message reste abandonné.');
    }
}
