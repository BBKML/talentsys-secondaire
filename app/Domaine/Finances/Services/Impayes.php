<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Communication\Sms\CompteurSms;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Relance;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class Impayes
{
    /**
     * Relance par e-mail au responsable financier qui a une adresse.
     *
     * @return array{message: string, sujet: string, montant: int, date_limite: CarbonImmutable, adresse: string}
     */
    public function preparerEmail(Inscription $inscription, User $auteur, ModelesMessages $modeles, EntiteCourante $entite): array
    {
        if (! $auteur->can('impayes.relancer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de relancer les impayés.');
        }
        [$inscription, $ligne] = $this->situationEchue($inscription);
        $responsable = $inscription->eleve->responsabilites()->with('tuteur')
            ->where('responsable_financier', true)->orderByDesc('contact_prioritaire')->get()
            ->first(fn ($r) => filter_var((string) $r->tuteur->email, FILTER_VALIDATE_EMAIL));
        if ($responsable === null) {
            throw new RegleMetierException('Aucun responsable financier n’a d’adresse e-mail : relancez par SMS ou par lettre.');
        }
        $etablissement = Entite::query()->findOrFail($inscription->entite_id)->nom;

        return [
            'message' => $modeles->rendre('relance_impaye_email', [
                'nom' => $inscription->eleve->nomComplet(), 'montant' => Montant::formater($ligne['total']),
                'date_limite' => $ligne['date_limite']->format('d/m/Y'), 'etablissement' => $etablissement,
            ], $entite->pourSaisie()),
            'sujet' => $etablissement.' — solde échu de '.$inscription->eleve->nomComplet(),
            'montant' => $ligne['total'],
            'date_limite' => $ligne['date_limite'],
            'adresse' => (string) $responsable->tuteur->email,
        ];
    }

    public function envoyerEmail(Inscription $inscription, User $auteur, string $messageApercu, ModelesMessages $modeles, Messagerie $messagerie, EntiteCourante $entite): Relance
    {
        return DB::transaction(function () use ($inscription, $auteur, $messageApercu, $modeles, $messagerie, $entite) {
            $preparation = $this->preparerEmail($inscription, $auteur, $modeles, $entite);
            if (! hash_equals($preparation['message'], $messageApercu)) {
                throw new RegleMetierException('La situation ou le modèle a changé depuis l’aperçu. Préparez à nouveau la relance.');
            }
            $relance = Relance::query()->create([
                'entite_id' => $entite->pourSaisie(), 'inscription_id' => $inscription->id, 'canal' => 'email',
                'montant_du' => $preparation['montant'], 'creee_par' => $auteur->id, 'cree_le' => now(),
            ]);
            $message = $messagerie->email($preparation['adresse'], $preparation['sujet'], $preparation['message'], $relance, $entite->pourSaisie());
            $relance->update(['message_sortant_id' => $message->id]);

            return $relance->refresh();
        });
    }

    /**
     * Lettres de relance en PDF, une page par élève, à remettre ou à poster ;
     * chacune est inscrite dans l'historique des relances.
     *
     * @param  list<int>  $inscriptionIds
     */
    public function lettres(array $inscriptionIds, User $auteur, EntiteCourante $entite): string
    {
        if (! $auteur->can('impayes.relancer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de relancer les impayés.');
        }
        $annee = AnneeScolaire::active() ?? throw new RegleMetierException('Aucune année scolaire active.');

        return DB::transaction(function () use ($inscriptionIds, $auteur, $entite, $annee) {
            $lettres = [];
            foreach (array_unique($inscriptionIds) as $id) {
                [$inscription, $ligne] = $this->situationEchue(Inscription::query()->findOrFail((int) $id));
                $responsable = $inscription->eleve->responsabilites()->with('tuteur')
                    ->orderByDesc('responsable_financier')->orderByDesc('contact_prioritaire')->first();
                $lettres[] = [
                    'inscription' => $inscription,
                    'responsable' => $responsable?->tuteur,
                    'echeances' => $this->echuesDe($inscription),
                    'total' => $ligne['total'],
                ];
                Relance::query()->create([
                    'entite_id' => $entite->pourSaisie(), 'inscription_id' => $inscription->id, 'canal' => 'lettre',
                    'montant_du' => $ligne['total'], 'creee_par' => $auteur->id, 'cree_le' => now(),
                ]);
            }

            return app(Pdf::class)->depuisVue('pdf.finances.relances', [
                'lettres' => $lettres, 'entite' => Entite::query()->findOrFail($entite->pourSaisie()), 'annee' => $annee,
            ], numeroterPages: false);
        });
    }

    /**
     * Inscription active de l'année et sa ligne d'impayés ; refus si rien n'est échu.
     *
     * @return array{0: Inscription, 1: array{total: int, date_limite: CarbonImmutable}}
     */
    private function situationEchue(Inscription $inscription): array
    {
        $annee = AnneeScolaire::active() ?? throw new RegleMetierException('Aucune année scolaire active. Activez une année dans Paramètres avant de relancer.');
        $inscription = Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)->with(['eleve', 'classe'])->findOrFail($inscription->id);
        $ligne = $this->liste($inscription->classe_id)->firstWhere('inscription.id', $inscription->id)
            ?? throw new RegleMetierException($inscription->eleve->nomComplet().' n’a plus de somme échue à relancer. Actualisez la liste.');

        return [$inscription, $ligne];
    }

    /**
     * Échéances échues non réglées de l'élève, arriérés compris.
     *
     * @return Collection<int, Echeance>
     */
    private function echuesDe(Inscription $inscription): Collection
    {
        return Echeance::query()->with('obligation.inscription.anneeScolaire')
            ->whereDate('date_limite', '<=', CarbonImmutable::today())
            ->whereHas('obligation', fn (Builder $q) => $q->where('etat', EtatObligation::Active)
                ->whereHas('inscription', fn (Builder $i) => $i->where('eleve_id', $inscription->eleve_id)))
            ->orderBy('date_limite')->get()
            ->filter(fn (Echeance $e) => $e->reste() > 0)->values();
    }

    /**
     * @return Collection<int, array{
     *     total: int,
     *     tranches: array{moins_30: int, entre_31_60: int, plus_60: int},
     *     date_limite: CarbonImmutable,
     *     inscription: Inscription
     * }>
     */
    public function liste(?int $classeId = null, string $anciennete = 'toutes'): Collection
    {
        $cleTranche = match ($anciennete) {
            'toutes' => null,
            '0-30' => 'moins_30',
            '31-60' => 'entre_31_60',
            'plus-60' => 'plus_60',
            default => throw new InvalidArgumentException('Choisissez une ancienneté valide : toutes, 0–30, 31–60 ou plus de 60 jours.'),
        };
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return collect();
        }
        $aujourdhui = CarbonImmutable::today();
        $inscriptions = Inscription::query()
            ->actives()
            ->where('annee_scolaire_id', $annee->id)
            ->when($classeId, fn (Builder $requete) => $requete->where('classe_id', $classeId))
            ->with(['eleve', 'classe'])
            ->orderBy('classe_id')
            ->orderBy('id')
            ->get();

        if ($inscriptions->isEmpty()) {
            return collect();
        }

        $eleveIds = $inscriptions->pluck('eleve_id')->unique()->all();
        $echeances = Echeance::query()
            ->with('obligation.inscription')
            ->whereDate('date_limite', '<=', $aujourdhui)
            ->whereHas('obligation', fn (Builder $requete) => $requete
                ->where('etat', EtatObligation::Active)
                ->whereHas('inscription', fn (Builder $inscriptions) => $inscriptions
                    ->whereIn('eleve_id', $eleveIds)
                    ->whereHas('anneeScolaire', fn (Builder $annees) => $annees->where('date_debut', '<=', $annee->date_debut))))
            ->get();

        $dusParEleve = [];
        foreach ($echeances as $echeance) {
            $reste = $echeance->reste();
            if ($reste < 1) {
                continue;
            }

            $eleveId = $echeance->obligation->inscription->eleve_id;
            $jours = (int) $echeance->date_limite->diffInDays($aujourdhui);
            $tranche = $jours <= 30 ? 'moins_30' : ($jours <= 60 ? 'entre_31_60' : 'plus_60');
            $dusParEleve[$eleveId] ??= [
                'total' => 0,
                'tranches' => ['moins_30' => 0, 'entre_31_60' => 0, 'plus_60' => 0],
                'date_limite' => $echeance->date_limite,
            ];
            $dusParEleve[$eleveId]['total'] += $reste;
            $dusParEleve[$eleveId]['tranches'][$tranche] += $reste;
            if ($echeance->date_limite->lt($dusParEleve[$eleveId]['date_limite'])) {
                $dusParEleve[$eleveId]['date_limite'] = $echeance->date_limite;
            }
        }

        return $inscriptions->map(function (Inscription $inscription) use ($dusParEleve, $cleTranche) {
            $du = $dusParEleve[$inscription->eleve_id] ?? null;
            if ($du === null || ($cleTranche !== null && $du['tranches'][$cleTranche] < 1)) {
                return null;
            }

            return [
                'total' => $du['total'],
                'tranches' => $du['tranches'],
                'date_limite' => $du['date_limite'],
                'inscription' => $inscription,
            ];
        })->filter()->sortByDesc('total')->values();
    }

    /**
     * @return array{message: string, montant: int, date_limite: CarbonImmutable, numero: string}
     */
    public function preparerSMS(
        Inscription $inscription,
        User $auteur,
        ModelesMessages $modeles,
        CompteurSms $compteur,
        EntiteCourante $entite,
    ): array {
        if (! $auteur->can('impayes.relancer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de relancer les impayés.');
        }

        $annee = AnneeScolaire::active();
        if ($annee === null) {
            throw new RegleMetierException('Aucune année scolaire active. Activez une année dans Paramètres avant de préparer une relance.');
        }
        $inscription = Inscription::query()
            ->actives()
            ->where('annee_scolaire_id', $annee->id)
            ->with('eleve')
            ->findOrFail($inscription->id);
        $ligne = $this->liste($inscription->classe_id)->firstWhere('inscription.id', $inscription->id);
        if ($ligne === null) {
            throw new RegleMetierException('Cet élève n’a plus de somme échue à relancer. Actualisez la liste.');
        }

        $responsable = $inscription->eleve->responsabilites()
            ->with('tuteur')
            ->where('responsable_financier', true)
            ->where('recoit_sms', true)
            ->orderByDesc('contact_prioritaire')
            ->first();
        if ($responsable === null || trim($responsable->tuteur->telephone) === '') {
            throw new RegleMetierException('Aucun responsable financier joignable par SMS. Vérifiez le téléphone et l’autorisation SMS sur la fiche élève.');
        }
        $numero = Telephone::normaliser($responsable->tuteur->telephone);
        if ($numero === null || ! Telephone::estValide($numero)) {
            throw new RegleMetierException('Le téléphone du responsable financier est invalide. Corrigez-le sur la fiche élève avant de relancer.');
        }
        $message = $modeles->rendre('relance_impaye', [
            'nom' => $inscription->eleve->nomComplet(),
            'montant' => Montant::formater($ligne['total']),
            'date_limite' => $ligne['date_limite']->format('d/m/Y'),
        ], $entite->pourSaisie());
        if (config('talensys.general.sms.simplifier')) {
            $message = $compteur->simplifier($message);
        }

        return [
            'message' => $message,
            'montant' => $ligne['total'],
            'date_limite' => $ligne['date_limite'],
            'numero' => $numero,
        ];
    }

    public function envoyerSMS(
        Inscription $inscription,
        User $auteur,
        string $messageApercu,
        ModelesMessages $modeles,
        CompteurSms $compteur,
        Messagerie $messagerie,
        EntiteCourante $entite,
    ): Relance {
        if (! $auteur->can('impayes.relancer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de relancer les impayés.');
        }

        return DB::transaction(function () use ($inscription, $auteur, $messageApercu, $modeles, $compteur, $messagerie, $entite) {
            $annee = AnneeScolaire::active();
            if ($annee === null) {
                throw new RegleMetierException('Aucune année scolaire active. Activez une année dans Paramètres avant d’envoyer une relance.');
            }
            $inscription = Inscription::query()
                ->actives()
                ->where('annee_scolaire_id', $annee->id)
                ->findOrFail($inscription->id);
            Eleve::query()->lockForUpdate()->findOrFail($inscription->eleve_id);
            $preparation = $this->preparerSMS($inscription, $auteur, $modeles, $compteur, $entite);
            if (! hash_equals($preparation['message'], $messageApercu)) {
                throw new RegleMetierException('La situation ou le modèle a changé depuis l’aperçu. Préparez à nouveau le SMS avant de l’envoyer.');
            }

            $entiteId = $entite->pourSaisie();
            $relance = Relance::query()->create([
                'entite_id' => $entiteId,
                'inscription_id' => $inscription->id,
                'canal' => 'sms',
                'montant_du' => $preparation['montant'],
                'creee_par' => $auteur->id,
                'cree_le' => now(),
            ]);
            $message = $messagerie->sms($preparation['numero'], $preparation['message'], $relance, $entiteId);
            $relance->update(['message_sortant_id' => $message->id]);

            return $relance->refresh();
        });
    }
}
