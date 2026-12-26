<?php

namespace App\Livewire\Eleves;

use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\LienParente;
use App\Domaine\Eleves\Enums\Regime;
use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Modeles\DepotPiece;
use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\ParcoursAnterieur;
use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Services\Bourses as BoursesEleve;
use App\Domaine\Eleves\Services\DocumentsEleves;
use App\Domaine\Eleves\Services\Eleves;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Eleves\Services\Parcours;
use App\Domaine\Eleves\Services\PiecesEnLigne;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Eleves\Services\RolesClasse;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Gestion\Services\Prets;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesInscription;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\VieEtablissement\Services\ClubsEtActivites;
use App\Domaine\VieScolaire\Enums\StatutSanction;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\Sanction;
use App\Livewire\Concerns\EnvoieParWhatsApp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Fiche élève (ELV-01) : en-tête, scolarité, finances, responsables, documents
 * et historique. Assiduité et notes arrivent avec leurs lots.
 */
class FicheEleve extends Component
{
    use EnvoieParWhatsApp;

    #[Locked]
    public int $eleveId;

    /** @var array{nom: string, code: string, identifiant: string, echec: bool}|null code provisoire à remettre quand aucun message n'est parti */
    public ?array $codePortail = null;

    #[Url(except: 'scolarite')]
    public string $section = 'scolarite';

    /** identite, responsable, nouveau_responsable, inscription, photo, matricule, refus_piece */
    public ?string $panneau = null;

    /** @var array<string, mixed> */
    public array $identite = [];

    #[Locked]
    public ?int $responsabiliteId = null;

    /** @var array<string, mixed> */
    public array $tuteur = [];

    /** @var array<string, mixed> */
    public array $lien = [];

    /** @var array<string, mixed> */
    public array $correction = [];

    public string $nouveauMatricule = '';

    /** @var array<string, mixed> changement de classe, départ ou réintégration */
    public array $mouvement = [];

    /** @var array<string, mixed> année d'avant l'arrivée (ELV-14) */
    public array $anterieur = [];

    #[Locked]
    public ?int $anterieurId = null;

    /** Document tout juste délivré, mis en avant pour être ouvert et imprimé. */
    #[Locked]
    public ?int $documentDelivre = null;

    #[Locked]
    public ?int $documentAAnnuler = null;

    public string $motifAnnulation = '';

    public string $motifMatricule = '';

    /** Pièce envoyée depuis le portail, à refuser avec un motif lu par la famille. */
    #[Locked]
    public ?int $depotARefuser = null;

    public string $motifRefusPiece = '';

    public function mount(int $eleve): void
    {
        // Introuvable si l'élève n'a jamais été inscrit dans l'entité active (CA-SOC-04).
        $this->eleveId = Eleve::query()->visibles()->findOrFail($eleve)->id;
        $this->exigerAccesSection($this->section);
    }

    public function updatedSection(string $section): void
    {
        $this->exigerAccesSection($section);
    }

    public function editerIdentite(): void
    {
        $this->authorize('eleves.modifier');
        $eleve = $this->eleve();
        $this->ouvrir('identite');
        $this->identite = [
            'nom' => $eleve->nom, 'prenoms' => $eleve->prenoms, 'sexe' => $eleve->sexe,
            'date_naissance' => $eleve->date_naissance->toDateString(), 'lieu_naissance' => (string) $eleve->lieu_naissance,
            'nationalite' => $eleve->nationalite, 'matricule_national' => (string) $eleve->matricule_national,
            'quartier' => (string) $eleve->quartier, 'contact_urgence' => (string) $eleve->contact_urgence,
            'droit_image' => $eleve->droit_image,
        ];
        if ($this->peutVoirSante()) {
            $this->identite['sante'] = (string) $eleve->sante;
        }
    }

    public function enregistrerIdentite(Eleves $eleves): void
    {
        $this->authorize('eleves.modifier');
        $donnees = $this->identite;
        if (! $this->peutVoirSante()) {
            unset($donnees['sante']);
        }

        $this->executer(fn () => $eleves->modifier($this->eleve(), $donnees), 'Identité modifiée.');
    }

    public function enregistrerPhoto(string $image, Eleves $eleves): void
    {
        $this->authorize('eleves.modifier');

        if (! preg_match('#^data:image/(jpeg|png|webp);base64,(.+)$#', $image, $m)) {
            $this->addError('fiche', 'Format de photo non reconnu.');

            return;
        }

        $this->executer(fn () => $eleves->enregistrerPhoto($this->eleve(), (string) base64_decode($m[2], true)), 'Photo enregistrée.');
    }

    public function ajouterResponsable(): void
    {
        $this->authorize('eleves.modifier');
        $this->ouvrir('nouveau_responsable');
        $this->tuteur = ['telephone' => '', 'nom' => '', 'prenoms' => '', 'civilite' => '', 'choix_numero' => '', 'tuteur_existant' => '', 'choix_manuel' => false];
        $this->lien = ['lien' => '', 'contact_prioritaire' => false, 'responsable_financier' => false, 'recoit_emails' => true];
    }

    /**
     * Ajoute le responsable, puis lui ouvre le portail tout de suite (25/12/2026), comme à
     * l'inscription : lien d'activation par e-mail ; sans adresse, code affiché ici.
     */
    public function enregistrerNouveauResponsable(Responsables $responsables, AccesPortail $acces, AccesInscription $automatique): void
    {
        $this->authorize('eleves.modifier');
        try {
            $responsabilite = $responsables->rattacher($this->eleve(), $this->tuteur, $this->lien);
        } catch (RegleMetierException $erreur) {
            $this->addError('fiche', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();

        $message = 'Responsable ajouté.';
        if (Auth::user()?->can('portail.ouvrir') && $this->inscriptionCourante()?->etat === EtatInscription::Active) {
            $message .= ' '.($automatique->refusAutomatique($responsabilite) ?? $this->ouvrirAcces($responsabilite, $acces));
        }
        $this->dispatch('notifier', message: $message);
    }

    /** S2-11 : même logique que l'inscription pour le choix « même personne / autre parent ». */
    public function updatedTuteur(mixed $valeur, string $cle): void
    {
        if ($this->panneau !== 'nouveau_responsable') {
            return;
        }
        if (in_array($cle, ['choix_numero', 'tuteur_existant'], true)) {
            $this->tuteur['choix_manuel'] = true;

            return;
        }
        if (! in_array($cle, ['telephone', 'nom', 'prenoms'], true) || ($this->tuteur['choix_manuel'] ?? false)) {
            return;
        }
        $responsables = app(Responsables::class);
        $defaut = $responsables->choixParDefaut($responsables->connus($this->tuteur['telephone'] ?? ''), $this->tuteur['nom'] ?? '', $this->tuteur['prenoms'] ?? '');
        $this->tuteur['choix_numero'] = (string) $defaut['choix'];
        $this->tuteur['tuteur_existant'] = (string) $defaut['tuteur_id'];
    }

    /** S2-11 : nom affiché du compte du portail (compte partagé par un numéro). */
    public string $nomCompte = '';

    #[Locked]
    public ?int $compteRenomme = null;

    public function ouvrirRenommer(int $id, AccesPortail $acces): void
    {
        $this->authorize('portail.ouvrir');
        $compte = $acces->compteDuNumero((int) $this->responsabilite($id)->tuteur_id) ?? abort(404);
        $this->ouvrir('renommer');
        $this->compteRenomme = $compte->id;
        $this->nomCompte = $compte->nom_famille_personnalise ? (string) $compte->nom_famille : '';
    }

    public function renommerCompte(AccesPortail $acces): void
    {
        $this->authorize('portail.ouvrir');
        // Audit de sécurité S-01 : seulement le compte d'un responsable de cet élève.
        $compte = $this->eleve()->responsabilites()->get()
            ->map(fn (Responsabilite $r) => $acces->compteDuNumero((int) $r->tuteur_id))
            ->first(fn (?User $c) => $c !== null && $c->id === $this->compteRenomme) ?? abort(404);
        $this->executer(fn () => $acces->renommer($compte, $this->nomCompte, $this->auteur()), 'Nom du compte enregistré.');
    }

    public function editerResponsable(int $id): void
    {
        $this->authorize('eleves.modifier');
        $responsabilite = $this->responsabilite($id);
        $fiche = $responsabilite->tuteur;

        $this->ouvrir('responsable');
        $this->responsabiliteId = $responsabilite->id;
        $this->tuteur = [
            'civilite' => (string) $fiche->civilite, 'nom' => $fiche->nom, 'prenoms' => $fiche->prenoms,
            'telephone' => Telephone::formater($fiche->telephone), 'telephone_2' => Telephone::formater($fiche->telephone_2),
            'email' => (string) $fiche->email, 'profession' => (string) $fiche->profession, 'adresse' => (string) $fiche->adresse,
        ];
        $this->lien = [
            'lien' => $responsabilite->lien->value, 'contact_prioritaire' => $responsabilite->contact_prioritaire,
            'responsable_financier' => $responsabilite->responsable_financier, 'recoit_emails' => $responsabilite->recoit_emails,
        ];
    }

    public function enregistrerResponsable(Responsables $responsables): void
    {
        $this->authorize('eleves.modifier');
        $responsabilite = $this->responsabilite((int) $this->responsabiliteId);

        $this->executer(function () use ($responsables, $responsabilite) {
            $responsables->modifierTuteur($responsabilite->tuteur, $this->tuteur);
            $responsables->modifierLien($responsabilite, [
                'lien' => (string) $this->lien['lien'],
                'contact_prioritaire' => (bool) $this->lien['contact_prioritaire'],
                'responsable_financier' => (bool) $this->lien['responsable_financier'],
                'recoit_emails' => (bool) $this->lien['recoit_emails'],
            ]);
        }, 'Responsable modifié.');
    }

    /** S2-11 : le secrétariat a confirmé le numéro avec la famille. */
    public function confirmerNumero(int $id, Responsables $responsables): void
    {
        $this->authorize('eleves.modifier');
        $this->executer(fn () => $responsables->marquerNumero($this->responsabilite($id)->tuteur, Responsables::NUMERO_CONFIRME, $this->auteur()), 'Numéro confirmé.');
    }

    public function oublierCodePortail(): void
    {
        $this->codePortail = null;
    }

    /**
     * POR-03 : ouvre l'accès du responsable au portail. Avec une adresse e-mail, un lien
     * d'activation part ; sans adresse (D21), le code provisoire s'affiche ici.
     */
    public function ouvrirPortail(int $id, AccesPortail $acces): void
    {
        $this->authorize('portail.ouvrir');
        $responsabilite = $this->responsabilite($id);
        try {
            $message = $this->ouvrirAcces($responsabilite, $acces, true);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $message);
    }

    /**
     * Ouvre l'accès du responsable et dit ce qui s'est passé. Sans $lever, un refus devient une
     * phrase du message (responsable ajouté quand même).
     */
    private function ouvrirAcces(Responsabilite $responsabilite, AccesPortail $acces, bool $lever = false): string
    {
        try {
            $resultat = $acces->ouvrir($responsabilite, $this->auteur());
        } catch (RegleMetierException $erreur) {
            if ($lever) {
                throw $erreur;
            }

            return 'Le portail ne s’est pas ouvert : '.$erreur->getMessage();
        }
        $responsabilite->loadMissing(['tuteur', 'eleve']);
        if ($resultat['code'] !== null) {
            // Aucun message parti : le code reste affiché pour être remis au parent en main propre.
            $this->codePortail = ['nom' => $responsabilite->tuteur->nomComplet(), 'code' => $resultat['code'], 'identifiant' => $resultat['compte']->identifiantAffiche(), 'echec' => $this->envoiPossible($responsabilite)];
        }

        return match (true) {
            ! $resultat['nouveau'] => 'Accès ouvert : ce responsable utilise déjà son compte, il verra '.$responsabilite->eleve->prenoms.' sur le portail.'
                .($resultat['prevenu'] ? ' Il en est prévenu par e-mail.' : ''),
            $resultat['lien'] => 'Accès ouvert : un lien d’activation part par e-mail à '.$responsabilite->tuteur->email.' ; il est valable 72 heures.',
            $resultat['code'] === null => 'Accès ouvert : le code de connexion part par '.$this->canalFamilles().'.',
            $this->envoiPossible($responsabilite) => 'Accès ouvert. Aucun message n’a pu partir : remettez au parent le code affiché.',
            default => 'Accès ouvert : remettez au parent le code affiché.',
        };
    }

    /** Accès de l'élève lui-même (25/12/2026 : sur sa fiche ; la page « Comptes du portail » n'existe plus). */
    public function ouvrirPortailEleve(AccesEleves $acces): void
    {
        $this->authorize('portail.ouvrir');
        $eleve = $this->eleveVisible();
        try {
            $code = $acces->ouvrir($eleve, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        if ($code === null) {
            $this->dispatch('notifier', message: 'Portail rouvert : '.$eleve->prenoms.' se connecte avec le mot de passe qu’il a choisi.');

            return;
        }
        $this->afficherCodeEleve($eleve, $code);
        $this->dispatch('notifier', message: 'Portail ouvert : remettez à '.$eleve->prenoms.' le code affiché.');
    }

    /** Mot de passe oublié ou code perdu : un nouveau code remplace l'ancien. */
    public function nouveauCodeEleve(AccesEleves $acces): void
    {
        $this->authorize('portail.ouvrir');
        $eleve = $this->eleveVisible();
        try {
            $code = $acces->nouveauCode($eleve, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->afficherCodeEleve($eleve, $code);
        $this->dispatch('notifier', message: 'Nouveau code : remettez-le à '.$eleve->prenoms.'. L’ancien ne fonctionne plus.');
    }

    public function fermerPortailEleve(AccesEleves $acces): void
    {
        $this->authorize('portail.ouvrir');
        $eleve = $this->eleveVisible();
        try {
            $acces->fermer($eleve, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Portail fermé pour '.$eleve->prenoms.' : son compte est gardé et pourra être rouvert.');
    }

    private function afficherCodeEleve(Eleve $eleve, string $code): void
    {
        $this->codePortail = ['nom' => $eleve->prenoms.' '.$eleve->nom, 'code' => $code, 'identifiant' => 'matricule '.$eleve->matricule, 'echec' => false];
    }

    private function eleveVisible(): Eleve
    {
        return Eleve::query()->visibles()->findOrFail($this->eleveId);
    }

    public function renvoyerCodePortail(int $id, AccesPortail $acces): void
    {
        $this->authorize('portail.ouvrir');
        $responsabilite = $this->responsabilite($id);
        try {
            $resultat = $acces->renvoyerCode($responsabilite, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        if ($resultat['code'] !== null) {
            $compte = $acces->compte($responsabilite->tuteur);
            $this->codePortail = ['nom' => $responsabilite->tuteur->nomComplet(), 'code' => $resultat['code'], 'identifiant' => (string) $compte?->identifiantAffiche(), 'echec' => $this->envoiPossible($responsabilite)];
        }
        $this->dispatch('notifier', message: match (true) {
            $resultat['lien'] => 'Nouveau lien d’activation envoyé par e-mail ; l’ancien ne fonctionne plus.',
            $resultat['code'] === null => 'Nouveau code envoyé par '.$this->canalFamilles().' ; l’ancien ne fonctionne plus.',
            $this->envoiPossible($responsabilite) => 'Aucun message n’a pu partir : remettez au parent le nouveau code affiché.',
            default => 'Nouveau code : remettez-le au parent. L’ancien ne fonctionne plus.',
        });
    }

    /** Le parent a une adresse où écrire : sans elle, remettre le code en main propre est la règle, pas une panne (D-19). */
    private function envoiPossible(Responsabilite $responsabilite): bool
    {
        $familles = app(MessagesFamilles::class);

        return $familles->adresse($responsabilite->tuteur, $familles->canal(app(EntiteCourante::class)->principale())) !== null;
    }

    private function canalFamilles(): string
    {
        return app(MessagesFamilles::class)->libelleCanal(app(EntiteCourante::class)->principale());
    }

    public function fermerPortail(int $id, AccesPortail $acces): void
    {
        $this->authorize('portail.ouvrir');
        $acces->fermer($this->responsabilite($id), $this->auteur());
        $this->dispatch('notifier', message: 'Accès au portail fermé pour cet élève.');
    }

    public function retirerResponsable(Responsables $responsables): void
    {
        $this->authorize('eleves.modifier');
        $this->executer(fn () => $responsables->retirer($this->responsabilite((int) $this->responsabiliteId)), 'Responsable retiré de la fiche.');
    }

    public function corrigerInscription(): void
    {
        $this->authorize('inscriptions.modifier');
        $inscription = $this->inscriptionCourante() ?? abort(404);
        $this->ouvrir('inscription');
        $this->correction = [
            'statut_affectation' => $inscription->statut_affectation->value,
            'regime' => $inscription->regime->value,
            'redoublant' => $inscription->redoublant,
            'ref_decision_affectation' => (string) $inscription->ref_decision_affectation,
            'options' => $inscription->options()->get()->mapWithKeys(fn ($o) => ['g_'.Str::slug($o->groupe_exclusif ?? 'Options', '_') => (string) $o->id])->all(),
        ];
    }

    public function enregistrerCorrection(Inscriptions $inscriptions): void
    {
        $this->authorize('inscriptions.modifier');
        $donnees = $this->correction;
        $donnees['options'] = array_values(array_filter((array) ($donnees['options'] ?? [])));

        $this->executer(fn () => $inscriptions->corriger($this->inscriptionCourante() ?? abort(404), $donnees, $this->auteur()), 'Inscription corrigée.');
    }

    /** ELV-05 : une pièce cochée est reçue aujourd'hui, par le compte connecté. */
    public function marquerPiece(int $pieceId, bool $recue, Inscriptions $inscriptions): void
    {
        $this->authorize('inscriptions.modifier');
        $inscription = $this->inscriptionCourante() ?? abort(404);

        try {
            $inscription->anneeScolaire->exigerModifiable();
            $inscriptions->marquerPiece($inscription, PieceRequise::query()->findOrFail($pieceId), $recue, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('fiche', $erreur->getMessage());
        }
    }

    /** Pièce envoyée depuis le portail : acceptée, elle est reçue aujourd'hui avec son fichier. */
    public function accepterPiece(int $depotId, PiecesEnLigne $pieces): void
    {
        $this->authorize('inscriptions.modifier');

        try {
            $pieces->accepter($this->depot($depotId), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('fiche', $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Pièce acceptée : elle compte comme reçue.');
    }

    public function ouvrirRefusPiece(int $depotId): void
    {
        $this->authorize('inscriptions.modifier');
        $this->depotARefuser = $this->depot($depotId)->id;
        $this->motifRefusPiece = '';
        $this->ouvrir('refus_piece');
    }

    public function refuserPiece(PiecesEnLigne $pieces): void
    {
        $this->authorize('inscriptions.modifier');
        $this->resetErrorBag();

        try {
            $pieces->refuser($this->depot((int) $this->depotARefuser), $this->motifRefusPiece, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('motifRefusPiece', $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Pièce refusée : la famille lit votre motif sur son portail.');
        $this->fermerPanneau();
    }

    /** P-SEC-5 : changer de classe, dans le même niveau et la même série. */
    public function ouvrirChangement(): void
    {
        $this->authorize('inscriptions.modifier');
        $this->ouvrir('changement');
        $this->mouvement = ['classe' => null, 'date' => CarbonImmutable::today()->toDateString(), 'motif' => ''];
    }

    public function changerDeClasse(Mouvements $mouvements): void
    {
        $this->authorize('inscriptions.modifier');
        $inscription = $this->inscriptionCourante() ?? abort(404);

        try {
            $destination = Classe::query()->find($this->mouvement['classe'] ?? 0) ?? throw new RegleMetierException('Choisissez la nouvelle classe.');
            $avertissements = $mouvements->changerDeClasse($inscription, $destination, $this->date($this->mouvement['date'] ?? ''), $this->mouvement['motif'] ?? null, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('fiche', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: trim('Changement de classe enregistré. '.implode(' ', $avertissements)), ton: $avertissements ? 'attention' : 'succes');
        $this->fermerPanneau();
    }

    /** ELV-13 : changement de série dans le même niveau, soumis au directeur. */
    public function ouvrirChangementSerie(): void
    {
        $this->authorize('inscriptions.changer_serie');
        $this->ouvrir('serie');
        $this->mouvement = ['classe' => null, 'date' => CarbonImmutable::today()->toDateString(), 'motif' => ''];
    }

    public function demanderChangementSerie(Mouvements $mouvements): void
    {
        $this->authorize('inscriptions.changer_serie');
        $inscription = $this->inscriptionCourante() ?? abort(404);

        try {
            $destination = Classe::query()->find($this->mouvement['classe'] ?? 0) ?? throw new RegleMetierException('Choisissez la classe de la nouvelle série.');
            $mouvements->demanderChangementSerie($inscription, $destination, $this->date($this->mouvement['date'] ?? ''), (string) ($this->mouvement['motif'] ?? ''), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('fiche', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Changement de série demandé : il s’appliquera quand le directeur l’aura validé.');
        $this->fermerPanneau();
    }

    /** ELV-14 : année d'avant l'arrivée, d'après le dossier de l'élève. */
    public function ouvrirAnterieur(?int $id = null): void
    {
        $this->authorize('eleves.modifier');
        $ligne = $id === null ? null : ParcoursAnterieur::query()->where('eleve_id', $this->eleve()->id)->findOrFail($id);
        $this->ouvrir('anterieur');
        $this->anterieurId = $ligne?->id;
        $this->anterieur = [
            'annee' => $ligne->annee_libelle ?? '', 'etablissement' => $ligne->etablissement ?? '', 'classe' => $ligne->classe_libelle ?? '',
            'serie' => $ligne->serie_libelle ?? '', 'moyenne' => $ligne?->moyenne_annuelle === null ? '' : str_replace('.', ',', $ligne->moyenne_annuelle),
            'rang' => (string) ($ligne->rang ?? ''), 'decision' => $ligne->decision ?? '', 'examen' => $ligne->examen ?? '', 'resultat_examen' => $ligne->resultat_examen ?? '',
        ];
    }

    public function enregistrerAnterieur(Parcours $parcours): void
    {
        $this->authorize('eleves.modifier');
        $eleve = Eleve::query()->visibles()->findOrFail($this->eleveId);
        $ligne = $this->anterieurId === null ? null : ParcoursAnterieur::query()->where('eleve_id', $eleve->id)->findOrFail($this->anterieurId);

        try {
            $parcours->enregistrer($eleve, $this->anterieur, $this->auteur(), $ligne);
        } catch (RegleMetierException $erreur) {
            $this->addError('fiche', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Parcours complété.');
        $this->fermerPanneau();
    }

    public function retirerAnterieur(Parcours $parcours): void
    {
        $this->authorize('eleves.modifier');
        $parcours->retirer(ParcoursAnterieur::query()->where('eleve_id', $this->eleve()->id)->findOrFail($this->anterieurId), $this->auteur());
        $this->dispatch('notifier', message: 'Année retirée du parcours.');
        $this->fermerPanneau();
    }

    /** P-SEC-6 : transfert, abandon ou radiation ; rien n'est supprimé. */
    public function ouvrirDepart(): void
    {
        $this->authorize('inscriptions.modifier');
        $this->ouvrir('depart');
        $this->mouvement = ['type' => 'transfert', 'date' => CarbonImmutable::today()->toDateString(), 'motif' => '', 'accueil' => ''];
    }

    public function enregistrerDepart(Mouvements $mouvements): void
    {
        $this->authorize('inscriptions.modifier');
        $inscription = $this->inscriptionCourante() ?? abort(404);

        $this->executer(fn () => $mouvements->enregistrerDepart(
            $inscription,
            TypeDepart::tryFrom((string) ($this->mouvement['type'] ?? '')) ?? throw new RegleMetierException('Choisissez le type de départ.'),
            $this->date((string) ($this->mouvement['date'] ?? '')),
            (string) ($this->mouvement['motif'] ?? ''),
            $this->mouvement['accueil'] ?? null,
        ), "Départ enregistré : l'élève ne figure plus dans les listes à partir de cette date.");
    }

    public function ouvrirReintegration(): void
    {
        $this->authorize('inscriptions.modifier');
        $this->ouvrir('reintegration');
        $this->mouvement = ['motif' => ''];
    }

    public function reintegrer(Mouvements $mouvements): void
    {
        $this->authorize('inscriptions.modifier');
        $inscription = $this->inscriptionCourante() ?? abort(404);
        $this->executer(fn () => $mouvements->reintegrer($inscription, (string) ($this->mouvement['motif'] ?? '')), 'Élève réintégré dans sa classe.');
    }

    private function date(string $saisie): CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $saisie)) {
            throw new RegleMetierException('Indiquez la date.');
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $saisie);
    }

    /** ELV-10 : un clic délivre le document, numéroté et inscrit au registre. */
    public function delivrerDocument(string $type, DocumentsEleves $documents): void
    {
        $this->authorize('documents.delivrer');
        $inscription = $this->inscriptionCourante() ?? abort(404);

        try {
            $document = $documents->delivrer($inscription, TypeDocument::from($type), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('fiche', $erreur->getMessage());

            return;
        }

        $this->documentDelivre = $document->id;
        $this->dispatch('notifier', message: $document->type->libelle().' n° '.$document->numero.' délivré.');
    }

    /**
     * 25/12/2026 : la fiche d'inscription avec le coupon de l'élève, tant qu'il ne s'est jamais
     * connecté (code perdu, fiche quittée sans l'imprimer). L'ancien code ne fonctionne plus.
     */
    public function ficheAvecNouveauCode(int $id, AccesEleves $acces, DocumentsEleves $documents)
    {
        $this->authorize('documents.delivrer');
        $this->authorize('portail.ouvrir');
        $fiche = DocumentDelivre::query()->where('eleve_id', $this->eleveId)->where('type', TypeDocument::FicheInscription)->findOrFail($id);
        $inscription = Inscription::query()->where('eleve_id', $this->eleveId)->findOrFail($fiche->inscription_id);
        if ($fiche->estAnnule()) {
            // Vérifié avant de changer le code : sinon l'ancien cesserait de marcher sans qu'un nouveau soit imprimé.
            $this->dispatch('notifier', ton: 'erreur', message: 'Cette fiche est annulée : délivrez une nouvelle fiche d’inscription.');

            return null;
        }

        try {
            $code = $acces->codePourFiche($inscription, $this->auteur());
            $pdf = $documents->ficheRemise($fiche, ['eleve' => $code]);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return null;
        }
        $this->dispatch('notifier', message: 'Nouveau code de '.$inscription->eleve->prenoms.' : il est sur le coupon de la fiche téléchargée. L’ancien code ne fonctionne plus.');

        return response()->streamDownload(fn () => print ($pdf), 'fiche-inscription-'.Str::slug($fiche->numero).'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function demanderAnnulation(int $id): void
    {
        $this->authorize('documents.annuler');
        $this->ouvrir('annulation');
        $this->documentAAnnuler = DocumentDelivre::query()->where('eleve_id', $this->eleveId)->findOrFail($id)->id;
        $this->motifAnnulation = '';
    }

    /**
     * P-SUR-3 : justifier après coup — ouvre la vue du jour sur la justification des absences cochées.
     *
     * @param  list<int>  $ids
     */
    public function ouvrirJustificationAbsences(array $ids): void
    {
        $this->authorize('absences.gerer');
        $this->redirectRoute('vie-scolaire', ['justifier' => implode(',', array_map('intval', $ids))], navigate: true);
    }

    /** RG-EVA-06 : bulletin « Non classé » d'un élève parti pendant la période, édité sur demande. */
    public function bulletinSurDemande(int $periodeId, Bulletins $bulletins): void
    {
        $this->authorize('bulletins.imprimer');
        $inscription = Inscription::query()->where('eleve_id', $this->eleveId)->latest('id')->firstOrFail();
        $periode = Periode::query()->where('annee_scolaire_id', $inscription->annee_scolaire_id)->findOrFail($periodeId);
        $this->executer(fn () => $bulletins->surDemande($inscription, $periode, $this->auteur()), 'Bulletin édité : ouvrez-le dans la liste des bulletins.');
    }

    public function annulerDocument(DocumentsEleves $documents): void
    {
        $this->authorize('documents.annuler');
        $this->executer(fn () => $documents->annuler(DocumentDelivre::query()->where('eleve_id', $this->eleveId)->findOrFail($this->documentAAnnuler), $this->motifAnnulation), 'Document annulé.');
    }

    public function editerMatricule(): void
    {
        $this->authorize('eleves.corriger_matricule');
        $this->ouvrir('matricule');
        $this->nouveauMatricule = $this->eleve()->matricule;
        $this->motifMatricule = '';
    }

    public function enregistrerMatricule(Eleves $eleves): void
    {
        $this->authorize('eleves.corriger_matricule');
        $this->executer(fn () => $eleves->corrigerMatricule($this->eleve(), $this->nouveauMatricule, $this->motifMatricule), 'Matricule corrigé.');
    }

    public function ouvrirPhoto(): void
    {
        $this->authorize('eleves.modifier');
        $this->ouvrir('photo');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->responsabiliteId = null;
        $this->anterieurId = null;
        $this->depotARefuser = null;
    }

    /** Exécute une action du domaine : message de succès, ou erreur affichée dans le panneau. */
    private function executer(callable $action, string $succes): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->addError('fiche', $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: $succes);
        $this->fermerPanneau();
    }

    private function ouvrir(string $panneau): void
    {
        $this->resetErrorBag();
        $this->panneau = $panneau;
    }

    private function eleve(): Eleve
    {
        return Eleve::query()->visibles()->findOrFail($this->eleveId);
    }

    /** Pièce envoyée pour l'inscription affichée, jamais celle d'un autre élève. */
    private function depot(int $id): DepotPiece
    {
        $inscription = $this->inscriptionCourante() ?? abort(404);

        return DepotPiece::query()->where('inscription_id', $inscription->id)->findOrFail($id);
    }

    /** Audit de sécurité S-01 : un lien de l'élève affiché, visible dans l'établissement, jamais celui d'un autre élève. */
    private function responsabilite(int $id): Responsabilite
    {
        return Responsabilite::query()->with('tuteur')->where('eleve_id', $this->eleve()->id)->findOrFail($id);
    }

    /** Inscription de l'année active dans l'entité, à défaut la plus récente. */
    private function inscriptionCourante(): ?Inscription
    {
        $active = AnneeScolaire::active();

        return Inscription::query()->with(['classe.niveau', 'anneeScolaire', 'options'])
            ->where('eleve_id', $this->eleveId)
            ->orderByRaw('annee_scolaire_id = ? DESC', [$active->id ?? 0])
            ->orderByDesc('annee_scolaire_id')
            ->first();
    }

    private function peutVoirSante(): bool
    {
        return (bool) Auth::user()?->can('eleves.voir_sante');
    }

    private function auteur(): User
    {
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }

        return $auteur;
    }

    public function render(Inscriptions $inscriptions, Responsables $responsables, ComptesEleves $comptes)
    {
        $eleve = Eleve::query()->visibles()->with(['responsabilites.tuteur.compte', 'compte'])->findOrFail($this->eleveId);
        $inscription = $this->inscriptionCourante();
        $utilisateur = Auth::user();
        $soldeSansDetail = $inscription
            && $utilisateur instanceof User
            && $utilisateur->can('finances.voir_solde')
            && ! $utilisateur->can('finances.voir')
                ? $comptes->situation($inscription)
                : null;

        // Changement de classe : classes du même niveau et de la même série, sauf la sienne.
        $classesPossibles = collect();
        if ($inscription && $this->panneau === 'changement') {
            $serie = $inscription->classe->serie_id ? Serie::query()->find($inscription->classe->serie_id) : null;
            $classesPossibles = $inscriptions->classesProposees($inscription->anneeScolaire, $inscription->classe->niveau, $serie)
                ->where('id', '!=', $inscription->classe_id)->values();
        }
        // Changement de série (ELV-13) : classes du même niveau, dans une autre série.
        if ($inscription && $this->panneau === 'serie') {
            $classesPossibles = Classe::query()->with('serie')->where('annee_scolaire_id', $inscription->annee_scolaire_id)
                ->where('niveau_id', $inscription->classe->niveau_id)->where('archivee', false)
                ->whereNotNull('serie_id')->where('serie_id', '!=', $inscription->classe->serie_id ?? 0)
                ->addSelect(['effectif' => Inscription::query()->selectRaw('count(*)')->whereColumn('classe_id', 'classes.id')->where('etat', EtatInscription::Active)])
                ->orderBy('nom')->get();
        }

        $compteEleve = app(AccesEleves::class)->compte($eleve);

        return view('livewire.eleves.fiche', [
            // 25/12/2026 : fiche d'inscription réimprimable avec un nouveau code tant que l'élève ne s'est jamais connecté.
            'compteEleve' => $compteEleve,
            'nouveauCodePossible' => Auth::user()?->can('portail.ouvrir') && app(AccesEleves::class)->nouveauCodePossible($compteEleve),
            'canalFamilles' => $this->canalFamilles(),
            'superAdministrateur' => app(Comptes::class)->estSuperAdministrateur($this->auteur()),
            'eleve' => $eleve,
            'inscription' => $inscription,
            // Frais d'inscription restant : l'inscription n'est confirmée qu'une fois payé (25/12/2026).
            'resteFraisInscription' => $inscription ? ($comptes->restesFraisInscription([$inscription->id])[$inscription->id] ?? 0) : 0,
            'historique' => Inscription::query()->with(['classe', 'anneeScolaire', 'mouvements.origine', 'mouvements.destination'])->where('eleve_id', $eleve->id)->orderByDesc('annee_scolaire_id')->get(),
            'classesPossibles' => $classesPossibles,
            'parcours' => $this->section === 'historique' ? app(Parcours::class)->lignes($eleve) : [],
            'boursesEleve' => $inscription ? app(BoursesEleve::class)->de($inscription) : collect(),
            'clubsEleve' => $inscription ? app(ClubsEtActivites::class)->clubsDe($inscription) : collect(),
            'pretsEleve' => $inscription ? app(Prets::class)->enCoursDe($inscription) : collect(),
            'rolesEleve' => $inscription ? app(RolesClasse::class)->rolesDe($inscription) : [],
            'serieEnAttente' => $inscription ? app(Mouvements::class)->serieEnAttente($inscription) : null,
            'typesDepart' => TypeDepart::saisissables(),
            'documents' => DocumentDelivre::query()->with('auteur')->where('eleve_id', $eleve->id)->orderByDesc('delivre_le')->orderByDesc('id')->get(),
            // Élève parti : périodes de son départ sans bulletin, éditables sur demande (RG-EVA-06).
            'periodesSurDemande' => $this->section === 'documents' && $inscription?->etat === EtatInscription::Partie && $inscription->date_depart && Auth::user()?->can('bulletins.imprimer')
                ? Periode::query()->where('annee_scolaire_id', $inscription->annee_scolaire_id)->where('date_debut', '<=', $inscription->date_depart)
                    ->whereNotIn('id', Bulletin::query()->where('inscription_id', $inscription->id)->whereNotNull('periode_id')->select('periode_id'))->orderBy('ordre')->get()
                : collect(),
            // Assiduité de l'année (P-SUR-3).
            'assiduite' => $this->section === 'assiduite' && $inscription
                ? Absence::query()->with(['motif', 'appel'])->where('inscription_id', $inscription->id)->orderByDesc('date_absence')->orderBy('demi_journee')->get()
                : collect(),
            // Sanctions de l'élève, toutes années (VIE-06).
            'discipline' => $this->section === 'discipline'
                ? Sanction::query()->with(['type', 'motifDisciplinaire'])->whereIn('inscription_id', Inscription::query()->where('eleve_id', $eleve->id)->select('id'))
                    ->where('statut', '!=', StatutSanction::Proposee)->orderByDesc('date_faits')->orderByDesc('id')->get()
                : collect(),
            // Bulletins validés de l'élève, toutes années et versions (EVA-10, RG-EVA-04).
            'bulletins' => $this->section === 'documents' && Auth::user()?->can('bulletins.imprimer')
                ? Bulletin::query()->with('periode')->whereIn('inscription_id', Inscription::query()->where('eleve_id', $eleve->id)->select('id'))
                    ->orderByDesc('genere_le')->orderByDesc('version')->get()
                : collect(),
            'typesDocument' => TypeDocument::cases(),
            'documentAAnnulerFiche' => $this->panneau === 'annulation' && $this->documentAAnnuler ? DocumentDelivre::query()->find($this->documentAAnnuler) : null,
            'pieces' => $inscription ? $inscriptions->pieces($inscription) : collect(),
            'piecesEnvoyees' => $inscription ? app(PiecesEnLigne::class)->enAttente($inscription)->keyBy('piece_requise_id') : collect(),
            'depotARefuserFiche' => $this->panneau === 'refus_piece' && $this->depotARefuser ? DepotPiece::query()->with('pieceRequise')->find($this->depotARefuser) : null,
            'responsabilites' => $eleve->responsabilites->sortByDesc('contact_prioritaire')->values(),
            'freresEtSoeurs' => fn (Responsabilite $r) => $responsables->enfants($r->tuteur)['visibles']->where('id', '!=', $eleve->id),
            'optionsProposees' => $inscription && $this->panneau === 'inscription' ? $inscriptions->optionsProposees($inscription->classe) : collect(),
            // S2-11 : autres fiches qui portent ce numéro (ajout : choix ; correction : avertissement).
            'numeroConnus' => in_array($this->panneau, ['nouveau_responsable', 'responsable'], true)
                ? $responsables->resume($responsables->connus($this->tuteur['telephone'] ?? null)
                    ->reject(fn ($t) => $this->panneau === 'responsable' && $t->id === Responsabilite::query()->whereKey((int) $this->responsabiliteId)->value('tuteur_id')))
                : [],
            'nomDifferent' => $this->panneau === 'nouveau_responsable' && trim(($this->tuteur['nom'] ?? '').($this->tuteur['prenoms'] ?? '')) !== ''
                && $responsables->connus($this->tuteur['telephone'] ?? null)->every(fn ($t) => ! $responsables->estProche($t, (string) $this->tuteur['nom'], (string) $this->tuteur['prenoms'])),
            'comptePortail' => fn (Responsabilite $r) => $r->acces_portail ? app(AccesPortail::class)->compteDuNumero((int) $r->tuteur_id) : null,
            'liens' => LienParente::cases(),
            'regimes' => Regime::cases(),
            'voitSante' => $this->peutVoirSante(),
            'modifiable' => $inscription !== null && ! $inscription->anneeScolaire->estCloturee(),
            'soldeSansDetail' => $soldeSansDetail,
        ])->title($eleve->nomComplet());
    }

    private function exigerAccesSection(string $section): void
    {
        if ($section === 'assiduite') {
            $this->authorize('absences.voir');

            return;
        }
        if ($section === 'discipline') {
            $this->authorize('sanctions.voir');

            return;
        }
        if ($section !== 'finances') {
            return;
        }

        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User && ($utilisateur->can('finances.voir') || $utilisateur->can('finances.voir_solde')), 403);
    }
}
