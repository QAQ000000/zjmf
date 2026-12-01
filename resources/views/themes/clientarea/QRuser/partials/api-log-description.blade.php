@forelse($log['description_parts'] ?? [] as $part)
    @php
        $href = match ($part['resource'] ?? '') {
            'invoice', 'order', 'transaction' => '/billing',
            'user' => '/details',
            'host' => '/servicedetail?id='.rawurlencode($part['id'] ?? ''),
            'ticket' => '/viewticket?tid='.rawurlencode($part['id'] ?? ''),
            default => null,
        };
    @endphp
    @if($href !== null && ($part['type'] ?? '') === 'reference')
        <a class="el-link el-link--primary is-underline" href="{{ $href }}"><span>{{ $part['text'] ?? '' }}</span></a>
    @else
        {{ $part['text'] ?? '' }}
    @endif
@empty
    {{ html_entity_decode($log['description'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') }}
@endforelse
