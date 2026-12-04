<?php

namespace App\Domaine\Communication\Sms;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pilote générique pour une API HTTP de fournisseur : URL, méthode, en-têtes et
 * corps sont paramétrés (config talensys.general.sms.http), sans code à écrire.
 */
final class PiloteHttp implements PasserelleSms
{
    /** @param  array<string, mixed>  $config */
    public function __construct(private readonly array $config, private readonly string $expediteur) {}

    public function envoyer(string $numero, string $texte): ?string
    {
        $url = (string) ($this->config['url'] ?? '');
        if ($url === '') {
            throw new RuntimeException('Passerelle SMS : l’adresse de l’API (TALENSYS_SMS_HTTP_URL) n’est pas renseignée.');
        }

        $entetes = json_decode((string) ($this->config['entetes'] ?? '{}'), true) ?: [];
        $modele = json_decode((string) ($this->config['corps'] ?? '{}'), true);
        if (! is_array($modele)) {
            throw new RuntimeException('Passerelle SMS : le corps de requête (TALENSYS_SMS_HTTP_CORPS) n’est pas un JSON valide.');
        }

        $corps = $this->remplir($modele, ['{numero}' => $numero, '{message}' => $texte, '{expediteur}' => $this->expediteur]);
        $methode = strtolower((string) ($this->config['methode'] ?? 'post'));

        $reponse = Http::withHeaders($entetes)->acceptJson()->timeout(15)->{$methode}($url, $corps);

        if (! $reponse->successful()) {
            throw new RuntimeException("Le fournisseur SMS a répondu {$reponse->status()} : ".mb_substr($reponse->body(), 0, 300));
        }

        $cle = $this->config['reference'] ?? null;

        return $cle ? (string) data_get($reponse->json(), $cle) : null;
    }

    public function description(): string
    {
        return 'Fournisseur SMS par API : '.parse_url((string) ($this->config['url'] ?? ''), PHP_URL_HOST);
    }

    /**
     * @param  array<mixed>  $modele
     * @param  array<string, string>  $valeurs
     * @return array<mixed>
     */
    private function remplir(array $modele, array $valeurs): array
    {
        return array_map(fn ($valeur) => is_array($valeur) ? $this->remplir($valeur, $valeurs) : (is_string($valeur) ? strtr($valeur, $valeurs) : $valeur), $modele);
    }
}
