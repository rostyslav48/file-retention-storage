@props(['extension'])

@php
    $type = App\Enums\FileType::tryFrom(strtolower((string) $extension));
    $label = mb_strtoupper((string) $extension);
@endphp

{{-- Decorative: the file name next to it already carries the extension. --}}
<span {{ $attributes->class([
    'eph-ficon',
    "eph-ficon--{$type?->value}" => $type !== null,
    'eph-ficon--long' => mb_strlen($label) > 3,
]) }} aria-hidden="true">{{ $label }}</span>
