@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
<div class="alert alert-danger" role="alert" id="renewError" @if(empty($ErrorMsg)) hidden @endif>{{ $ErrorMsg ?? '' }}</div>
<div class="card">
  <div class="card-body">
  <form id="batchRenew" action="mulitrenew?action=batchrenew" method="post" data-renew-form>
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
                        <select class="form-control cycles"  name="cycles[{{ $item['id'] ?? '' }}]">
                         @foreach(($item['allow_billingcycle'] ?? []) as $bill)
                          <option value="{{ $bill['billingcycle'] ?? '' }}" {{ (($item['billingcycle'] ?? null)==($bill['billingcycle'] ?? null)) ? (' selected') : '' }}>￥{{ $bill['amount'] ?? '' }}/{{ $bill['billingcycle_zh'] ?? '' }}</option>
                          @endforeach
                        </select>
                        <small class="text-success" data-line-discount hidden></small>
                      </td>

                  </tr>
                  @endforeach
 
                  
              </tbody>
          </table>
      </div>

      

      <div class="mt-3">
          @include('theme::partials.renew-promo', ['renewCurrency' => $MultiRenew['currency'] ?? []])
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
@include('theme::partials.page-script', ['qrScript' => 'qruser-renew-promo'])
@endsection
