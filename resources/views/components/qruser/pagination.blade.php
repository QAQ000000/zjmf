@props(['pages' => ''])

<ul {{ $attributes->class(['pagination', 'pagination-sm', 'qr-pagination']) }}>
    {{ $pages }}
</ul>
