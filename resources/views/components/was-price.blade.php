{{-- The normal price of something on promotion, crossed out: <x-was-price :minor="1500000" />. Nothing when null. --}}
@props(['minor' => null])
@if ($minor !== null)<s {{ $attributes->class('whitespace-nowrap') }}><span class="sr-only">Normal price: </span><x-money :minor="$minor" /></s>@endif
