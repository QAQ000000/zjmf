@if(($CustomDepot['AlertGG'] ?? null) == '1')
<div class="app-expense-alert">
  <span class="app-expense-alert__decoration">
    <i class="app-expense-icon app-expense-icon-infoblue" role="img" aria-label="infoblue"></i>
  </span>
  <div class="app-expense-alert__info">{{ $Setting['company_name'] ?? '' }}公告
    <br>
    <strong>
      <b>{{ $CustomDepot['GG'] ?? '' }}</b>
    </strong>
  </div>
</div>
@endif
