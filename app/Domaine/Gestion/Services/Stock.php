<?php

namespace App\Domaine\Gestion\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Gestion\Enums\CategorieArticle;
use App\Domaine\Gestion\Enums\TypeMouvementStock;
use App\Domaine\Gestion\Modeles\Article;
use App\Domaine\Gestion\Modeles\Inventaire;
use App\Domaine\Gestion\Modeles\LigneInventaire;
use App\Domaine\Gestion\Modeles\Magasin;
use App\Domaine\Gestion\Modeles\MouvementStock;
use App\Domaine\Socle\Contrats\TraitementDemande;
use App\Domaine\Socle\Enums\TypeDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Classeur;
use App\Domaine\Socle\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Stock de l'établissement (GES-01, 02, 03, 05). RG-GES-01 : le stock se calcule à partir des
 * mouvements et n'est jamais négatif ; chaque sortie verrouille la ligne de l'article et contrôle
 * le disponible dans la même transaction. RG-GES-04 : un mouvement n'est jamais modifié, on le
 * corrige par un mouvement inverse. GES-03 : une tenue payée à la caisse est remise à l'élève.
 */
final class Stock implements TraitementDemande
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly DemandesValidation $demandes,
    ) {}

    // --- Magasins et articles ---------------------------------------------------------------------

    public function creerMagasin(string $nom, User $auteur): Magasin
    {
        $this->exigerGestion($auteur);
        $nom = trim($nom);
        if ($nom === '') {
            throw new RegleMetierException('Indiquez le nom du magasin.');
        }
        if (Magasin::query()->where('nom', $nom)->exists()) {
            throw new RegleMetierException("Le magasin « $nom » existe déjà.");
        }

        return Magasin::query()->create(['entite_id' => $this->entiteCourante->pourSaisie(), 'nom' => mb_substr($nom, 0, 80), 'actif' => true]);
    }

    /** @param  array<string, mixed>  $donnees  categorie, libelle, variante, unite, vendable, pretable, type_frais_id, seuil_alerte */
    public function enregistrerArticle(?Article $article, array $donnees, User $auteur): Article
    {
        $this->exigerGestion($auteur);
        $categorie = CategorieArticle::tryFrom((string) ($donnees['categorie'] ?? '')) ?? throw new RegleMetierException('Choisissez la catégorie de l’article.');
        $libelle = trim((string) ($donnees['libelle'] ?? ''));
        if ($libelle === '') {
            throw new RegleMetierException('Indiquez le libellé de l’article.');
        }
        $variante = trim((string) ($donnees['variante'] ?? '')) ?: null;
        $doublon = Article::query()->where('libelle', $libelle)->where('variante_cle', (string) $variante)
            ->when($article, fn ($q) => $q->whereKeyNot($article->id))->exists();
        if ($doublon) {
            throw new RegleMetierException('Cet article existe déjà'.($variante ? " en variante « $variante »" : '').'.');
        }
        $typeFrais = null;
        if ((int) ($donnees['type_frais_id'] ?? 0)) {
            $typeFrais = TypeFrais::query()->find((int) $donnees['type_frais_id']);
            if ($typeFrais === null || $typeFrais->nature !== NatureFrais::Tenue) {
                throw new RegleMetierException('Seul un type de frais « Tenue scolaire » se relie à un article.');
            }
        }
        $seuil = trim((string) ($donnees['seuil_alerte'] ?? ''));
        if ($seuil !== '' && (! ctype_digit($seuil))) {
            throw new RegleMetierException('Le seuil d’alerte est un nombre entier.');
        }
        $valeurs = [
            'categorie' => $categorie, 'libelle' => mb_substr($libelle, 0, 120), 'variante' => $variante === null ? null : mb_substr($variante, 0, 40),
            'unite' => mb_substr(trim((string) ($donnees['unite'] ?? '')) ?: 'pièce', 0, 20),
            'vendable' => (bool) ($donnees['vendable'] ?? false), 'pretable' => (bool) ($donnees['pretable'] ?? false),
            'type_frais_id' => $typeFrais?->id, 'seuil_alerte' => $seuil === '' ? null : (int) $seuil,
        ];
        if ($article === null) {
            return Article::query()->create($valeurs + ['entite_id' => $this->entiteCourante->pourSaisie(), 'actif' => true]);
        }
        $article->update($valeurs);

        return $article->refresh();
    }

    // --- Quantités --------------------------------------------------------------------------------

    public function disponible(Article $article, Magasin $magasin): int
    {
        return (int) MouvementStock::query()->where('article_id', $article->id)->where('magasin_id', $magasin->id)->sum('quantite');
    }

    /**
     * État du stock : quantité de chaque article actif par magasin, et alerte sous le seuil.
     *
     * @return Collection<int, array{article: Article, magasin: Magasin, quantite: int, alerte: bool}>
     */
    public function etat(?Magasin $magasin = null): Collection
    {
        $quantites = MouvementStock::query()->when($magasin, fn ($q) => $q->where('magasin_id', $magasin->id))
            ->groupBy('article_id', 'magasin_id')->selectRaw('article_id, magasin_id, SUM(quantite) AS total')->get()
            ->keyBy(fn ($l) => $l->article_id.'-'.$l->magasin_id);
        $magasins = $magasin ? collect([$magasin]) : Magasin::query()->where('actif', true)->orderBy('nom')->get();
        $lignes = collect();
        foreach (Article::query()->where('actif', true)->orderBy('categorie')->orderBy('libelle')->orderBy('variante')->get() as $article) {
            foreach ($magasins as $unMagasin) {
                $ligne = $quantites->get($article->id.'-'.$unMagasin->id);
                if ($ligne === null && $magasin === null) {
                    continue;
                }
                $quantite = (int) ($ligne?->getAttribute('total') ?? 0);
                $lignes->push(['article' => $article, 'magasin' => $unMagasin, 'quantite' => $quantite,
                    'alerte' => $article->seuil_alerte !== null && $quantite <= $article->seuil_alerte]);
            }
        }

        return $lignes;
    }

    // --- Mouvements -------------------------------------------------------------------------------

    /** @param  array<string, mixed>  $donnees  fournisseur, prix_unitaire, motif */
    public function entree(Magasin $magasin, Article $article, TypeMouvementStock $type, int $quantite, array $donnees, User $auteur, ?string $piece = null): MouvementStock
    {
        $this->exigerGestion($auteur);
        if (! in_array($type, TypeMouvementStock::entrees(), true)) {
            throw new RegleMetierException('Choisissez le type d’entrée : achat, don ou retour.');
        }
        $this->exigerQuantite($quantite);
        $fournisseur = trim((string) ($donnees['fournisseur'] ?? '')) ?: null;
        $prix = null;
        if ($type === TypeMouvementStock::Achat) {
            if ($fournisseur === null) {
                throw new RegleMetierException('Indiquez le fournisseur de l’achat.');
            }
            $prix = Montant::lire($donnees['prix_unitaire'] ?? null) ?? throw new RegleMetierException('Indiquez le prix unitaire, en francs CFA.');
        }

        return $this->creer($magasin, $article, $type, $quantite, $auteur, [
            'fournisseur' => $fournisseur === null ? null : mb_substr($fournisseur, 0, 150), 'prix_unitaire' => $prix, 'piece_chemin' => $piece,
            'motif' => $this->motif($donnees['motif'] ?? null, false),
        ]);
    }

    /** Consommation (cantine, fournitures) ou perte et casse (avec motif). */
    public function sortie(Magasin $magasin, Article $article, TypeMouvementStock $type, int $quantite, ?string $motif, User $auteur): MouvementStock
    {
        $this->exigerGestion($auteur);
        if (! in_array($type, TypeMouvementStock::sorties(), true)) {
            throw new RegleMetierException('Choisissez le type de sortie : consommation, ou perte et casse.');
        }
        $this->exigerQuantite($quantite);

        return $this->sortir($magasin, $article, $type, $quantite, $auteur, ['motif' => $this->motif($motif, $type === TypeMouvementStock::Perte)]);
    }

    /**
     * Sortie contrôlée par le disponible (RG-GES-01) ; sert aussi aux remises et aux prêts.
     *
     * @param  array<string, mixed>  $champs
     */
    public function sortir(Magasin $magasin, Article $article, TypeMouvementStock $type, int $quantite, User $auteur, array $champs = []): MouvementStock
    {
        return DB::transaction(function () use ($magasin, $article, $type, $quantite, $auteur, $champs) {
            $verrouille = Article::query()->lockForUpdate()->findOrFail($article->id);
            $disponible = $this->disponible($verrouille, $magasin);
            if ($quantite > $disponible) {
                throw new RegleMetierException('Il reste '.$verrouille->quantiteEnTexte($disponible).' '.($disponible > 1 ? 'disponibles' : 'disponible').' dans « '.$magasin->nom.' ».');
            }

            return $this->creer($magasin, $verrouille, $type, -$quantite, $auteur, $champs);
        });
    }

    /**
     * Entrée liée à une autre opération (retour de prêt) : pas de contrôle de disponible.
     *
     * @param  array<string, mixed>  $champs
     */
    public function reintegrer(Magasin $magasin, Article $article, TypeMouvementStock $type, int $quantite, User $auteur, array $champs = []): MouvementStock
    {
        $this->exigerQuantite($quantite);

        return $this->creer($magasin, $article, $type, $quantite, $auteur, $champs);
    }

    /** RG-GES-04 : correction d'un mouvement par le mouvement inverse ; le stock ne devient jamais négatif. */
    public function corriger(MouvementStock $mouvement, string $motif, User $auteur): MouvementStock
    {
        $this->exigerGestion($auteur);
        $motif = $this->motif($motif, true);
        if ($mouvement->type === TypeMouvementStock::Annulation || $mouvement->annule_mouvement_id !== null) {
            throw new RegleMetierException('Une correction ne se corrige pas : saisissez le mouvement juste.');
        }
        if (in_array($mouvement->type, [TypeMouvementStock::Pret, TypeMouvementStock::RetourPret, TypeMouvementStock::Ajustement], true)) {
            throw new RegleMetierException('Ce mouvement vient d’un prêt ou d’un inventaire : corrigez-le depuis son origine.');
        }

        return DB::transaction(function () use ($mouvement, $motif, $auteur) {
            $verrouille = MouvementStock::query()->lockForUpdate()->findOrFail($mouvement->id);
            if (MouvementStock::query()->where('annule_mouvement_id', $verrouille->id)->exists()) {
                throw new RegleMetierException('Ce mouvement est déjà corrigé.');
            }
            $magasin = Magasin::query()->findOrFail($verrouille->magasin_id);
            $article = Article::query()->findOrFail($verrouille->article_id);
            $champs = ['annule_mouvement_id' => $verrouille->id, 'motif' => $motif, 'inscription_id' => $verrouille->inscription_id, 'obligation_id' => $verrouille->obligation_id];

            return $verrouille->quantite > 0
                ? $this->sortir($magasin, $article, TypeMouvementStock::Annulation, $verrouille->quantite, $auteur, $champs)
                : $this->creer($magasin, $article, TypeMouvementStock::Annulation, -$verrouille->quantite, $auteur, $champs);
        });
    }

    // --- Tenues (GES-03) --------------------------------------------------------------------------

    /**
     * Tenues payées et non remises : frais « Tenue » soldés, reliés à un article, sans remise en cours.
     *
     * @return Collection<int, Obligation>
     */
    public function tenuesARemettre(): Collection
    {
        $types = Article::query()->where('actif', true)->whereNotNull('type_frais_id')->pluck('type_frais_id')->unique();
        if ($types->isEmpty()) {
            return collect();
        }

        return Obligation::query()->with(['inscription.eleve', 'inscription.classe', 'typeFrais', 'echeances'])
            ->whereIn('type_frais_id', $types)->where('etat', EtatObligation::Active)->get()
            ->filter(fn (Obligation $o) => $this->estPayee($o) && ! $this->estRemise($o))
            ->sortBy(fn (Obligation $o) => [$o->inscription->classe->nom, mb_strtoupper($o->inscription->eleve->nom.' '.$o->inscription->eleve->prenoms)])
            ->values()->toBase();
    }

    /** Remise d'une tenue payée : la sortie de stock est reliée au frais réglé. */
    public function remettreTenue(Obligation $obligation, Article $article, Magasin $magasin, User $auteur): MouvementStock
    {
        $this->exigerGestion($auteur);
        // Rechargé : l'état et les règlements peuvent avoir changé depuis le chargement de l'appelant.
        $obligation = Obligation::query()->with(['echeances', 'inscription.eleve'])->findOrFail($obligation->id);
        if ($article->type_frais_id === null || $article->type_frais_id !== $obligation->type_frais_id) {
            throw new RegleMetierException('Cet article ne correspond pas à la tenue payée : choisissez la bonne tenue et sa taille.');
        }
        if ($obligation->etat !== EtatObligation::Active || ! $this->estPayee($obligation)) {
            throw new RegleMetierException("La tenue de {$obligation->inscription->eleve->nomComplet()} n’est pas entièrement payée : elle se remet une fois soldée à la caisse.");
        }

        return DB::transaction(function () use ($obligation, $article, $magasin, $auteur) {
            Obligation::query()->lockForUpdate()->findOrFail($obligation->id);
            if ($this->estRemise($obligation)) {
                throw new RegleMetierException("La tenue de {$obligation->inscription->eleve->nomComplet()} a déjà été remise.");
            }

            return $this->sortir($magasin, $article, TypeMouvementStock::RemiseEleve, 1, $auteur, ['inscription_id' => $obligation->inscription_id, 'obligation_id' => $obligation->id]);
        });
    }

    // --- Inventaire (GES-05) ----------------------------------------------------------------------

    /** Ouvre un inventaire : la quantité théorique de chaque article actif est figée à l'ouverture. */
    public function ouvrirInventaire(Magasin $magasin, User $auteur): Inventaire
    {
        $this->exigerGestion($auteur);
        if (Inventaire::query()->where('magasin_id', $magasin->id)->whereIn('statut', [Inventaire::EN_COURS, Inventaire::SOUMIS])->exists()) {
            throw new RegleMetierException("Un inventaire de « {$magasin->nom} » est déjà en cours.");
        }

        return DB::transaction(function () use ($magasin, $auteur) {
            $inventaire = Inventaire::query()->create([
                'entite_id' => $this->entiteCourante->pourSaisie(), 'magasin_id' => $magasin->id, 'date_inventaire' => CarbonImmutable::today()->toDateString(),
                'statut' => Inventaire::EN_COURS, 'saisi_par' => $auteur->id,
            ]);
            foreach (Article::query()->where('actif', true)->get() as $article) {
                LigneInventaire::query()->create(['inventaire_id' => $inventaire->id, 'article_id' => $article->id, 'theorique' => $this->disponible($article, $magasin)]);
            }

            return $inventaire;
        });
    }

    /** @param  array<int|string, mixed>  $comptes  [ligne_id => quantité comptée] */
    public function saisirComptes(Inventaire $inventaire, array $comptes, User $auteur): void
    {
        $this->exigerGestion($auteur);
        if ($inventaire->statut !== Inventaire::EN_COURS) {
            throw new RegleMetierException('Cet inventaire n’est plus en comptage.');
        }
        foreach (LigneInventaire::query()->where('inventaire_id', $inventaire->id)->get() as $ligne) {
            $saisie = trim((string) ($comptes[$ligne->id] ?? ''));
            if ($saisie !== '' && ! ctype_digit($saisie)) {
                throw new RegleMetierException('Une quantité comptée est un nombre entier positif.');
            }
            $ligne->update(['compte' => $saisie === '' ? null : (int) $saisie]);
        }
    }

    /** Fin du comptage : sans écart l'inventaire est validé ; sinon les ajustements attendent le directeur. */
    public function soumettreInventaire(Inventaire $inventaire, User $auteur): Inventaire
    {
        $this->exigerGestion($auteur);
        if ($inventaire->statut !== Inventaire::EN_COURS) {
            throw new RegleMetierException('Cet inventaire n’est plus en comptage.');
        }
        $lignes = LigneInventaire::query()->with('article')->where('inventaire_id', $inventaire->id)->get();
        if ($lignes->contains(fn (LigneInventaire $l) => $l->compte === null)) {
            throw new RegleMetierException('Comptez tous les articles (0 si aucun) avant de terminer l’inventaire.');
        }
        $ecarts = $lignes->filter(fn (LigneInventaire $l) => $l->ecart() !== 0);
        if ($ecarts->isEmpty()) {
            $inventaire->update(['statut' => Inventaire::VALIDE]);

            return $inventaire->refresh();
        }

        return DB::transaction(function () use ($inventaire, $ecarts, $auteur) {
            $inventaire->loadMissing('magasin');
            $resume = 'Inventaire de « '.$inventaire->magasin->nom.' » : '.$ecarts->count().' écart(s) — '
                .$ecarts->take(3)->map(fn (LigneInventaire $l) => $l->article->designation().' '.($l->ecart() > 0 ? '+' : '').$l->ecart())->implode(', ');
            $demande = $this->demandes->creer(TypeDemande::Inventaire, $inventaire, $resume, $auteur, $inventaire->entite_id);
            $inventaire->update(['statut' => Inventaire::SOUMIS, 'demande_validation_id' => $demande->id]);

            return $inventaire->refresh();
        });
    }

    /** Décision du directeur : validé, chaque écart devient un mouvement d'ajustement. */
    public function appliquerDecision(DemandeValidation $demande, bool $validee): void
    {
        $inventaire = Inventaire::query()->with(['lignes.article', 'magasin'])->lockForUpdate()->findOrFail($demande->sujet_id);
        if ($inventaire->demande_validation_id !== $demande->id || $inventaire->statut !== Inventaire::SOUMIS) {
            throw new RegleMetierException('Cet inventaire ne correspond plus à la demande à traiter.');
        }
        if (! $validee) {
            $inventaire->update(['statut' => Inventaire::REFUSE]);

            return;
        }
        $auteur = User::query()->findOrFail($demande->decidee_par ?? $demande->demandee_par);
        foreach ($inventaire->lignes as $ligne) {
            $ecart = $ligne->ecart();
            if ($ecart === 0) {
                continue;
            }
            $champs = ['inventaire_id' => $inventaire->id, 'motif' => 'Écart d’inventaire du '.$inventaire->date_inventaire->format('d/m/Y')];
            $ecart > 0
                ? $this->creer($inventaire->magasin, $ligne->article, TypeMouvementStock::Ajustement, $ecart, $auteur, $champs)
                : $this->sortir($inventaire->magasin, $ligne->article, TypeMouvementStock::Ajustement, -$ecart, $auteur, $champs);
        }
        $inventaire->update(['statut' => Inventaire::VALIDE]);
    }

    // --- Export (GES-05) --------------------------------------------------------------------------

    public function excel(?Magasin $magasin = null): string
    {
        $classeur = new Spreadsheet;
        $etat = $classeur->getActiveSheet();
        $etat->setTitle('État du stock');
        $etat->fromArray(['Magasin', 'Catégorie', 'Article', 'Variante', 'Unité', 'Quantité', 'Seuil d’alerte', 'Sous le seuil'], null, 'A1');
        $ligne = 2;
        foreach ($this->etat($magasin) as $l) {
            $etat->fromArray([$l['magasin']->nom, $l['article']->categorie->libelle(), $l['article']->libelle, $l['article']->variante, $l['article']->unite,
                $l['quantite'], $l['article']->seuil_alerte, $l['alerte'] ? 'Oui' : ''], null, 'A'.$ligne++, true);
        }
        $mouvements = $classeur->createSheet();
        $mouvements->setTitle('Mouvements');
        $mouvements->fromArray(['Date', 'Magasin', 'Article', 'Type', 'Quantité', 'Fournisseur', 'Prix unitaire', 'Élève', 'Motif', 'Saisi par'], null, 'A1');
        $ligne = 2;
        foreach (MouvementStock::query()->with(['article', 'magasin', 'inscription.eleve', 'auteur'])->when($magasin, fn ($q) => $q->where('magasin_id', $magasin->id))
            ->orderBy('date_mouvement')->orderBy('id')->get() as $m) {
            $mouvements->fromArray([$m->date_mouvement->format('d/m/Y H:i'), $m->magasin->nom, $m->article->designation(), $m->type->libelle(), $m->quantite,
                $m->fournisseur, $m->prix_unitaire, $m->inscription?->eleve->nomComplet(), $m->motif, $m->auteur->nomComplet()], null, 'A'.$ligne++, true);
        }
        Classeur::presenter($etat, formats: ['Quantité' => Classeur::ENTIER, 'Seuil d’alerte' => Classeur::ENTIER], titre: 'État du stock'.($magasin ? ' · '.$magasin->nom : ''));
        Classeur::presenter($mouvements, formats: ['Date' => Classeur::DATE, 'Quantité' => Classeur::ENTIER, 'Prix unitaire' => Classeur::MONTANT],
            titre: 'Mouvements du stock'.($magasin ? ' · '.$magasin->nom : ''));
        $classeur->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    // --- Interne ----------------------------------------------------------------------------------

    /** @param  array<string, mixed>  $champs */
    private function creer(Magasin $magasin, Article $article, TypeMouvementStock $type, int $quantite, User $auteur, array $champs): MouvementStock
    {
        if (! $magasin->actif) {
            throw new RegleMetierException("Le magasin « {$magasin->nom} » est fermé.");
        }

        return MouvementStock::query()->create($champs + [
            'entite_id' => $magasin->entite_id, 'magasin_id' => $magasin->id, 'article_id' => $article->id, 'quantite' => $quantite,
            'type' => $type, 'date_mouvement' => now(), 'saisi_par' => $auteur->id,
        ]);
    }

    private function estPayee(Obligation $obligation): bool
    {
        $reste = (int) $obligation->echeances->sum(fn (Echeance $e) => $e->reste());
        $regle = (int) $obligation->echeances->sum('montant_regle');

        return $regle > 0 && $reste === 0;
    }

    private function estRemise(Obligation $obligation): bool
    {
        // Une remise corrigée (mouvement inverse) compte pour zéro : la tenue redevient à remettre.
        return (int) MouvementStock::query()->where('obligation_id', $obligation->id)
            ->whereIn('type', [TypeMouvementStock::RemiseEleve, TypeMouvementStock::Annulation])->sum('quantite') < 0;
    }

    private function exigerQuantite(int $quantite): void
    {
        if ($quantite <= 0) {
            throw new RegleMetierException('La quantité est un nombre entier supérieur à zéro.');
        }
    }

    private function motif(mixed $motif, bool $obligatoire): ?string
    {
        $motif = trim((string) $motif);
        if ($obligatoire && mb_strlen($motif) < 3) {
            throw new RegleMetierException('Indiquez le motif.');
        }

        return $motif === '' ? null : mb_substr($motif, 0, 255);
    }

    private function exigerGestion(User $auteur): void
    {
        if (! $auteur->can('stock.gerer')) {
            throw new RegleMetierException('Seul le magasinier tient le stock.');
        }
    }
}
