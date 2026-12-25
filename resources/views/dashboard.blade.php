@extends('layouts.app')

@section('title', 'Dashboard')
@section('content')
    <h1 class="text-2xl font-semibold">Welcome, {{ auth()->user()->name }}</h1>
    <p class="mt-2 text-slate-600">Your roles: {{ auth()->user()->roles->pluck('name')->join(', ') }}</p>
    <a href="{{ route('rfqs.index') }}" class="mt-4 inline-block rounded border border-slate-300 bg-slate-50 px-3 py-2 text-sm font-medium">View RFQs</a>
@endsection
