@php
    // Customer text stays plain: no Markdown, pipes or line breaks in cells.
    $plain = fn (string $value): string => preg_replace('/([\\\\`*_{}\[\]()#+\-.!|<>~])/', '\\\\$1', $value) ?? '';
    $cell = fn (string $value): string => e($plain(str_replace(['|', "\r", "\n"], ['/', ' ', ' '], $value)));
@endphp
<x-mail::message>
# {{ $heading }}

{{ $intro }}

<x-mail::table>
| | |
|:--|:--|
{!! collect($rows)->map(fn (string $value, string $label): string => '| '.$label.' | '.$cell($value).' |')->implode("\n") !!}
</x-mail::table>

<x-mail::button :url="$url">
Open in admin
</x-mail::button>

Ride Pakistan
</x-mail::message>
