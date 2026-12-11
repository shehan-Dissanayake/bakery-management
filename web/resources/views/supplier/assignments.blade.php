@extends('layouts.internal')

@section('title', 'Supplier assignments')
@section('page-title', 'Supplier assignments')

@section('content')
    <section class="portal-stack" aria-label="Your assignments">
        @forelse ($assignments as $assignment)
            <article class="procurement-card">
                <div class="procurement-card__heading">
                    <div>
                        <div>Assignment #{{ $assignment->id }}</div>
                        <h2>{{ $assignment->name }} · {{ $assignment->weight_grams + 0 }} g</h2>
                    </div>
                    <span class="procurement-badge" data-state="{{ $assignment->status }}">{{ ucfirst(strtolower(str_replace('_', ' ', $assignment->status))) }}</span>
                </div>
                <dl class="procurement-metrics">
                    <div><dt>Quantity</dt><dd>{{ $assignment->quantity }} units</dd></div>
                    <div><dt>Agreed purchase value</dt><dd>{{ \App\Support\PriceAmount::display($assignment->quantity * \App\Support\PriceAmount::minor((string) $assignment->agreed_unit_cost) ) }}<br><small>Rs. {{ number_format((float) $assignment->agreed_unit_cost, 2) }} per unit@if ($assignment->pricing_method === 'NEGOTIATED') · Special agreed price@endif</small></dd></div>
                    <div><dt>Receiving outlet</dt><dd>{{ $assignment->outlet_name }}</dd></div>
                    <div><dt>Delivery deadline</dt><dd>{{ $assignment->required_on }}</dd></div>
                </dl>
                @if ($assignment->status === 'ASSIGNED')
                    <form method="POST" action="{{ route('supplier.assignments.start', $assignment->id) }}">
                        @csrf
                        <button class="portal-button">Start production</button>
                    </form>
                @endif
            </article>
        @empty
            <p>No supplier assignments yet.</p>
        @endforelse
        {{ $assignments->links() }}
    </section>
@endsection
