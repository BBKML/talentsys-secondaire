@extends('errors.layout')
@section('code', '500')
@section('titre', 'Une erreur est survenue')
@section('texte', 'L’opération n’a pas abouti. Réessayez ; si le problème persiste, prévenez l’administrateur en indiquant l’heure : '.now()->format('d/m/Y à H:i').'.')
