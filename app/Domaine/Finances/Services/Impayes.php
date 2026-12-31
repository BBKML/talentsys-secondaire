<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Relance;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Signatures;
use App\Domaine\Socle\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class Impayes
{
    /** Message de preparerEmail quand la famille n'a pas d'adresse : l'écran la range parmi les lettres. */
    public const SANS_ADRESSE = 'Aucun responsable financier n’a d’adresse e-mail : relancez par lettre.';

    /**
     * P-CPT-4 : relance par e-mail au responsable financier qui accepte les e-mails et a une
     * adresse. Sans adresse, la famille reçoit une lettre PDF (D21).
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
            ->where('responsable_financier', true)->where('recoit_emails', true)->orderByDesc('contact_prioritaire')->get()
            ->first(fn ($r) => filter_var((string) $r->tuteur->email, FILTER_VALIDATE_EMAIL));
        if ($responsable === null) {
            throw new RegleMetierException(self::SANS_ADRESSE);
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

            $etablissement = Entite::query()->findOrFail($entite->pourSaisie());

            return app(Pdf::class)->depuisVue('pdf.finances.relances', [
                'lettres' => $lettres, 'entite' => $etablissement, 'annee' => $annee,
                // Cachet de l'établissement sous « La comptabilité », s'il est déposé (critique des documents du 20/12/2026).
                'cachet' => app(Signatures::class)->cachet($etablissement),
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
        $ligne = $this->liste($inscription->classe_id, eleveId: $inscription->eleve_id)->firstWhere('inscription.id', $inscription->id)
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
            ->where('date_limite', '<=', CarbonImmutable::today()->toDateString())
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
    public function liste(?int $classeId = null, string $anciennete = 'toutes', ?int $typeFraisId = null, ?int $eleveId = null): Collection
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
        $inscrits = fn () => Inscription::query()
            ->actives()
            ->where('annee_scolaire_id', $annee->id)
            ->when($eleveId, fn (Builder $requete) => $requete->where('eleve_id', $eleveId))
            ->when($classeId, fn (Builder $requete) => $requete->where('classe_id', $classeId));

        // Calcul dans la base (une requête groupée) : charger chaque échéance échue de 2 000 élèves
        // prenait près d'une seconde. Mêmes règles : reste d'au moins 1 F, obligations actives, années
        // jusqu'à l'année active (arriérés compris), échéances annulées exclues.
        $reste = '(echeances.montant - echeances.montant_regle - echeances.montant_annule)';
        $jours = 'DATEDIFF(?, echeances.date_limite)';
        $jour = $aujourdhui->toDateString();
        $dusParEleve = Echeance::query()
            ->join('obligations', 'obligations.id', '=', 'echeances.obligation_id')
            ->join('inscriptions', 'inscriptions.id', '=', 'obligations.inscription_id')
            ->join('annees_scolaires', 'annees_scolaires.id', '=', 'inscriptions.annee_scolaire_id')
            ->where('echeances.date_limite', '<=', $aujourdhui->toDateString())
            ->where('echeances.etat', '!=', EtatEcheance::Annulee->value)
            ->where('obligations.etat', EtatObligation::Active->value)
            // Un seul frais (demande du responsable, 17/12/2026) : seuls ses montants comptent.
            ->when($typeFraisId, fn ($requete) => $requete->where('obligations.type_frais_id', $typeFraisId))
            ->whereIn('inscriptions.eleve_id', $inscrits()->select('eleve_id'))
            ->where('annees_scolaires.date_debut', '<=', $annee->date_debut)
            ->whereRaw("$reste >= 1")
            ->groupBy('inscriptions.eleve_id')
            ->selectRaw("inscriptions.eleve_id, SUM($reste) AS total, MIN(echeances.date_limite) AS date_limite,
                SUM(CASE WHEN $jours <= 30 THEN $reste ELSE 0 END) AS moins_30,
                SUM(CASE WHEN $jours BETWEEN 31 AND 60 THEN $reste ELSE 0 END) AS entre_31_60,
                SUM(CASE WHEN $jours > 60 THEN $reste ELSE 0 END) AS plus_60", [$jour, $jour, $jour])
            ->toBase()->get()
            ->mapWithKeys(fn (object $ligne) => [(int) $ligne->eleve_id => [
                'total' => (int) $ligne->total,
                'tranches' => ['moins_30' => (int) $ligne->moins_30, 'entre_31_60' => (int) $ligne->entre_31_60, 'plus_60' => (int) $ligne->plus_60],
                'date_limite' => CarbonImmutable::parse($ligne->date_limite)->startOfDay(),
            ]])->all();
        if ($dusParEleve === []) {
            return collect();
        }
        // Seuls les élèves qui doivent quelque chose sont chargés.
        $inscriptions = $inscrits()->whereIn('eleve_id', array_keys($dusParEleve))->with(['eleve', 'classe'])->orderBy('classe_id')->orderBy('id')->get();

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
}
