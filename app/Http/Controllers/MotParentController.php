<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\VieScolaire\Modeles\MotParent;
use App\Domaine\VieScolaire\Services\MotsParents;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MotParentController extends Controller
{
    public function imprimer(int $eleve, int $mot, Request $requete, MotsParents $mots, EntiteCourante $entite): Response
    {
        $auteur = $requete->user();
        abort_unless($auteur instanceof User, 403);
        $document = $entite->pour($entite->pourSaisie(), function () use ($eleve, $mot, $mots, $auteur) {
            $inscription = Inscription::query()->actives()->where('eleve_id', $eleve)->firstOrFail();
            $message = MotParent::query()->where('inscription_id', $inscription->id)->findOrFail($mot);

            return $mots->pdf($message, $auteur);
        });

        return response($document, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="mot-aux-parents-'.$mot.'.pdf"',
        ]);
    }
}
