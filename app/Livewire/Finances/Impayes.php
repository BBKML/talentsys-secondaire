<?php

namespace App\Livewire\Finances;

use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Communication\Sms\CompteurSms;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Modeles\Relance;
use App\Domaine\Finances\Services\Impayes as ServiceImpayes;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Impayés')]
class Impayes extends Component
{
    public string $classeId = '';

    public string $anciennete = 'toutes';

    /** sms ou email (les lettres se téléchargent en PDF). */
    public string $canal = 'sms';

    /** @var list<int|string> */
    public array $inscriptionsSelectionnees = [];

    /** @var array<int, array{canal: string, destinataire: string, nom: string, montant: int, date_limite: string, message: string}> */
    #[Locked]
    public array $previsualisation = [];

    public function mount(): void
    {
        $this->authorize('impayes.voir');
    }

    public function updatedAnciennete(): void
    {
        if (! \in_array($this->anciennete, ['toutes', '0-30', '31-60', 'plus-60'], true)) {
            $this->anciennete = 'toutes';
            $this->addError('anciennete', 'Choisissez une ancienneté proposée dans la liste.');

            return;
        }

        $this->resetErrorBag('anciennete');
    }

    public function previsualiser(
        ServiceImpayes $impayes,
        ModelesMessages $modeles,
        CompteurSms $compteur,
        EntiteCourante $entite,
    ): void {
        $this->authorize('impayes.relancer');
        if ($this->inscriptionsSelectionnees === []) {
            $this->addError('selection', 'Cochez au moins un élève à relancer.');

            return;
        }
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            $this->addError('selection', 'Aucune année scolaire active. Activez une année dans Paramètres avant de préparer une relance.');

            return;
        }

        $previews = [];
        try {
            foreach (array_unique($this->inscriptionsSelectionnees) as $id) {
                $inscription = Inscription::query()
                    ->actives()
                    ->where('annee_scolaire_id', $annee->id)
                    ->with('eleve')
                    ->findOrFail((int) $id);
                if ($this->canal === 'email') {
                    $message = $impayes->preparerEmail($inscription, $this->auteur(), $modeles, $entite);
                    $destinataire = $message['adresse'];
                } else {
                    $message = $impayes->preparerSMS($inscription, $this->auteur(), $modeles, $compteur, $entite);
                    $destinataire = Telephone::formater($message['numero']);
                }
                $previews[(int) $id] = [
                    'canal' => $this->canal === 'email' ? 'email' : 'sms',
                    'destinataire' => $destinataire,
                    'nom' => $inscription->eleve->nomComplet(),
                    'montant' => $message['montant'],
                    'date_limite' => $message['date_limite']->format('d/m/Y'),
                    'message' => $message['message'],
                ];
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('selection', $erreur->getMessage());

            return;
        }

        $this->previsualisation = $previews;
        $this->resetErrorBag('selection');
    }

    public function envoyer(
        ServiceImpayes $impayes,
        ModelesMessages $modeles,
        CompteurSms $compteur,
        Messagerie $messagerie,
        EntiteCourante $entite,
    ): void {
        $this->authorize('impayes.relancer');
        if ($this->previsualisation === []) {
            $this->addError('envoi', 'Préparez un aperçu avant de confirmer l’envoi.');

            return;
        }

        $erreurs = [];
        $apercusRestants = [];
        $envoyees = 0;
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            $this->addError('envoi', 'Aucune année scolaire active. Activez une année dans Paramètres avant d’envoyer une relance.');

            return;
        }
        foreach ($this->previsualisation as $id => $apercu) {
            $inscription = Inscription::query()
                ->actives()
                ->where('annee_scolaire_id', $annee->id)
                ->find((int) $id);
            if ($inscription === null) {
                $erreurs[] = $apercu['nom'].': l’inscription n’est plus active.';
                $apercusRestants[$id] = $apercu;

                continue;
            }

            try {
                $apercu['canal'] === 'email'
                    ? $impayes->envoyerEmail($inscription, $this->auteur(), $apercu['message'], $modeles, $messagerie, $entite)
                    : $impayes->envoyerSMS($inscription, $this->auteur(), $apercu['message'], $modeles, $compteur, $messagerie, $entite);
                $envoyees++;
            } catch (RegleMetierException $erreur) {
                $erreurs[] = $apercu['nom'].': '.$erreur->getMessage();
                $apercusRestants[$id] = $apercu;
            }
        }

        if ($envoyees > 0) {
            $this->dispatch('notifier', message: "$envoyees relance(s) mise(s) dans la file d’envoi.");
        }
        if ($erreurs !== []) {
            $this->addError('envoi', implode(' ', $erreurs));
            $this->previsualisation = $apercusRestants;
        } else {
            $this->previsualisation = [];
            $this->inscriptionsSelectionnees = [];
            $this->resetErrorBag('envoi');
        }
    }

    /** FIN-10 : lettres de relance en PDF, une par élève coché, inscrites dans l'historique. */
    public function telechargerLettres(ServiceImpayes $impayes, EntiteCourante $entite)
    {
        $this->authorize('impayes.relancer');
        if ($this->inscriptionsSelectionnees === []) {
            $this->addError('selection', 'Cochez au moins un élève à relancer.');

            return null;
        }

        try {
            $pdf = $impayes->lettres(array_map('intval', $this->inscriptionsSelectionnees), $this->auteur(), $entite);
        } catch (RegleMetierException $erreur) {
            $this->addError('selection', $erreur->getMessage());

            return null;
        }

        $this->inscriptionsSelectionnees = [];
        $this->dispatch('notifier', message: 'Lettres prêtes à imprimer ; les relances sont inscrites dans l’historique.');

        return response()->streamDownload(fn () => print ($pdf), 'relances-'.now()->format('Ymd-His').'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function annulerApercu(): void
    {
        $this->previsualisation = [];
        $this->resetErrorBag('envoi');
        $this->resetErrorBag('selection');
    }

    public function render(ServiceImpayes $impayes)
    {
        $annee = AnneeScolaire::active();

        return view('livewire.finances.impayes', [
            'lignes' => $impayes->liste($this->classeId !== '' ? (int) $this->classeId : null, $this->anciennete),
            'classes' => $annee === null ? collect() : Classe::query()
                ->where('annee_scolaire_id', $annee->id)->orderBy('nom')->get(),
            'relances' => Relance::query()->with(['inscription.eleve', 'auteur', 'messageSortant'])
                ->orderByDesc('cree_le')->limit(20)->get(),
        ]);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }
}
