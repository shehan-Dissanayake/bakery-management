@props(['status'])

<span @class(['portal-status', 'portal-status--order-'.strtolower($status)])>{{ $status }}</span>
