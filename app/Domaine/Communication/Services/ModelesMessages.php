<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Communication\Modeles\ModeleMessage;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Montant;

/**
 * Texte des modèles : version de l'entité, sinon version du groupe, sinon texte
 * livré (config/talensys/messages.php).
 */
final class ModelesMessages
{
    public function __construct(private readonly EntiteCourante $entiteCourante) {}

    public function texte(string $cle, ?int $entiteId = null): string
    {
        $definition = config("talensys.messages.$cle") ?? throw new RegleMetierException("Modèle de message inconnu : $cle.");

        $personnalise = $this->entiteCourante->sansCloisonnement(fn () => ModeleMessage::query()
            ->where('cle', $cle)
            ->where('canal', $definition['canal'])
            ->where('actif', true)
            ->where(fn ($q) => $q->whereNull('entite_id')->when($entiteId, fn ($q2) => $q2->orWhere('entite_id', $entiteId)))
            ->orderByRaw('entite_id IS NULL')
            ->value('contenu'));

        return $personnalise ?? $definition['contenu'];
    }

    /** @param  array<string, string|int|null>  $variables */
    public function rendre(string $cle, array $variables, ?int $entiteId = null): string
    {
        $remplacements = [];
        foreach ($variables as $nom => $valeur) {
            $remplacements['{'.$nom.'}'] = (string) $valeur;
        }

        return strtr($this->texte($cle, $entiteId), $remplacements);
    }

    /**
     * RG-POR-03 : aperçu d'un modèle, champs remplis avec des valeurs d'exemple (élève, montant,
     * date), tel que la famille le recevra ; les marqueurs inconnus sont signalés avant l'envoi.
     *
     * @return array{sujet: string, texte: string, inconnus: list<string>}
     */
    public function apercu(string $cle, string $contenu, string $etablissement): array
    {
        $definition = config("talensys.messages.$cle") ?? throw new RegleMetierException("Modèle de message inconnu : $cle.");
        $remplacements = [];
        foreach ($this->exemples($etablissement) as $nom => $valeur) {
            if (in_array($nom, $definition['variables'], true)) {
                $remplacements['{'.$nom.'}'] = $valeur;
            }
        }
        preg_match_all('/\{([a-z_]+)\}/', $contenu, $marqueurs);

        return [
            'sujet' => strtr((string) ($definition['sujet'] ?? $definition['libelle']), $remplacements),
            'texte' => strtr($contenu, $remplacements),
            'inconnus' => array_values(array_unique(array_diff($marqueurs[1], $definition['variables']))),
        ];
    }

    /** @return array<string, string> valeurs d'exemple de l'aperçu (RG-POR-03) */
    private function exemples(string $etablissement): array
    {
        $date = now()->addDays(7);

        return [
            'etablissement' => $etablissement,
            'nom' => 'Marc ADOU',
            'eleve' => 'Marc ADOU',
            'classe' => '6e 1',
            'montant' => Montant::formater(75000),
            'reste' => Montant::formater(50000),
            'recu' => 'R-2026-00042',
            'date' => $date->format('d/m/Y'),
            'date_limite' => $date->format('d/m/Y'),
            'heure' => '08:00',
            'detail' => 'absent le matin',
            'sanction' => 'Avertissement',
            'motif' => 'Bavardages répétés en classe',
            'objet' => 'Réunion de suivi',
            'contenu' => 'La réunion des parents de 6e aura lieu samedi à 9 h.',
            'titre' => 'Réunion des parents',
            'code' => 'K7m4Pq9X2a',
            'mot_de_passe' => 'K7m4Pq9X2a',
            'adresse' => rtrim((string) config('app.url'), '/').'/portail',
            'lien' => rtrim((string) config('app.url'), '/').'/activation/…',
            'identifiant' => 'votre adresse e-mail',
            'heures' => '72',
            'erreur' => 'Disque plein',
            'piece' => 'Extrait d’acte de naissance',
            'club' => 'Club de lecture',
            'document' => 'Certificat de scolarité',
        ];
    }

    /** Personnalise le texte d'un modèle pour l'entité active (ou le groupe). */
    public function personnaliser(string $cle, string $contenu, ?int $entiteId): ModeleMessage
    {
        $definition = config("talensys.messages.$cle") ?? throw new RegleMetierException("Modèle de message inconnu : $cle.");
        $contenu = trim($contenu);

        if ($contenu === '') {
            throw new RegleMetierException('Le texte du message ne peut pas être vide.');
        }

        preg_match_all('/\{([a-z_]+)\}/', $contenu, $marqueurs);
        $inconnus = array_diff($marqueurs[1], $definition['variables']);
        if ($inconnus !== []) {
            throw new RegleMetierException('Marqueur inconnu : {'.implode('}, {', $inconnus).'}. Marqueurs possibles : {'.implode('}, {', $definition['variables']).'}.');
        }
        // Un marqueur sans lequel le message ne sert à rien (mot de passe des nouveaux accès) ne s'enlève pas.
        $manquants = array_diff($definition['obligatoires'] ?? [], $marqueurs[1]);
        if ($manquants !== []) {
            throw new RegleMetierException('Gardez le marqueur {'.implode('}, {', $manquants).'} : sans lui, le message ne sert à rien.');
        }

        return ModeleMessage::query()->updateOrCreate(
            ['entite_id' => $entiteId, 'cle' => $cle, 'canal' => $definition['canal']],
            ['contenu' => $contenu, 'actif' => true],
        );
    }

    public function retablir(string $cle, ?int $entiteId): void
    {
        ModeleMessage::query()->where('cle', $cle)->where('entite_id', $entiteId)->get()->each->delete();
    }
}
