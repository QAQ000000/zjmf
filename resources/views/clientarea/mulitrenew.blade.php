@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
@if($ErrorMsg)
    @include('clientarea.error.alert', ['value' => ($ErrorMsg ?? '')])
@endif()
<div class="card">
  <div class="card-body">
  <form action="mulitrenew?action=batchrenew" method="post" onsubmit="checkSubmit()">
      <div class="table-responsive">
        
          <table class="table table-centered mb-0 table-nowrap">
              <thead class="thead-light">
                  <tr>
                      <th>{{ (($Lang['product'] ?? null) ?? null) }}</th>
                      <th>IP</th>
                      <th>{{ (($Lang['current_due_time'] ?? null) ?? null) }}</th>
                      <th>{{ (($Lang['expiration_renewal'] ?? null) ?? null) }}</th>
                      <th>{{ (($Lang['renewal_period'] ?? null) ?? null) }}</th>
                  </tr>
              </thead>
              <tbody>
                  @foreach((($MultiRenew['hosts'] ?? null) ?? []) as $index=>$item)
                  <tr  >
                      <td>{{ (($item['name'] ?? null) ?? null) }}</td>
                      <td>{{ (($item['dedicatedip'] ?? null) ?? null) }}</td>
                      <td >{{ date('Y-m-d H:i', is_numeric((($item['nextduedate'] ?? null) ?? null)) ? (int)(($item['nextduedate'] ?? null) ?? null) : (int)strtotime((string)(($item['nextduedate'] ?? null) ?? null))) }}</td>
                      <td class="nextduedate_renew">{{ date('Y-m-d H:i', is_numeric((($item['nextduedate_renew'] ?? null) ?? null)) ? (int)(($item['nextduedate_renew'] ?? null) ?? null) : (int)strtotime((string)(($item['nextduedate_renew'] ?? null) ?? null))) }}</td>
                      <td>
                        <input type="hidden" class="hostid" name="host_ids[{{ ($index ?? null) }}]" value="{{ (($item['id'] ?? null) ?? null) }}"/>
                        <select class="form-control cycles"  name="cycles[{{ (($item['id'] ?? null) ?? null) }}]" onchange="changeCycle()">
                         @foreach((($item['allow_billingcycle'] ?? null) ?? []) as $bill)
                          <option value="{{ (($bill['billingcycle'] ?? null) ?? null) }}" @if(($item['billingcycle'] ?? null)==($bill['billingcycle'] ?? null)) selected{{ '' }}@endif()>￥{{ (($bill['amount'] ?? null) ?? null) }}/{{ (($bill['billingcycle_zh'] ?? null) ?? null) }}</option>
                          @endforeach()
                        </select>
                      </td>
                      <!--<td class="saleproducts">￥{{ (($item['saleproducts'] ?? null) ?? null) }}</td>!-->
                  </tr>
                  @endforeach()
 
                  
              </tbody>
          </table>
      </div>

      

      <div class="row mt-4">
          <div class="col-sm-6 ">
               <button class="btn btn-primary col-sm-4 mr-1 xfSubmit" type="submit">{{ (($Lang['immediate_renewal'] ?? null) ?? null) }}</button>
               <button class="btn btn-outline-light col-sm-4 goBack" type="button">{{ (($Lang['return'] ?? null) ?? null) }}</button>
          </div> <!-- end col -->
          <div class="col-sm-6">
              <div class="text-sm-right">{{ (($Lang['total'] ?? null) ?? null) }}: <span class="text-primary font-size-24 total">{{ (($MultiRenew['currency']['prefix'] ?? null) ?? null) }}<span class="total">{{ (($MultiRenew['total'] ?? null) ?? null) }}</span>{{ (($MultiRenew['currency']['suffix'] ?? null) ?? null) }}</span></div>
          </div> 
      </div> <!-- end row-->
  </form>
  </div>
</div>
<script src="@themeAsset('assets/libs/moment/moment.js', '/', 'default')?v={{ ($Ver ?? null) }}"></script>
<script>

$(function(){
  if(location.href.indexOf("host_ids")==-1){
    $(".xfSubmit,.goBack").attr("disabled","disabled")
    history.go(-1);
  }
  $(".goBack").click(function(){
    $(this).attr("disabled","disabled").css('color','#999');
    $(".xfSubmit").attr("disabled","disabled");
    history.back();
  })
})
 
  function checkSubmit() {
    $(".xfSubmit").attr("disabled","disabled");
    $(".goBack").attr("disabled","disabled").css('color','#999');
  }
 function changeCycle(){
    var formdata = $('form').serialize()

   
   $.ajax({
     type: "POST",
     url:"/host/batchrenewpage",
     data: formdata,
     success(data){
       if(data.status!=200){
         return
       }else{
         data.data.hosts.forEach((item,index)=>{
           $('.nextduedate_renew').eq(index).text(moment(item.nextduedate_renew*1000).format('YYYY-MM-DD HH:mm'))
           $('.saleproducts').eq(index).text('￥'+item.saleproducts)
         })
         $('.total').text(data.data.total)
       }
     }
   })
 }


</script>


@endsection
