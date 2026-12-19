@php
    $sectionClasses = ['zj-section'];
    if (!empty($plans['surface'])) $sectionClasses[] = 'zj-section--surface';
@endphp
<section class="{{ implode(' ', $sectionClasses) }}"@if(!empty($plans['id'])) id="{{ $plans['id'] }}"@endif>
    <div class="zj-wrap">
@if(!empty($plans['title']))
        <div class="zj-section-head">
@if(!empty($plans['eyebrow']))
            <span class="zj-eyebrow">{{ $plans['eyebrow'] }}</span>
@endif
            <h2 class="zj-section-title">{{ $plans['title'] }}</h2>
@if(!empty($plans['subtitle']))
            <p class="zj-section-sub">{{ $plans['subtitle'] }}</p>
@endif
        </div>
@endif
        <div class="zj-table-wrap">
            <table class="zj-table zj-table--plans">
                <thead>
                    <tr>
@foreach($plans['columns'] as $column)
                        <th scope="col">{{ $column }}</th>
@endforeach
                    </tr>
                </thead>
                <tbody>
@foreach(($plans['rows'] ?? []) as $row)
                    <tr>
                        <td>
                            <div class="zj-table__plan">
                                <strong>{{ $row['name'] ?? '' }}</strong>
@if(!empty($row['badge']))
                                <small>{{ $row['badge'] }}</small>
@endif
@if(!empty($row['note']))
                                <small>{{ $row['note'] }}</small>
@endif
                            </div>
                        </td>
@foreach(($row['values'] ?? []) as $value)
                        <td>{{ $value }}</td>
@endforeach
                        <td><span class="zj-table__price">{{ $row['price'] ?? '' }}@if(!empty($row['unit'])) <small>{{ $row['unit'] }}</small>@endif</span></td>
                        <td><a class="zj-btn zj-btn--primary" href="{{ $row['href'] ?? '/cart' }}">{{ $row['cta'] ?? '立即订购' }}</a></td>
                    </tr>
@endforeach
                </tbody>
            </table>
        </div>
@if(!empty($plans['note']))
        <p class="zj-table-note">{{ $plans['note'] }}</p>
@endif
    </div>
</section>
