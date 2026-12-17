<?php

namespace App\Domaine\Communication\Modeles;

use App\Domaine\Socle\Concerns\AppartientAuGroupeOuAUneEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * E-mail, SMS ou courrier à imprimer (D21), tracé de sa création à son envoi (SOC-11).
 *
 * @property int $id
 * @property int|null $entite_id
 * @property string $canal
 * @property string $destinataire
 * @property string|null $sujet
 * @property string $contenu
 * @property string|null $secret chiffré ; remplace MARQUEUR_SECRET à l'envoi, effacé une fois le message parti
 * @property string|null $piece_jointe chemin sur le disque privé
 * @property string|null $piece_jointe_nom
 * @property int|null $nb_sms
 * @property string $statut
 * @property int $tentatives
 * @property string|null $derniere_erreur
 * @property string|null $ref_fournisseur
 * @property string|null $origine_type
 * @property int|null $origine_id
 * @property int|null $prepare_par S2-08 : auteur d'un message WhatsApp préparé
 * @property CarbonImmutable|null $envoye_le
 * @property CarbonImmutable $created_at
 */
class MessageSortant extends Model
{
    use AppartientAuGroupeOuAUneEntite;

    public const EN_ATTENTE = 'en_attente';

    public const ENVOYE = 'envoye';

    public const ECHEC = 'echec';

    /** Plus de nouvelle tentative : l'erreur doit être corrigée. */
    public const ABANDONNE = 'abandonne';

    /** POR-05 : retenu, le plafond mensuel de SMS de l'établissement est atteint. */
    public const PLAFOND = 'plafond';

    /** D21 : courrier papier en attente d'impression (famille sans adresse e-mail). */
    public const A_IMPRIMER = 'a_imprimer';

    public const IMPRIME = 'imprime';

    public const CANAL_COURRIER = 'courrier';

    /** S2-08 : lien WhatsApp ouvert par un utilisateur ; l'envoi réel n'est pas vérifiable. */
    public const CANAL_WHATSAPP = 'whatsapp';

    public const PREPARE = 'prepare';

    /**
     * Place du secret dans le texte (mot de passe temporaire des nouveaux accès, 17/12/2026) : le
     * texte gardé en base porte ce marqueur, jamais le mot de passe lui-même.
     */
    public const MARQUEUR_SECRET = '{mot_de_passe}';

    protected $table = 'messages_sortants';

    /**
     * Texte montré dans les journaux (Phase 2, module 8) : les liens d'activation et de nouveau mot
     * de passe y sont masqués, sinon qui consulte le journal pourrait les utiliser à la place du
     * destinataire. Le message envoyé, lui, garde le lien complet. Le mot de passe temporaire n'y
     * figure jamais (MARQUEUR_SECRET).
     */
    public function contenuAffichable(): string
    {
        $texte = (string) preg_replace('#/(activation|mot-de-passe)/[A-Za-z0-9]{48}#', '/$1/••••••', (string) $this->contenu);

        return str_replace(self::MARQUEUR_SECRET, '••••••', $texte);
    }

    /** Le texte tel qu'il part : le secret, gardé chiffré à part, prend la place de son marqueur. */
    public function texteAEnvoyer(): string
    {
        return $this->secret === null ? (string) $this->contenu : str_replace(self::MARQUEUR_SECRET, $this->secret, (string) $this->contenu);
    }

    protected $fillable = [
        'entite_id', 'canal', 'destinataire', 'sujet', 'contenu', 'secret', 'piece_jointe', 'piece_jointe_nom', 'nb_sms', 'statut', 'tentatives',
        'derniere_erreur', 'ref_fournisseur', 'origine_type', 'origine_id', 'envoye_le', 'prepare_par',
    ];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'envoye_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
