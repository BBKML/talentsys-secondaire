@extends('pdf.documents.officiel')
@section('corps')
    {{-- Une page : interligne et marges resserrés depuis l'ajout des frais et du portail (25/12/2026). --}}
    <div class="compact">
    <table style="width: 100%; border-collapse: collapse; font-size: 10.5pt;">
        <tr>
            {{-- Sans photo, un cadre à remplir à la main : le bloc d'identité reste aligné (critique du 20/12/2026). --}}
            <td style="width: 82pt; vertical-align: top;">
                @if ($photo)
                    <img src="{{ $photo }}" alt="" style="width: 70pt; height: 88pt;">
                @else
                    <div style="width: 68pt; height: 86pt; border: 0.75pt dashed #8f98a6; color: #6b7587; font-size: 8.5pt; text-align: center; line-height: 86pt;">Photo</div>
                @endif
            </td>
            <td style="vertical-align: top;">
                <div style="font-size: 14pt; font-weight: 700;">{{ $eleve->nom }} {{ $eleve->prenoms }}</div>
                <div>{{ $eleve->sexe === 'F' ? 'Née' : 'Né' }} le {{ $eleve->date_naissance->format('d/m/Y') }}@if ($eleve->lieu_naissance) à {{ $eleve->lieu_naissance }}@endif · {{ $eleve->nationalite }}</div>
                <div>Matricule {{ $eleve->matricule }}@if ($eleve->matricule_national) · matricule national {{ $eleve->matricule_national }}@endif</div>
                <div style="margin-top: 6pt;">Classe <strong>{{ $inscription->classe->nom }}</strong> · {{ $inscription->type->libelle() }} n° {{ $inscription->numero }} du {{ $inscription->date_inscription->format('d/m/Y') }}</div>
                <div>{{ $inscription->statut_affectation->libelle() }} · {{ $inscription->regime->libelle() }}@if ($inscription->redoublant) · redoublant{{ $eleve->sexe === 'F' ? 'e' : '' }}@endif @if ($inscription->options->isNotEmpty()) · {{ $inscription->options->pluck('libelle')->implode(', ') }}@endif</div>
            </td>
        </tr>
    </table>

    <h3 style="font-size: 11.5pt; margin: 8pt 0 3pt;">Responsables</h3>
    <table style="width: 100%; border-collapse: collapse; font-size: 10pt;">
        @foreach ($responsables as $responsabilite)
            <tr>
                <td style="padding: 2pt 0; border-bottom: 0.5pt solid #cdd2da;"><strong>{{ $responsabilite->tuteur->nomComplet() }}</strong> · {{ $responsabilite->lien->libelle() }}@if ($responsabilite->contact_prioritaire) · contact prioritaire @endif @if ($responsabilite->responsable_financier) · responsable financier @endif</td>
                <td style="width: 26%; padding: 2pt 0 2pt 8pt; border-bottom: 0.5pt solid #cdd2da; white-space: nowrap;">{{ \App\Domaine\Comptes\Support\Telephone::formater($responsabilite->tuteur->telephone) }}</td>
            </tr>
        @endforeach
    </table>

    <h3 style="font-size: 11.5pt; margin: 8pt 0 3pt;">Pièces du dossier</h3>
    <table style="width: 100%; border-collapse: collapse; font-size: 10pt;">
        @foreach ($pieces->chunk(2) as $paire)
            <tr>
                @foreach ($paire as $ligne)
                    <td style="width: 32%; padding: 2pt 0; border-bottom: 0.5pt solid #e3e6eb;">{{ $ligne['piece']->libelle }}</td>
                    <td style="width: 18%; padding: 2pt 8pt 2pt 4pt; border-bottom: 0.5pt solid #e3e6eb; color: {{ $ligne['fournie'] ? '#1e7a4c' : '#8a5a00' }};">{{ $ligne['fournie'] ? 'reçue le '.$ligne['fournie']->recue_le->format('d/m/Y') : 'à fournir' }}</td>
                @endforeach
                @if ($paire->count() === 1)<td colspan="2" style="border-bottom: 0.5pt solid #e3e6eb;"></td>@endif
            </tr>
        @endforeach
    </table>

    {{-- Frais de l'année à régler (25/12/2026) : montant après remise, payé, reste ; échéances sous chaque frais. --}}
    @if ($frais && $frais['obligations']->where('etat.value', 'active')->isNotEmpty())
        <div style="page-break-inside: avoid;">
        <h3 style="font-size: 11.5pt; margin: 8pt 0 3pt;">Frais de l'année {{ $annee->libelle }}</h3>
        <table style="width: 100%; border-collapse: collapse; font-size: 10pt;">
            <tr style="font-weight: 600;">
                <td style="padding: 3pt 0; border-bottom: 0.75pt solid #8f98a6;">Frais</td>
                <td style="width: 18%; padding: 3pt 0; border-bottom: 0.75pt solid #8f98a6; text-align: right;">Montant</td>
                <td style="width: 18%; padding: 3pt 0; border-bottom: 0.75pt solid #8f98a6; text-align: right;">Payé</td>
                <td style="width: 18%; padding: 3pt 0; border-bottom: 0.75pt solid #8f98a6; text-align: right;">Reste à payer</td>
            </tr>
            @foreach ($frais['obligations']->where('etat.value', 'active') as $obligation)
                @php
                    $echeances = $obligation->echeances->where('etat.value', '!=', 'annulee')->sortBy('ordre');
                @endphp
                <tr>
                    <td style="padding: 2pt 0 1pt; border-top: 0.5pt solid #cdd2da;">
                        <strong>{{ $obligation->libelle }}</strong>
                        @if ($echeances->count() === 1)<span class="discret" style="font-size: 9pt;"> · avant le {{ $echeances->first()->date_limite->format('d/m/Y') }}</span>@endif
                        @if ($obligation->montant_remise > 0)<span class="discret" style="font-size: 9pt;"> · après remise de {{ \App\Domaine\Socle\Support\Montant::formater($obligation->montant_remise) }}</span>@endif
                    </td>
                    <td style="padding: 2pt 0 1pt; border-top: 0.5pt solid #cdd2da; text-align: right;">{{ \App\Domaine\Socle\Support\Montant::formater($obligation->montantNet()) }}</td>
                    <td style="padding: 2pt 0 1pt; border-top: 0.5pt solid #cdd2da; text-align: right;">{{ \App\Domaine\Socle\Support\Montant::formater((int) $echeances->sum('montant_regle')) }}</td>
                    <td style="padding: 2pt 0 1pt; border-top: 0.5pt solid #cdd2da; text-align: right; font-weight: 600;">{{ \App\Domaine\Socle\Support\Montant::formater((int) $echeances->sum(fn ($e) => $e->reste())) }}</td>
                </tr>
                @if ($echeances->count() > 1)
                    <tr>
                        <td colspan="4" class="discret" style="padding: 0 0 3pt 10pt; font-size: 9pt;">
                            Tranches :
                            @foreach ($echeances as $echeance)
                                {{ \App\Domaine\Socle\Support\Montant::formater($echeance->montant) }} avant le {{ $echeance->date_limite->format('d/m/Y') }}@if ($echeance->reste() === 0) (payé)@endif{{ $loop->last ? '' : ' · ' }}
                            @endforeach
                        </td>
                    </tr>
                @endif
            @endforeach
            <tr style="font-weight: 700;">
                <td style="padding: 4pt 0; border-top: 0.75pt solid #8f98a6;">Total</td>
                <td style="padding: 4pt 0; border-top: 0.75pt solid #8f98a6; text-align: right;">{{ \App\Domaine\Socle\Support\Montant::formater($frais['du']) }}</td>
                <td style="padding: 4pt 0; border-top: 0.75pt solid #8f98a6; text-align: right;">{{ \App\Domaine\Socle\Support\Montant::formater($frais['regle']) }}</td>
                <td style="padding: 4pt 0; border-top: 0.75pt solid #8f98a6; text-align: right;">{{ \App\Domaine\Socle\Support\Montant::formater($frais['reste']) }}</td>
            </tr>
        </table>
        <p style="margin: 4pt 0 0; font-size: 10pt;">
            @if ($resteFraisInscription > 0)
                <strong>Inscription à confirmer :</strong> elle est confirmée dès le paiement du frais d'inscription ({{ \App\Domaine\Socle\Support\Montant::formater($resteFraisInscription) }}) à la caisse. Le certificat de scolarité et la carte scolaire sont délivrés après ce paiement.
            @else
                <strong>Inscription confirmée.</strong> Les paiements se font à la caisse de l'établissement, contre un reçu.
            @endif
        </p>
        </div>
    @endif

    {{-- « Fait le » et les signatures ne se séparent pas d'une page à l'autre. --}}
    <table style="width: 100%; margin-top: 6pt; border-collapse: collapse; font-size: 10pt; page-break-inside: avoid;"><tr>
        <td colspan="2" style="padding: 0 0 4pt;">{{ \App\Domaine\Socle\Support\Redaction::faitLe($entite, $le) }}</td>
    </tr><tr>
        <td style="width: 50%; text-align: center; vertical-align: top;">
            <div style="font-weight: 600;">Le responsable de l'élève</div>
            <div class="discret">Signature</div>
        </td>
        <td style="width: 50%; text-align: center; vertical-align: top;">
            @include('pdf.partiels.signature', ['signature' => $signature ?? null, 'cachet' => null, 'titre' => 'Le secrétariat', 'nom' => '', 'hauteur' => 34])
        </td>
    </tr></table>

    {{-- Accès au portail (25/12/2026) : une ligne par compte ; les codes (élève, parent sans e-mail)
         en coupons à découper, sur l'exemplaire remis à l'inscription seulement. Le parent avec
         une adresse e-mail reçoit son accès par e-mail : jamais de code sur papier pour lui. --}}
    @if ($portail !== [])
        <div style="page-break-inside: avoid;">
        <h3 style="font-size: 11.5pt; margin: 8pt 0 3pt;">Accès au portail</h3>
        <table style="width: 100%; border-collapse: collapse; font-size: 10pt;">
            @foreach ($portail as $acces)
                <tr>
                    <td style="padding: 2pt 0; border-bottom: 0.5pt solid #cdd2da;">{{ $acces['qui'] }}</td>
                    <td style="width: 32%; padding: 2pt 0 2pt 8pt; border-bottom: 0.5pt solid #cdd2da;"><span class="discret">{{ ucfirst($acces['type']) }} :</span> <strong>{{ $acces['identifiant'] }}</strong></td>
                    <td style="width: 38%; padding: 2pt 0 2pt 8pt; border-bottom: 0.5pt solid #cdd2da;" class="discret">
                        <span style="font-size: 9pt;">{{ isset($codes[$acces['cle']]) ? 'Code provisoire sur le coupon ci-dessous' : $acces['etat'] }}</span>
                    </td>
                </tr>
            @endforeach
        </table>
        <p class="discret" style="margin: 3pt 0 0; font-size: 9pt;">Adresse du portail : {{ $adressePortail }}</p>
        @if ($coupons !== [])
            <p class="discret" style="margin: 8pt 0 0; font-size: 9pt;">À découper : remettez à l’élève son coupon{{ count($coupons) > 1 ? ', et au parent le sien' : '' }}. Le code provisoire ne sert qu’une fois : il se change à la première connexion. En cas d’oubli, le secrétariat en donne un nouveau.</p>
            <table style="width: 100%; border-collapse: collapse; margin-top: 2pt;">
                @foreach ($coupons as $coupon)
                    <tr style="page-break-inside: avoid;">
                        @include('pdf.portail.partiels.coupon', ['coupon' => $coupon, 'adresse' => $adressePortail])
                    </tr>
                @endforeach
                <tr><td style="border-top: 1px dashed #8a94a6;"></td></tr>
            </table>
        @endif
        </div>
    @endif
    </div>
@endsection
