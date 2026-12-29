@extends('layouts.app')
@section('title',__('Fiche élève'))
@section('content')
@if(session('receipt_new'))
<div class="card" style="margin-bottom:14px;border:2px solid #16a34a">
 <strong>{{ __('Le reçu d\'inscription (PDF, A4) est prêt.') }}</strong>
 <div class="actions" style="margin-top:10px;justify-content:flex-start">
  <a class="btn btn-gold" href="{{ route('students.receipt',$student) }}" target="_blank" rel="noopener">{{ __('Imprimer (ouvrir le PDF)') }}</a>
  <a class="btn btn-outline" href="{{ route('students.receipt.download',$student) }}">{{ __('Télécharger le PDF') }}</a>
 </div>
</div>
@endif
@include('students.partials.info')

@include('students.partials.months')

@include('parents.partials.children-modal')
@endsection
