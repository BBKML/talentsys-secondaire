@extends('layouts.portail')
@section('titre', 'Mon profil')
@section('contenu')
    @php
        $champ = 'h-11 rounded-champ border border-trait-fort bg-white px-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none';
        $secondaire = 'inline-flex min-h-11 w-fit items-center gap-2 rounded-champ border border-trait-fort bg-white px-4 font-semibold text-texte shadow-pose hover:bg-survol';
    @endphp
    <div class="entete-portail flex flex-col gap-1">
        <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em]">Mon profil</h1>
        <p class="text-courant text-texte-2">Votre photo et vos coordonnées. Votre nom est tenu par l’établissement : pour le corriger, adressez-vous au secrétariat.</p>
    </div>

    <section class="flex flex-col gap-4 rounded-panneau border border-trait bg-white p-5 shadow-pose sm:flex-row sm:items-center">
        <x-ui.avatar :utilisateur="$compte" taille="size-24" texte="text-chiffre" />
        <div class="flex min-w-0 flex-1 flex-col gap-3">
            <div class="flex flex-col gap-0.5">
                <h2 class="text-intertitre leading-7 font-semibold">{{ $compte->nomComplet() }}</h2>
                <p class="text-sm text-texte-2">{{ $pourEleve ? 'Élève' : 'Parent' }}{{ $compte->derniere_connexion_le ? ' · dernière connexion le '.$compte->derniere_connexion_le->translatedFormat('d F Y à H:i') : '' }}</p>
            </div>
            <form method="post" action="{{ route('portail.profil.photo') }}" enctype="multipart/form-data" class="flex flex-col gap-2">
                @csrf
                <label class="flex flex-col gap-1.5 text-courant">
                    <span class="font-medium">{{ $compte->photo_chemin ? 'Changer la photo' : 'Ajouter une photo' }}</span>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required class="text-courant file:mr-3 file:min-h-10 file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:font-medium">
                    <span class="text-sm text-texte-2">JPEG, PNG ou WebP, 8 Mo au plus. Recadrée en carré, {{ $compte->eleve_id ? 'elle s’affiche dans votre espace et, tant que l’établissement n’a pas pris votre photo officielle (celle de vos documents), partout où vous figurez, pour le personnel et pour vos parents' : 'elle apparaît partout où vous figurez pour le personnel de l’établissement (fiche de votre enfant, annuaire des parents)' }}.</span>
                </label>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="{{ $secondaire }}"><x-ui.icone nom="appareil-photo" taille="size-5" />Enregistrer la photo</button>
                </div>
            </form>
            @if ($compte->photo_chemin)
                <form method="post" action="{{ route('portail.profil.photo.retirer') }}">
                    @csrf
                    <button type="submit" class="text-courant font-medium text-texte-2 underline hover:text-texte">Retirer la photo</button>
                </form>
            @endif
        </div>
    </section>

    <form method="post" action="{{ route('portail.profil.coordonnees') }}" class="flex flex-col gap-4 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        @csrf
        <div class="flex flex-col gap-0.5">
            <h2 class="text-intertitre leading-7 font-semibold">Coordonnées</h2>
            <p class="text-sm text-texte-2">{{ $pourEleve ? 'Vous vous connectez avec votre matricule ; un téléphone ou un e-mail permet de retrouver votre mot de passe.' : 'Votre numéro sert à vous connecter et à recevoir les messages de l’établissement.' }}</p>
        </div>
        <div class="grid gap-4 md:grid-cols-2">
            <label class="flex flex-col gap-1.5 text-courant">
                <span class="font-medium">Téléphone{{ $pourEleve ? ' (facultatif)' : '' }}</span>
                <input type="tel" name="telephone" inputmode="tel" autocomplete="tel" value="{{ old('telephone', $telephone) }}" placeholder="07 07 12 34 56" class="{{ $champ }}">
            </label>
            <label class="flex flex-col gap-1.5 text-courant">
                <span class="font-medium">Adresse e-mail (facultatif)</span>
                <input type="email" name="email" autocomplete="email" value="{{ old('email', $compte->email) }}" placeholder="nom@exemple.ci" class="{{ $champ }}">
            </label>
            <label class="flex flex-col gap-1.5 text-courant">
                <span class="font-medium">Mot de passe actuel</span>
                <input type="password" name="mot_de_passe" autocomplete="current-password" required class="{{ $champ }}">
                <span class="text-sm text-texte-2">Demandé pour protéger votre compte.</span>
            </label>
        </div>
        <button type="submit" class="inline-flex min-h-11 w-fit items-center rounded-champ border border-encre-600 bg-encre-600 px-4 font-semibold text-white shadow-pose hover:bg-encre-700">Enregistrer</button>
    </form>

    <section class="flex flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        <h2 class="text-intertitre leading-7 font-semibold">Sécurité</h2>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('mot-de-passe') }}" class="{{ $secondaire }} no-underline"><x-ui.icone nom="cle" taille="size-5" />Changer le mot de passe</a>
        </div>
    </section>
@endsection
