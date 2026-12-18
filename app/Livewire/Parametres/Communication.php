<?php

namespace App\Livewire\Parametres;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\DiagnosticEmail;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Communication\Sms\CompteurSms;
use App\Domaine\Communication\Sms\PasserelleSms;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Communication')]
class Communication extends Component
{
    public string $numeroTest = '';

    public string $adresseTest = '';

    /** @var array{ok: bool, message: string}|null résultat de la vérification du serveur d'envoi */
    public ?array $verification = null;

    /** Canal des messages aux familles : « email », ou « sms » si la passerelle est réactivée (D18). */
    public string $canal = MessagesFamilles::EMAIL;

    public ?string $modeleEdite = null;

    public string $contenu = '';

    /** Plafond mensuel de SMS de l'établissement ; vide ou 0 : sans plafond. */
    public string $plafond = '';

    public function mount(Parametres $parametres, EntiteCourante $entiteCourante): void
    {
        $this->canal = app(MessagesFamilles::class)->canal($entiteCourante->principale());
        $valeur = $parametres->entier('communication.plafond_sms_mensuel', $entiteCourante->principale());
        $this->plafond = $valeur > 0 ? (string) $valeur : '';
    }

    public function enregistrerCanal(Parametres $parametres, EntiteCourante $entiteCourante): void
    {
        $this->authorize('communication.parametrer');
        $this->resetErrorBag();
        if (! MessagesFamilles::smsActifs() || ! in_array($this->canal, [MessagesFamilles::EMAIL, MessagesFamilles::SMS], true)) {
            $this->addError('canal', 'Choisissez l’e-mail ou le SMS.');

            return;
        }
        $parametres->definir('communication.canal_familles', $this->canal, $entiteCourante->pourSaisie());
        $this->dispatch('notifier', message: $this->canal === MessagesFamilles::SMS ? 'Les messages aux familles partiront désormais par SMS.' : 'Les messages aux familles partiront désormais par e-mail.');
    }

    /** Phase 2, module 8 : connexion et authentification auprès du serveur SMTP, sans rien envoyer. */
    public function verifierServeur(DiagnosticEmail $diagnostic): void
    {
        $this->authorize('communication.tester');
        $this->verification = $diagnostic->verifier();
    }

    public function envoyerTestEmail(Messagerie $messagerie, ModelesMessages $modeles, MessagesFamilles $familles, EntiteCourante $entiteCourante): void
    {
        $this->authorize('communication.tester');
        $this->resetErrorBag();
        $entiteId = $entiteCourante->principale();
        $entite = Entite::query()->find($entiteId);
        $variables = ['etablissement' => $entite?->sigle ?: $entite?->nom];

        try {
            $message = $messagerie->email(trim($this->adresseTest), $familles->sujet('test', $variables), $modeles->rendre('test', $variables, $entiteId), null, $entiteId);
        } catch (RegleMetierException $erreur) {
            $this->addError('adresseTest', $erreur->getMessage());

            return;
        }

        // Envoi direct : le résultat est déjà connu (sauf si l'envoi direct est désactivé).
        $message->refresh();
        $this->adresseTest = '';
        match (true) {
            $message->statut === MessageSortant::ENVOYE => $this->dispatch('notifier', message: 'E-mail de test envoyé à '.$message->destinataire.'. S’il n’arrive pas, regardez aussi dans les courriers indésirables.'),
            $message->derniere_erreur !== null => $this->dispatch('notifier', ton: 'erreur', message: 'Le serveur d’e-mails n’a pas accepté l’envoi : '.mb_strimwidth($message->derniere_erreur, 0, 160, '…').' L’application réessaiera d’elle-même dans quelques minutes.'),
            default => $this->dispatch('notifier', message: 'E-mail de test en cours d’envoi. Son état apparaît dans le journal ci-dessous.'),
        };
    }

    public function enregistrerPlafond(Parametres $parametres, EntiteCourante $entiteCourante): void
    {
        $this->authorize('communication.parametrer');
        $this->resetErrorBag();
        if (! MessagesFamilles::smsActifs()) {
            return;
        }
        $valeur = trim($this->plafond);
        if ($valeur !== '' && (! ctype_digit($valeur) || (int) $valeur > 1000000)) {
            $this->addError('plafond', 'Indiquez un nombre de SMS, ou laissez vide pour ne pas plafonner.');

            return;
        }
        $parametres->definir('communication.plafond_sms_mensuel', (int) $valeur, $entiteCourante->pourSaisie());
        $this->dispatch('notifier', message: (int) $valeur > 0 ? 'Plafond enregistré : '.$valeur.' SMS par mois.' : 'Les SMS ne sont plus plafonnés.');
    }

    public function envoyerTest(Messagerie $messagerie, ModelesMessages $modeles, EntiteCourante $entiteCourante): void
    {
        $this->authorize('communication.tester');
        if (! MessagesFamilles::smsActifs()) {
            $this->addError('numeroTest', 'L’envoi de SMS est désactivé : les messages partent par e-mail.');

            return;
        }
        $entiteId = $entiteCourante->principale();
        $entite = Entite::query()->find($entiteId);

        try {
            $messagerie->sms($this->numeroTest, $modeles->rendre('test', ['etablissement' => $entite?->sigle ?: $entite?->nom], $entiteId), null, $entiteId);
        } catch (RegleMetierException $erreur) {
            $this->addError('numeroTest', $erreur->getMessage());

            return;
        }

        $this->numeroTest = '';
        $this->dispatch('notifier', message: 'SMS de test en cours d’envoi. Son état apparaît dans le journal ci-dessous.');
    }

    public function editer(string $cle, ModelesMessages $modeles, EntiteCourante $entiteCourante): void
    {
        $this->authorize('communication.modifier');
        $this->resetErrorBag();
        $this->modeleEdite = $cle;
        $this->contenu = $modeles->texte($cle, $entiteCourante->principale());
    }

    public function enregistrer(ModelesMessages $modeles, EntiteCourante $entiteCourante): void
    {
        $this->authorize('communication.modifier');

        try {
            $modeles->personnaliser((string) $this->modeleEdite, $this->contenu, $entiteCourante->principale());
        } catch (RegleMetierException $erreur) {
            $this->addError('contenu', $erreur->getMessage());

            return;
        }

        $this->modeleEdite = null;
        $this->dispatch('notifier', message: 'Modèle enregistré.');
    }

    public function retablir(ModelesMessages $modeles, EntiteCourante $entiteCourante): void
    {
        $this->authorize('communication.modifier');
        $modeles->retablir((string) $this->modeleEdite, $entiteCourante->principale());
        $this->modeleEdite = null;
        $this->dispatch('notifier', message: 'Texte d’origine rétabli.');
    }

    public function fermerPanneau(): void
    {
        $this->modeleEdite = null;
    }

    public function render(ModelesMessages $modeles, PasserelleSms $passerelle, CompteurSms $compteur, EntiteCourante $entiteCourante, Messagerie $messagerie, DiagnosticEmail $diagnostic)
    {
        $definitions = config('talensys.messages');
        $textes = collect($definitions)->map(fn (array $definition, string $cle) => $modeles->texte($cle, $entiteCourante->principale()));
        $simplifier = (bool) config('talensys.general.sms.simplifier');

        return view('livewire.parametres.communication', [
            'passerelle' => $passerelle->description(),
            'pilote' => config('talensys.general.sms.pilote'),
            'mailer' => config('mail.default'),
            'expediteur' => config('mail.from.address'),
            'smsActifs' => MessagesFamilles::smsActifs(),
            'smsDuMois' => $messagerie->smsDuMois($entiteCourante->principale()),
            'emailsDuMois' => $messagerie->emailsDuMois($entiteCourante->principale()),
            'serveur' => config('mail.mailers.'.config('mail.default').'.host'),
            'reglages' => $diagnostic->reglages(),
            'file' => $diagnostic->file(),
            'definitions' => $definitions,
            'textes' => $textes,
            'messages' => MessageSortant::query()->where('canal', '!=', MessageSortant::CANAL_COURRIER)->latest('id')->limit(30)->get(),
            'compte' => $this->modeleEdite ? $compteur->compter($simplifier ? $compteur->simplifier($this->contenu) : $this->contenu) : null,
            'canalEdite' => $this->modeleEdite ? $definitions[$this->modeleEdite]['canal'] : null,
            // RG-POR-03 : aperçu avec les champs remplis pendant la saisie.
            'apercu' => $this->modeleEdite ? $modeles->apercu($this->modeleEdite, $this->contenu,
                (string) (Entite::query()->whereKey($entiteCourante->principale())->value('nom') ?? config('app.name'))) : null,
        ]);
    }
}
