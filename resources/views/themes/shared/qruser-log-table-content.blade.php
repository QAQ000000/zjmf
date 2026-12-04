<thead class="bg-light">
<tr>
<!--<th class="pointer" prop="description">
<span>{{ $Lang['operation_details'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>-->
<th>
<span>{{ $Lang['operation_details'] ?? '' }}</span>
</th>
<th class="pointer" prop="create_time">
<span>{{ $Lang['operation_time'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<!--<th class="pointer" prop="ipaddr">
<span>{{ $Lang['ip_address'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>-->
<th>
<span>{{ $Lang['ip_address'] ?? '' }}</span>
</th>
<!--<th class="pointer" prop="user">
<span>{{ $Lang['operator'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>-->
<th>
<span>{{ $Lang['operator'] ?? '' }}</span>
</th>
</tr>
</thead>
<tbody>
@foreach($logRows as $row)
@php
    $time = $row['create_time'] ?? null;
    $timestamp = is_numeric($time) ? (int) $time : (int) strtotime((string) $time);
@endphp
<tr>
@if($logKind === 'api')
<td class="d-flex">@include('theme::partials.api-log-description', ['log' => $row])</td>
@elseif($logKind === 'login')
<td>{{ $row['description'] ?? '' }}</td>
@else
<td class="d-flex">{{ $row['description'] ?? '' }}</td>
@endif
<td>{{ date($logKind === 'login' ? 'Y-m-d H:i:s' : 'Y-m-d H:i', $timestamp) }}</td>
<td>{{ $row['ipaddr'] ?? '' }}</td>
<td>{{ $row['user'] ?? '' }}</td>
</tr>
@endforeach
</tbody>
