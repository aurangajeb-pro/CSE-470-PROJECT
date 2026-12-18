@extends('layouts.app')

@section('title', 'Dashboard')
@section('content')
    <h1 class="text-2xl font-semibold">Welcome, {{ auth()->user()->name }}</h1>
    <p class="mt-2 text-slate-600">Your roles: {{ auth()->user()->roles->pluck('name')->join(', ') }}</p>
@endsection
