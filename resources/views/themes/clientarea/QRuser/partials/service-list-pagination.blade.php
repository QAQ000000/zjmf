<div class="table-pagination">
    <div class="table-pageinfo mr-2">
        <span>{{ $Lang['common'] ?? '' }} {{ $Total ?? '' }} {{ $Lang['strips'] ?? '' }}</span>
        <span class="mx-2">
            {{ $Lang['each_page'] ?? '' }}<select name="" id="limitSel">
                <option value="10" @selected(($Limit ?? 20) == 10)>10</option>
                <option value="15" @selected(($Limit ?? 20) == 15)>15</option>
                <option value="20" @selected(($Limit ?? 20) == 20)>20</option>
                <option value="50" @selected(($Limit ?? 20) == 50)>50</option>
                <option value="100" @selected(($Limit ?? 20) == 100)>100</option>
            </select>
            {{ $Lang['strips'] ?? '' }}</span>
    </div>
    <ul class="pagination pagination-sm">
        {{ $Pages ?? '' }}</ul>
</div>
