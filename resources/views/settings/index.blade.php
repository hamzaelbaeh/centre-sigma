@extends('layouts.app')
@section('title',__('Paramètres'))
@section('content')
<div class="page-head"><div><h1>{{ __('Paramètres') }}</h1></div></div>
<div class="grid grid-2">
<form class="card" method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" id="settingsForm">@csrf
<div class="form-group"><label>{{ __('Nom établissement') }} <span class="req">*</span></label><input class="form-input" style="width:100%" name="nom_etablissement" id="nom_etab" value="{{ old('nom_etablissement',$settings->nom_etablissement) }}" required></div>
<div class="form-group"><label>{{ __('Sous-titre') }}</label><input class="form-input" style="width:100%" name="sous_titre" id="sous_titre" value="{{ old('sous_titre',$settings->sous_titre) }}"></div>
<div class="form-group"><label>{{ __('Adresse') }}</label><input class="form-input" style="width:100%" name="adresse" value="{{ old('adresse',$settings->adresse) }}"></div>
<div class="form-row"><div class="form-group"><label>{{ __('Téléphone') }}</label><input class="form-input" style="width:100%" name="telephone" value="{{ old('telephone',$settings->telephone) }}"></div>
<div class="form-group"><label>{{ __('Email') }}</label><input class="form-input" style="width:100%" type="email" name="email" value="{{ old('email',$settings->email) }}"></div></div>
<div class="form-group"><label>{{ __('Logo (PNG/JPG/GIF/WebP — max 2Mo)') }}</label><input class="form-input" style="width:100%" type="file" name="logo" accept=".png,.jpg,.jpeg,.gif,.webp"></div>
<div class="form-row"><div class="form-group"><label>{{ __('Couleur principale') }}</label><input class="form-input" style="width:100%" type="color" name="couleur_principale" id="c_gold" value="{{ $settings->couleur_principale }}"></div>
<div class="form-group"><label>{{ __('Couleur barre latérale') }}</label><input class="form-input" style="width:100%" type="color" name="couleur_sidebar" id="c_side" value="{{ $settings->couleur_sidebar }}"></div></div>
<div class="actions">
<button class="btn btn-gold" type="submit">{{ __('Enregistrer') }}</button>
<a class="btn btn-ghost" href="{{ route('settings.index') }}">{{ __('Annuler') }}</a>
</div>
</form>
<div>
<div class="card" id="previewSidebar" style="background:{{ $settings->couleur_sidebar }};color:#fff;min-height:280px">
<div style="display:flex;gap:10px;align-items:center;margin-bottom:16px">
<div id="prevLogo" style="width:40px;height:40px;border-radius:10px;background:{{ $settings->couleur_principale }};color:#081f52;display:flex;align-items:center;justify-content:center;font-weight:800">N</div>
<div><strong id="prevNom">{{ $settings->nom_etablissement }}</strong><div class="muted" id="prevSous" style="color:#93c5fd">{{ $settings->sous_titre }}</div></div>
</div>
<div id="prevActive" style="background:{{ $settings->couleur_principale }};color:#081f52;padding:10px;border-radius:10px;font-weight:700;margin-bottom:8px">{{ __('Tableau de bord') }}</div>
<div style="color:#93c5fd;padding:8px">{{ __('Élèves') }}</div>
<div style="color:#93c5fd;padding:8px">{{ __('Paiements') }}</div>
<p class="muted" style="color:#94a3b8;margin-top:20px">Live sidebar preview</p>
</div>
@if($settings->logo)
<form method="POST" action="{{ route('settings.logo') }}" style="margin-top:10px">@csrf @method('DELETE')<button class="btn btn-danger" type="submit">{{ __('Supprimer Logo') }}</button></form>
@endif
</div>
</div>
@php $waT = \App\Services\WhatsApp::templates(); @endphp
<form class="card" method="POST" action="{{ route('settings.whatsapp') }}" style="margin-top:16px">@csrf
<h3>{{ __('Messages WhatsApp aux parents') }}</h3>
<p class="muted" style="margin:4px 0 12px">{{ __('Mots remplacés automatiquement') }} : <span dir="rtl">{المركز} {التلميذ} {المبلغ} {الشهر} {التاريخ} {المادة}</span> — <span dir="ltr">{centre} {eleve} {montant} {mois} {date} {matiere}</span>. {{ __("Laissez un message vide pour revenir au texte d'origine.") }}</p>
<div class="grid grid-2">
@foreach(['unpaid_ar' => __('Rappel de paiement — darija'), 'unpaid_fr' => __('Rappel de paiement — français'), 'absence_ar' => __('Absence — darija'), 'absence_fr' => __('Absence — français')] as $k => $lbl)
<div class="form-group"><label>{{ $lbl }}</label><textarea class="form-input" style="width:100%;min-height:130px" name="{{ $k }}" dir="{{ str_ends_with($k, '_ar') ? 'rtl' : 'ltr' }}">{{ old($k, $waT[$k]) }}</textarea></div>
@endforeach
</div>
<div class="actions"><button class="btn btn-gold" type="submit">{{ __('Enregistrer les messages') }}</button></div>
</form>
@endsection
@push('scripts')
<script src="{{ asset('js/settings.js') }}"></script>
@endpush
