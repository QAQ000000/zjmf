@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
<div class="alert alert-danger" role="alert" id="renewError" @if(empty($ErrorMsg)) hidden @endif>{{ $ErrorMsg ?? '' }}</div>
<div class="card">
  <div class="card-body">
  <form id="batchRenew" action="mulitrenew?action=batchrenew" method="post" onsubmit="return checkSubmit()">
      <input type="hidden" name="renewal_form_id" value="{{ $RenewalFormId ?? '' }}">
      <div class="table-responsive">
        
          <table class="table table-centered mb-0 table-nowrap">
              <thead class="thead-light">
                  <tr>
                      <th>{{ $Lang['product'] ?? '' }}</th>
                      <th>IP</th>
                      <th>{{ $Lang['current_due_time'] ?? '' }}</th>
                      <th>{{ $Lang['expiration_renewal'] ?? '' }}</th>
                      <th>{{ $Lang['renewal_period'] ?? '' }}</th>
                  </tr>
              </thead>
              <tbody>
                  @foreach(($MultiRenew['hosts'] ?? []) as $index=>$item)
                  <tr  >
                      <td>{{ $item['name'] ?? '' }}</td>
                      <td>{{ $item['dedicatedip'] ?? '' }}</td>
                      <td >{{ date('Y-m-d H:i', is_numeric(($item['nextduedate'] ?? null)) ? (int)($item['nextduedate'] ?? null) : (int)strtotime((string)($item['nextduedate'] ?? null))) }}</td>
                      <td class="nextduedate_renew">{{ date('Y-m-d H:i', is_numeric(($item['nextduedate_renew'] ?? null)) ? (int)($item['nextduedate_renew'] ?? null) : (int)strtotime((string)($item['nextduedate_renew'] ?? null))) }}</td>
                      <td>
                        <input type="hidden" class="hostid" name="host_ids[{{ $index ?? '' }}]" value="{{ $item['id'] ?? '' }}"/>
                        <select class="form-control cycles"  name="cycles[{{ $item['id'] ?? '' }}]" onchange="changeCycle()">
                         @foreach(($item['allow_billingcycle'] ?? []) as $bill)
                          <option value="{{ $bill['billingcycle'] ?? '' }}" {{ (($item['billingcycle'] ?? null)==($bill['billingcycle'] ?? null)) ? (' selected') : '' }}>￥{{ $bill['amount'] ?? '' }}/{{ $bill['billingcycle_zh'] ?? '' }}</option>
                          @endforeach
                        </select>
                      </td>
                      <!--<td class="saleproducts">￥{{ $item['saleproducts'] ?? '' }}</td>!-->
                  </tr>
                  @endforeach
 
                  
              </tbody>
          </table>
      </div>

      

      <div class="row mt-4">
          <div class="col-sm-6 ">
               <button class="btn btn-primary col-sm-4 mr-1 xfSubmit" type="submit" @disabled(empty($MultiRenew['hosts']))>{{ $Lang['immediate_renewal'] ?? '' }}</button>
               <button class="btn btn-outline-light col-sm-4 goBack" type="button">{{ $Lang['return'] ?? '' }}</button>
          </div> <!-- end col -->
          <div class="col-sm-6">
              <div class="text-sm-right">{{ $Lang['total'] ?? '' }}: <span class="text-primary font-size-24 total">{{ $MultiRenew['currency']['prefix'] ?? '' }}<span class="renewAmount">{{ $MultiRenew['total'] ?? '' }}</span>{{ $MultiRenew['currency']['suffix'] ?? '' }}</span></div>
          </div> 
      </div> <!-- end row-->
  </form>
  </div>
</div>
<script src="@themeAsset('assets/legacy-default/libs/moment/moment.js')?v={{ $Ver ?? '' }}"></script>
<script>

  const renewForm = document.getElementById('batchRenew');
  const submitRenewal = renewForm.querySelector('.xfSubmit');
  const renewError = document.getElementById('renewError');
  let pendingQuote = null;

  renewForm.querySelector('.goBack').onclick = () => history.back();
  window.addEventListener('pageshow', function (event) {
    if (event.persisted && !pendingQuote) {
      submitRenewal.disabled = !renewForm.querySelector('.hostid') || renewForm.dataset.quoteFailed === '1';
    }
  });

  function checkSubmit() {
    if (submitRenewal.disabled) return false;
    submitRenewal.disabled = true;
    return true;
  }

  function changeCycle() {
    if (pendingQuote) pendingQuote.abort();
    submitRenewal.disabled = true;
    renewError.hidden = true;
    pendingQuote = $.ajax({
      type: 'POST', url: '/host/batchrenewpage', data: $(renewForm).serialize(), dataType: 'json', timeout: 15000
    }).done(function (response) {
      if (response.status != 200 || !response.data?.hosts?.length) {
        showQuoteError(response.msg);
        return;
      }
      response.data.hosts.forEach(item => {
        const cycle = renewForm.elements['cycles[' + item.id + ']'];
        cycle.closest('tr').querySelector('.nextduedate_renew').textContent = moment(item.nextduedate_renew * 1000).format('YYYY-MM-DD HH:mm');
      });
      renewForm.querySelector('.renewAmount').textContent = response.data.total;
      delete renewForm.dataset.quoteFailed;
      submitRenewal.disabled = false;
    }).fail(function (_, status) {
      if (status !== 'abort') showQuoteError();
    }).always(function () {
      pendingQuote = null;
    });
  }

  function showQuoteError(message) {
    renewForm.dataset.quoteFailed = '1';
    renewError.textContent = message || '报价失败，请重新选择周期或刷新页面';
    renewError.hidden = false;
  }
</script>
@endsection
