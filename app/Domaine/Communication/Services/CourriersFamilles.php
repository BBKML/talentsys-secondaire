<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * D21 : familles sans adresse e-mail. Elles voient tout sur le portail ; leurs courriers
 * importants (sanctions, convocations) attendent ici que le secrétariat les imprime.
 * SOC-11 : un parent sans adresse e-mail est signalé à la secrétaire.
 */
final class CourriersFamilles
{
    public function __construct(
        private readonly Pdf $pdf,
        private readonly JournalAudit $journal,
    ) {}

    /** @return Collection<int, MessageSortant> */
    public function aImprimer(): Collection
    {
        return MessageSortant::query()->where('canal', MessageSortant::CANAL_COURRIER)->where('statut', MessageSortant::A_IMPRIMER)
            ->orderBy('created_at')->orderBy('id')->get()->toBase();
    }

    /**
     * Un PDF, une page par courrier ; les courriers imprimés quittent la liste.
     *
     * @param  list<int>  $ids
     */
    public function imprimer(array $ids, int $entiteId, User $auteur): string
    {
        if (! $auteur->can('courriers.imprimer')) {
            throw new RegleMetierException('Votre rôle ne permet pas d’imprimer les courriers aux familles.');
        }

        return DB::transaction(function () use ($ids, $entiteId) {
            $courriers = MessageSortant::query()->where('canal', MessageSortant::CANAL_COURRIER)->where('statut', MessageSortant::A_IMPRIMER)
                ->whereIn('id', $ids)->orderBy('created_at')->orderBy('id')->lockForUpdate()->get();
            if ($courriers->isEmpty()) {
                throw new RegleMetierException('Aucun courrier à imprimer : actualisez la liste.');
            }
            MessageSortant::query()->whereIn('id', $courriers->modelKeys())->update(['statut' => MessageSortant::IMPRIME, 'envoye_le' => now()]);
            $courriers->each(fn (MessageSortant $courrier) => $this->journal->noter($courrier, 'impression_courrier'));

            return $this->pdf->depuisVue('pdf.communication.courriers', [
                'courriers' => $courriers,
                'entite' => Entite::query()->findOrFail($entiteId),
                'annee' => AnneeScolaire::active() ?? AnneeScolaire::query()->latest('date_debut')->firstOrFail(),
            ], numeroterPages: false);
        });
    }

    /**
     * Élèves inscrits cette année dont aucun responsable n'accepte les e-mails avec une adresse.
     *
     * @return Collection<int, Inscription>
     */
    /**
     * Une page de la liste, triée par classe puis par nom dans la base : 700 élèves sur
     * une seule page ralentissaient l'écran ; responsables et classe chargés pour la page seule.
     *
     * @return LengthAwarePaginator<int, Inscription>
     */
    public function famillesSansEmail(int $parPage = 50): LengthAwarePaginator
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return new LengthAwarePaginator([], 0, $parPage);
        }

        return Inscription::query()->actives()->where('inscriptions.annee_scolaire_id', $annee->id)
            ->whereDoesntHave('eleve.responsabilites', fn (Builder $r) => $r->where('recoit_emails', true)
                ->whereHas('tuteur', fn (Builder $t) => $t->whereNotNull('email')->where('email', '!=', '')))
            ->join('classes', 'classes.id', '=', 'inscriptions.classe_id')
            ->join('eleves', 'eleves.id', '=', 'inscriptions.eleve_id')
            ->select('inscriptions.*')
            ->orderBy('classes.nom')->orderBy('eleves.nom')->orderBy('eleves.prenoms')->orderBy('inscriptions.id')
            ->with(['eleve.responsabilites.tuteur', 'classe'])
            ->paginate($parPage);
    }
}
