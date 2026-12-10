<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\LienParente;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Responsables des élèves (ELV-03, RG-ELV-04) : un responsable est reconnu par
 * son téléphone et partagé entre frères et sœurs. Chaque élève garde au moins
 * un responsable, un seul contact prioritaire et au moins un responsable financier.
 *
 * S2-11 (Sprint 2.1) : le contact et le compte sont séparés. Deux parents peuvent avoir le même
 * numéro (deux fiches) ; quand un numéro est déjà connu, la secrétaire choisit « même personne »
 * ou « autre parent avec le même numéro » (choix journalisé). Le compte du portail lié à ce
 * numéro voit les enfants de toutes les fiches qui le portent.
 */
final class Responsables
{
    /** Choix quand le numéro saisi est déjà connu. */
    public const MEME_PERSONNE = 'meme';

    public const AUTRE_PARENT = 'autre';

    /** État du numéro (numéros recyclés par les opérateurs) : confirmé avec la famille, ou à vérifier. */
    public const NUMERO_CONFIRME = 'confirme';

    public const NUMERO_A_VERIFIER = 'a_verifier';

    public function __construct(private readonly JournalAudit $journal) {}

    public function parTelephone(?string $saisie): ?Tuteur
    {
        return $this->connus($saisie)->first();
    }

    /**
     * Toutes les fiches qui portent ce numéro (plusieurs depuis S2-11).
     *
     * @return Collection<int, Tuteur>
     */
    public function connus(?string $saisie): Collection
    {
        $telephone = Telephone::normaliser($saisie);

        return $telephone && Telephone::estValide($telephone)
            ? Tuteur::query()->where('telephone', $telephone)->orderBy('id')->get()
            : new Collection;
    }

    /**
     * Choix proposé quand le numéro est connu : « même personne » si le nom saisi est vide ou proche
     * d'une fiche connue ; aucun choix si le nom diffère nettement (la secrétaire doit choisir).
     *
     * @param  Collection<int, Tuteur>  $connus
     * @return array{choix: ?string, tuteur_id: ?int}
     */
    public function choixParDefaut(Collection $connus, ?string $nom, ?string $prenoms): array
    {
        if ($connus->isEmpty()) {
            return ['choix' => null, 'tuteur_id' => null];
        }
        if (trim((string) $nom) === '' && trim((string) $prenoms) === '') {
            return $connus->count() === 1 ? ['choix' => self::MEME_PERSONNE, 'tuteur_id' => $connus->first()->id] : ['choix' => null, 'tuteur_id' => null];
        }
        $proches = $connus->filter(fn (Tuteur $t) => $this->estProche($t, (string) $nom, (string) $prenoms));

        // Une seule fiche proche : « même personne » ; aucune, ou plusieurs : la secrétaire choisit.
        return $proches->count() === 1 ? ['choix' => self::MEME_PERSONNE, 'tuteur_id' => $proches->first()->id] : ['choix' => null, 'tuteur_id' => null];
    }

    /**
     * S2-11, numéros recyclés : note le numéro comme confirmé avec la famille, ou à vérifier plus tard
     * (le responsable apparaît alors sur l'accueil du secrétariat et ne reçoit plus de SMS automatique).
     */
    public function marquerNumero(Tuteur $tuteur, string $etat, User $auteur): void
    {
        if (! in_array($etat, [self::NUMERO_CONFIRME, self::NUMERO_A_VERIFIER], true)) {
            throw new RegleMetierException('Indiquez si le numéro est confirmé ou à vérifier.');
        }
        $tuteur->forceFill([
            'telephone_etat' => $etat,
            'telephone_confirme_le' => $etat === self::NUMERO_CONFIRME ? now() : $tuteur->telephone_confirme_le,
            'telephone_confirme_par' => $etat === self::NUMERO_CONFIRME ? $auteur->id : $tuteur->telephone_confirme_par,
        ])->save();
        $this->journal->noter($tuteur, $etat === self::NUMERO_CONFIRME ? 'numero_confirme' : 'numero_a_verifier');
    }

    /**
     * Responsables dont le numéro est à vérifier, avec leurs enfants visibles dans l'établissement.
     *
     * @return Collection<int, Tuteur>
     */
    public function numerosAVerifier(): Collection
    {
        return Tuteur::query()->where('telephone_etat', self::NUMERO_A_VERIFIER)
            ->whereHas('eleves', fn ($q) => $q->visibles())
            ->with(['eleves' => fn ($q) => $q->visibles()])->orderBy('nom')->orderBy('prenoms')->get();
    }

    /**
     * S2-11 : pour l'écran, chaque fiche connue avec les enfants déjà rattachés.
     *
     * @param  Collection<int, Tuteur>  $connus
     * @return list<array{tuteur: Tuteur, enfants: string}>
     */
    public function resume(Collection $connus): array
    {
        return $connus->map(function (Tuteur $tuteur) {
            $enfants = $this->enfants($tuteur);
            $noms = $enfants['visibles']->map(fn (Eleve $e) => $e->prenoms.' '.$e->nom)->implode(', ');
            $texte = match (true) {
                $noms !== '' && $enfants['ailleurs'] > 0 => 'enfants : '.$noms.', et '.$enfants['ailleurs'].' dans un autre établissement du groupe',
                $noms !== '' => 'enfants : '.$noms,
                $enfants['ailleurs'] > 0 => $enfants['ailleurs'].' enfant(s) dans un autre établissement du groupe',
                default => 'aucun enfant rattaché',
            };

            return ['tuteur' => $tuteur, 'enfants' => $texte];
        })->values()->all();
    }

    /**
     * Nom saisi proche de la fiche : mêmes mots, dans n'importe quel ordre (nom et prénoms inversés),
     * l'un pouvant avoir un prénom de plus ; accents, majuscules, apostrophes et traits d'union ignorés ;
     * une lettre d'écart tolérée dans un mot de 4 lettres ou plus. Un autre prénom avec le même nom de
     * famille n'est pas proche (« KOUASSI Ama » n'est pas « KOUASSI Jean »).
     */
    public function estProche(Tuteur $tuteur, string $nom, string $prenoms): bool
    {
        $saisis = self::mots($nom.' '.$prenoms);
        $connus = self::mots($tuteur->nom.' '.$tuteur->prenoms);
        if ($saisis === [] || $connus === []) {
            return false;
        }
        [$petit, $grand] = count($saisis) <= count($connus) ? [$saisis, $connus] : [$connus, $saisis];
        foreach ($petit as $mot) {
            $trouve = array_search(true, array_map(fn (string $autre) => $autre === $mot || (min(strlen($mot), strlen($autre)) >= 4 && levenshtein($mot, $autre) <= 1), $grand), true);
            if ($trouve === false) {
                return false;
            }
            unset($grand[$trouve]);
            $grand = array_values($grand);
        }

        return true;
    }

    /** @return list<string> mots en majuscules sans accents ; « N'Guessan » et « NGUESSAN » donnent le même mot */
    public static function mots(string $texte): array
    {
        $texte = mb_strtoupper(Str::ascii($texte));
        $texte = str_replace(["'", '’', '`', '´'], '', $texte);
        $texte = preg_replace('/[^A-Z]+/', ' ', $texte) ?? '';

        return array_values(array_filter(explode(' ', $texte), fn (string $mot) => $mot !== ''));
    }

    /**
     * Fiches qui partagent le compte du portail de ce parent : la sienne et celles qui portent son numéro.
     *
     * @return list<int>
     */
    public function tuteursDuCompte(?User $compte): array
    {
        $tuteurId = $compte?->tuteur_id;
        if ($tuteurId === null) {
            return [];
        }

        return $this->tuteursDuNumero((int) $tuteurId);
    }

    /**
     * Cette fiche et toutes celles qui portent le même numéro.
     *
     * @return list<int>
     */
    public function tuteursDuNumero(int $tuteurId): array
    {
        $telephone = Tuteur::query()->whereKey($tuteurId)->value('telephone');
        $ids = $telephone === null ? [] : Tuteur::query()->where('telephone', $telephone)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique([$tuteurId, ...$ids]));
    }

    /**
     * Enfants déjà inscrits d'un responsable (CA-ELV-02) : ceux de l'entité active,
     * et le nombre de ceux inscrits ailleurs dans le groupe.
     *
     * @return array{visibles: Collection<int, Eleve>, ailleurs: int}
     */
    public function enfants(Tuteur $tuteur): array
    {
        $tous = $tuteur->eleves()->pluck('eleves.id');
        $visibles = Eleve::query()->visibles()->whereIn('id', $tous)->orderBy('date_naissance')->get();

        return ['visibles' => $visibles, 'ailleurs' => $tous->count() - $visibles->count()];
    }

    /**
     * Rattache un responsable, existant (même téléphone) ou nouveau.
     *
     * @param  array<string, mixed>  $tuteur  telephone, nom, prenoms, civilite…
     * @param  array{lien: string, contact_prioritaire?: bool, responsable_financier?: bool, recoit_emails?: bool}  $lien  l'accès au portail s'ouvre par AccesPortail
     */
    public function rattacher(Eleve $eleve, array $tuteur, array $lien): Responsabilite
    {
        return DB::transaction(function () use ($eleve, $tuteur, $lien) {
            $fiche = $this->ficheARattacher($eleve, $tuteur);

            if (Responsabilite::query()->where('eleve_id', $eleve->id)->where('tuteur_id', $fiche->id)->exists()) {
                throw new RegleMetierException("{$fiche->nomComplet()} est déjà responsable de cet élève.");
            }

            $premier = ! Responsabilite::query()->where('eleve_id', $eleve->id)->exists();
            // Le premier responsable est, par défaut, contact prioritaire et responsable financier.
            $prioritaire = (bool) ($lien['contact_prioritaire'] ?? $premier) || $premier;

            if ($prioritaire) {
                $this->retirerPrioritaire($eleve);
            }

            $responsabilite = Responsabilite::query()->create([
                'eleve_id' => $eleve->id,
                'tuteur_id' => $fiche->id,
                'lien' => LienParente::tryFrom($lien['lien']) ?? throw new RegleMetierException('Précisez le lien avec l’élève : père, mère, tuteur…'),
                'contact_prioritaire' => $prioritaire,
                'prioritaire_unique' => $prioritaire ? 1 : null,
                'responsable_financier' => (bool) ($lien['responsable_financier'] ?? $premier) || $premier,
                'recoit_emails' => (bool) ($lien['recoit_emails'] ?? true),
            ]);

            $this->verifier($eleve);

            return $responsabilite;
        });
    }

    /**
     * @param  array{lien: string, contact_prioritaire: bool, responsable_financier: bool, recoit_emails: bool}  $lien  l'accès au portail s'ouvre par AccesPortail
     */
    public function modifierLien(Responsabilite $responsabilite, array $lien): void
    {
        DB::transaction(function () use ($responsabilite, $lien) {
            if ($lien['contact_prioritaire'] && ! $responsabilite->contact_prioritaire) {
                $this->retirerPrioritaire($responsabilite->eleve);
            }

            $responsabilite->update([
                'lien' => LienParente::tryFrom($lien['lien']) ?? throw new RegleMetierException('Précisez le lien avec l’élève.'),
                'contact_prioritaire' => $lien['contact_prioritaire'],
                'prioritaire_unique' => $lien['contact_prioritaire'] ? 1 : null,
                'responsable_financier' => $lien['responsable_financier'],
                'recoit_emails' => $lien['recoit_emails'],
            ]);

            $this->verifier($responsabilite->eleve);
        });
    }

    /**
     * Corrige une fiche. S2-11 : un numéro déjà porté par une autre fiche est accepté (l'écran a
     * prévenu que le compte du portail de ce numéro verra aussi ces enfants) et journalisé.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function modifierTuteur(Tuteur $tuteur, array $donnees): void
    {
        $valeurs = $this->valider($donnees, $tuteur);
        $partage = $valeurs['telephone'] !== $tuteur->telephone
            ? Tuteur::query()->where('telephone', $valeurs['telephone'])->whereKeyNot($tuteur->id)->pluck('id')->all()
            : [];
        DB::transaction(function () use ($tuteur, $valeurs, $partage) {
            $change = $valeurs['telephone'] !== $tuteur->telephone;
            $tuteur->update($valeurs);
            if ($change) {
                // Numéro corrigé par le personnel avec la famille : il n'est plus « à vérifier ».
                $tuteur->forceFill(['telephone_etat' => self::NUMERO_CONFIRME, 'telephone_confirme_le' => now(), 'telephone_confirme_par' => Auth::id()])->save();
            }
            if ($partage !== []) {
                $this->journal->noter($tuteur, 'numero_partage', null, ['avec' => $partage, 'telephone' => $valeurs['telephone'], 'origine' => 'modification']);
            }
        });
    }

    public function retirer(Responsabilite $responsabilite): void
    {
        // Règles vérifiées avant la suppression : rien n'est retiré si elles l'interdisent.
        $liens = Responsabilite::query()->where('eleve_id', $responsabilite->eleve_id)->get();
        if ($liens->count() <= 1) {
            throw new RegleMetierException('Un élève garde au moins un responsable joignable par téléphone.');
        }
        if ($responsabilite->responsable_financier && $liens->where('responsable_financier', true)->count() === 1) {
            throw new RegleMetierException('Un élève garde au moins un responsable financier : désignez-en d’abord un autre.');
        }

        DB::transaction(function () use ($responsabilite) {
            $eleve = $responsabilite->eleve;
            $responsabilite->delete();

            // Le contact prioritaire retiré est remplacé par le premier responsable restant.
            $restants = Responsabilite::query()->where('eleve_id', $eleve->id)->orderBy('id')->get();
            if ($restants->isNotEmpty() && ! $restants->contains('contact_prioritaire', true)) {
                $restants->first()->update(['contact_prioritaire' => true, 'prioritaire_unique' => 1]);
            }

            $this->verifier($eleve);
        });
    }

    /** RG-ELV-04, contrôlé après chaque modification. */
    public function verifier(Eleve $eleve): void
    {
        $liens = Responsabilite::query()->where('eleve_id', $eleve->id)->get();

        if ($liens->isEmpty()) {
            throw new RegleMetierException('Un élève garde au moins un responsable joignable par téléphone.');
        }
        if ($liens->where('contact_prioritaire', true)->count() !== 1) {
            throw new RegleMetierException('Un élève a un seul contact prioritaire.');
        }
        if (! $liens->contains('responsable_financier', true)) {
            throw new RegleMetierException('Un élève garde au moins un responsable financier.');
        }
    }

    /**
     * ELV-03, D21 : l'adresse saisie à l'inscription complète la fiche d'un responsable déjà
     * connu qui n'en avait pas ; une adresse existante ne se remplace que depuis sa fiche.
     */
    private function completerEmail(Tuteur $fiche, string $email): void
    {
        $email = mb_strtolower(trim($email));
        if ($email === '' || $fiche->email !== null) {
            return;
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RegleMetierException('L’adresse e-mail du responsable est invalide.');
        }
        $fiche->update(['email' => $email]);
    }

    /**
     * S2-11 : la fiche à rattacher. Numéro inconnu : nouvelle fiche. Numéro connu : la fiche choisie
     * (« même personne », proposé si le nom est proche) ou une nouvelle fiche avec le même numéro
     * (« autre parent », journalisé). Nom nettement différent sans choix : refus qui demande de choisir.
     *
     * @param  array<string, mixed>  $tuteur
     */
    private function ficheARattacher(Eleve $eleve, array $tuteur): Tuteur
    {
        $connus = $this->connus($tuteur['telephone'] ?? null);
        if ($connus->isEmpty()) {
            return $this->creerTuteur($tuteur);
        }
        $defaut = $this->choixParDefaut($connus, $tuteur['nom'] ?? null, $tuteur['prenoms'] ?? null);
        $choix = (string) ($tuteur['choix_numero'] ?? '') ?: $defaut['choix'];

        if ($choix === self::AUTRE_PARENT) {
            $fiche = $this->creerTuteur($tuteur);
            $this->journal->noter($fiche, 'numero_partage', null, ['avec' => $connus->pluck('id')->all(), 'telephone' => $fiche->telephone, 'eleve' => $eleve->id, 'origine' => 'autre_parent']);

            return $fiche;
        }
        if ($choix !== self::MEME_PERSONNE) {
            throw new RegleMetierException('Le numéro '.Telephone::formater($connus->first()->telephone).' est déjà celui de '
                .$connus->map(fn (Tuteur $t) => $t->nomComplet())->implode(' et ')
                .'. Indiquez s’il s’agit de la même personne ou d’un autre parent avec le même numéro.');
        }
        $id = (int) ($tuteur['tuteur_existant'] ?? 0) ?: $defaut['tuteur_id'];
        $fiche = $connus->firstWhere('id', $id) ?? ($connus->count() === 1 ? $connus->first() : null)
            ?? throw new RegleMetierException('Plusieurs responsables ont ce numéro : choisissez la personne déjà connue.');
        $this->completerEmail($fiche, (string) ($tuteur['email'] ?? ''));

        return $fiche;
    }

    /** @param  array<string, mixed>  $donnees */
    private function creerTuteur(array $donnees): Tuteur
    {
        return Tuteur::query()->create($this->valider($donnees));
    }

    private function retirerPrioritaire(Eleve $eleve): void
    {
        Responsabilite::query()->where('eleve_id', $eleve->id)->where('contact_prioritaire', true)->get()
            ->each(fn (Responsabilite $r) => $r->update(['contact_prioritaire' => false, 'prioritaire_unique' => null]));
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function valider(array $donnees, ?Tuteur $tuteur = null): array
    {
        $telephone = Telephone::normaliser($donnees['telephone'] ?? null);
        if ($telephone === null || ! Telephone::estValide($telephone)) {
            throw new RegleMetierException('Le téléphone du responsable est obligatoire : 10 chiffres, par ex. 07 07 12 34 56.');
        }

        $nom = mb_strtoupper(trim((string) ($donnees['nom'] ?? '')));
        $prenoms = trim((string) ($donnees['prenoms'] ?? ''));
        if ($nom === '' || $prenoms === '') {
            throw new RegleMetierException('Le nom et les prénoms du responsable sont obligatoires.');
        }

        $telephone2 = Telephone::normaliser($donnees['telephone_2'] ?? null);
        if ($telephone2 !== null && ! Telephone::estValide($telephone2)) {
            throw new RegleMetierException('Le second téléphone du responsable est invalide.');
        }

        $email = trim((string) ($donnees['email'] ?? ''));
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RegleMetierException('L’adresse e-mail du responsable est invalide.');
        }

        $texte = fn (string $cle, int $max) => ($v = trim((string) ($donnees[$cle] ?? ''))) === '' ? null : mb_substr($v, 0, $max);

        return [
            'civilite' => in_array($donnees['civilite'] ?? null, ['M.', 'Mme', 'Mlle'], true) ? $donnees['civilite'] : null,
            'nom' => mb_substr($nom, 0, 80),
            'prenoms' => mb_substr($prenoms, 0, 120),
            'telephone' => $telephone,
            'telephone_2' => $telephone2,
            'email' => $email === '' ? null : mb_strtolower($email),
            'profession' => $texte('profession', 80),
            'adresse' => $texte('adresse', 255),
        ];
    }
}
