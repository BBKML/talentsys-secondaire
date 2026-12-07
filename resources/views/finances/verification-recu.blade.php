<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Vérification du reçu {{ $recu->numero_recu }}</title>
    @include('layouts.icone-onglet')
    <style>
        body { margin: 0; padding: 32px 16px; background: #f3f4f6; color: #172033; font: 16px/1.5 Arial, sans-serif; }
        main { max-width: 520px; margin: auto; padding: 28px; border: 1px solid #dfe3e8; border-radius: 10px; background: #fff; }
        h1 { margin-top: 0; font-size: 22px; }
        dl { display: grid; grid-template-columns: 1fr auto; gap: 12px; }
        dt { color: #586477; } dd { margin: 0; text-align: right; font-weight: 600; }
        .valid { color: #167447; } .cancelled { color: #9c2f35; }
    </style>
</head>
<body>
    <main>
        <h1>Vérification du reçu</h1>
        <p class="{{ $recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Valide ? 'valid' : 'cancelled' }}">
            {{ $recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Valide ? 'Reçu valide' : 'Reçu annulé' }}
        </p>
        <dl>
            <dt>Établissement</dt><dd>{{ $recu->entite->nom }}</dd>
            <dt>Numéro</dt><dd>{{ $recu->numero_recu }}</dd>
            <dt>Date</dt><dd>{{ $recu->encaisse_le->format('d/m/Y H:i') }}</dd>
            <dt>Montant enregistré</dt><dd>{{ \App\Domaine\Socle\Support\Montant::formater($recu->montant) }}</dd>
            <dt>Mode</dt><dd>{{ $recu->modePaiement->libelle }}</dd>
        </dl>
    </main>
</body>
</html>
