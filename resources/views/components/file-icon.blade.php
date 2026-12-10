@props(['extension'])

@php
    $type = App\Enums\FileType::tryFrom(strtolower((string) $extension));
@endphp

{{-- Decorative: the file name next to it already carries the extension. --}}
<span {{ $attributes->class(['eph-ficon', "eph-ficon--{$type?->value}" => $type !== null]) }} aria-hidden="true">{{ strtoupper((string) $extension) }}</span>
