<div class="mb-1 configPanel" id="upgradeIns" style="display: none;">
    <p class="table-title">实例升级 <span class="backToList"  onclick='backToList()'>&lt; 返回</span></p>

    <div class="upgrade-content">
        <p class="content-label">规格：</p>
        <div class="content-value">
            <div class="content-search">
                      <select class="form-control mb-2" id="search_cpu">
                    <option value="全部CPU">全部CPU</option>
                </select>
                <select class="form-control mb-2" id="search_memory">
                    <option value="全部内存">全部内存</option>
                </select>
            </div>
            <div class="table-responsive">
                <table class="table mb-0 instance_list">
                    <thead class="thead-light">
                    <tr>
                        <th style="width:10%;text-align: center;"></th>
                        <th style="width:30%">名称</th>
                        <th style="width:30%">CPU（核）</th>
                        <th style="width:30%">内存（GB）</th>
                    </tr>
                    </thead>
                    <tbody class="J_tbody">
                    </tbody>
                </table>
                <!--为空-->
                <div class="empty">
                    <p>您目前没有可升级的配置，可以联系管理员~</p>
                </div>
            </div>
        </div>
    </div>
    <div class="kky_tip mt-1">
        <p>升级须知</p>
        <p>1. 支付完成后，需要重启实例，实例规格的变更才会生效。</p>
        <p>2. 重启实例，需要通过控制台操作，其他重启实例的方式无效。</p>
    </div>
    <p class="table-title">价格总览</p>
    <div class="price-pannel">
        <div class="f14">
            <p><b>已选配置：</b></p>
            <p>规格：<span id="selectText">-</span></p>
            <p class="f16"><b>费用总计：<span class="required">￥<span id="total_price">0.00</span></span></b></p>
        </div>
        <button type="button" class="btn btn-primary waves-effect waves-light" id="upgradeInsBuyBtn">立即升级</button>
    </div>
</div>
<script>
  // 进入升级实例
  //#region
  let instance_list = []
  let origin_instance_list = []
  let upgradeInsParams = {
      cpu_num: "",
      memory: "",
      id:'',//选中的实例id
      config_id:'',
      index:0,
      text:"",
      price:0
  }
  let searchParams = {
      cpu_num: "",
      memory: ""
  }//搜索的实例
  let cpu_list = [] //CPU组
  let memory_list = []//内存组
  let origin_memIns_list = []
  $('#upgradeInsBtn').click(function () {
      $('.configPanel').hide();
      $('#upgradeIns').fadeIn();
      // 初始化
      instance_list = []
      origin_instance_list = []
      upgradeInsParams = {
          cpu_num: "",
          memory: "",
          id:'',//选中的实例id
          config_id:'',
          index:0,
          text:"",
          price:0
      }
      searchParams = {
          cpu_num: "",
          memory: ""
      }//搜索的实例
      cpu_list = [] //CPU组
      memory_list = []//内存组
      origin_memIns_list = []
      // 获取配置
      getInsUpgradeList()
  });



  function getInsUpgradeList(){
    try {
      let data='id='+ product_id + "&func=upgradeConfig&type=upgrade_ins"
      $.ajax({
          type:"post",
          url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
          data:data,
          success:function(res){
              if(res.status==200){
                  //成功
                  if(!res.data && !res.data.length) return

                  // 过滤小的实例
                  cpu_list = res.data.filter(item=>{
                      if(item.cpu_num==config_options.cpu_num){
                          item.memory = item.memory.filter(item=>{return Number(item.memory)!=Number(config_options.memory)})
                      }//过滤当前配置
                      item.memory = item.memory.filter(item=>{return Number(item.memory)>=Number(config_options.memory)})
                      return Number(item.cpu_num)>=Number(config_options.cpu_num) && item.memory.length
                  });


                  instance_list = cpu_list.flatMap(cpuGroup =>
                      cpuGroup.memory.map(mem => ({
                      cpu_config_id: cpuGroup.config_id,
                      cpu_id: cpuGroup.id,
                      cpu_option_name: cpuGroup.option_name,
                      cpu_num: cpuGroup.cpu_num,
                      ...mem
                      }))
                  );
                  origin_instance_list = instance_list

                  let htmlStr=""
                  instance_list.forEach((item,index)=>{
                      htmlStr+=
                      '<tr data-index="' + index + '">' +
                      getShowTableHtml(item) +
                      '</tr>'
                  })
                  $('.instance_list tbody').html(htmlStr)
                  isEmpty()

                  cpu_list.unshift({cpu_num:"全部CPU",option_name:"全部CPU"})
                  $("#search_cpu").html(getOptionsHtml(cpu_list,'cpu_num'))

                  if(instance_list.length){
                      selectIns(instance_list[0].id,0)
                  }else{
                      $('#upgradeInsBuyBtn').attr("disabled",true);
                  }

                  upInsFuncBind()
              }else{
                  Swal.fire("", res.msg, "error");
                  $('#upgradeInsBuyBtn').attr("disabled",true);
                  isEmpty()
              }
          }
      })
    } catch (err) {
    }
  }

  function upInsFuncBind(){
      //cpu改变
      $('#search_cpu').change(function(){
          $('#search_memory').val("全部内存")
          memory_list = []
          if($('#search_cpu').val()==='全部CPU'){
              instance_list=origin_instance_list
          }else{
              cpu_list.map(item => {
                  if(item.cpu_num == $('#search_cpu').val()){
                      memory_list = [...item.memory]
                  }
              })
              instance_list = origin_instance_list?.filter(item=>{
                  return $('#search_cpu').val()==item.cpu_num
              })
              origin_memIns_list=instance_list
          }

          memory_list.unshift({memory:"全部内存",option_name:"全部内存"})
          $("#search_memory").html(getOptionsHtml(memory_list,'memory'))

          let htmlStr=""
          instance_list.forEach((item,index)=>{
              htmlStr+=
              '<tr data-index="' + index + '">' +
              getShowTableHtml(item) +
              '</tr>'
          })
          $('.instance_list tbody').html(htmlStr)
          isEmpty()
          instance_list.forEach((item,index)=>{
              if(item.id===upgradeInsParams.id){
                  selectIns(item.id,index)
              }
          })
      })

      // 内存改变
      $('#search_memory').change(function(){
          if($('#search_memory').val()==='全部内存'){
              instance_list=origin_memIns_list
          }else{
              instance_list = origin_memIns_list?.filter(item=>{
                  return $('#search_memory').val()==item.memory
              })
          }

          let htmlStr=""
          instance_list.forEach((item,index)=>{
              htmlStr+=
              '<tr data-index="' + index + '">' +
              getShowTableHtml(item) +
              '</tr>'
          })
          $('.instance_list tbody').html(htmlStr)
          isEmpty()
          instance_list.forEach((item,index)=>{
              if(item.id===upgradeInsParams.id){
                  selectIns(item.id,index)
              }
          })
      })

      $('.instance_list tbody').on('click','tr',function(){
          selectIns(instance_list[$(this).data('index')].id,$(this).data('index'))
      })
  }

  function getOptionsHtml(arr,valueKey = 'value') {
      let optionsHtml = ""
      if(arr.length){
          for (let i = 0; i < arr.length; i++) {
              optionsHtml = optionsHtml +
                  '<option value="' + arr[i][valueKey] + '">' + arr[i].option_name + '</option>'
          }
      }else{
          optionsHtml='<li style="text-align: center;color: #a6abb8;">暂无数据</li>'
      }

      return optionsHtml
  }

  // 展示规则html
  function getShowTableHtml(data) {
      var template =
          '<td style="width:10%;text-align: center;" class="ins-radio">' +
          '<input class="ck_ins_select" type="radio" autocomplete="off" name="ins-radio" data-id="'+data.id+'"/>' +
          '</td>' +
          '<td style="width:30%">' +
          (data.cpu_option_name + data.option_name || '-') +
          '</td>' +
          '<td style="width:30%">' +
          (data.cpu_num || '-') +
          '</td>' +
          '<td style="width:30%">' +
          (data.memory || '-') +
          '</td>'
      return template
  }

  // 选择实例
  function selectIns(id,index) {
      upgradeInsParams.id=id//选中的实例id
      upgradeInsParams.index=index
      upgradeInsParams.text=instance_list[index].cpu_num+'核'+instance_list[index].memory+'G'

      $('.instance_list tbody tr').children('.ins-radio').children('input').attr('checked',false)
      $('.instance_list tbody tr').eq(upgradeInsParams.index).children('.ins-radio').children('input').attr('checked',true)

      $('#selectText').html(upgradeInsParams.text)
      upgradeInsParams.cpu_config_id = instance_list[index].cpu_config_id//选中的实例config_id
      upgradeInsParams.cpu_id = instance_list[index].cpu_id//选中的实例config_id
      upgradeInsParams.config_id = instance_list[index].config_id//选中的实例config_id
      upgradeInsParams.cpu_num = instance_list[index].cpu_num
      upgradeInsParams.memory = instance_list[index].memory
      getPrice()
      $('#upgradeInsBuyBtn').attr("disabled",false);
  }

  // 表格是否为空
  function isEmpty() {
      if (!$('.instance_list tbody').find('tr').length) {
          $('.empty').fadeIn()
      } else {
          $('.empty').hide()
      }
  }

  // 获取价格及折扣
  function getPrice(){
      let data='id='+ product_id + "&func=upgradePrice&type=upgrade_ins&config_options["+upgradeInsParams.config_id+"]="+ +upgradeInsParams.id+"&config_options["+upgradeInsParams.cpu_config_id+"]="+ +upgradeInsParams.cpu_id
      $.ajax({
          type:"post",
          url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
          data:data,
          success:function(res){
              if  (res.status == 200){
                  upgradeInsParams.price = res.data.price || 0
                  $('#total_price').html(Number(upgradeInsParams.price).toFixed(2))
                  $('#upgradeInsBuyBtn').attr("disabled",false);
              }else{
                  $('#upgradeInsBuyBtn').attr("disabled",true);
                  Swal.fire('',res.msg||res.message, "info");
              }
          }
      })
  }

  $('#upgradeInsBuyBtn').on('click',function (){
      let data='id='+ product_id + "&func=upgradeInsOrder&type=upgrade_ins&config_options["+upgradeInsParams.config_id+"]="+ +upgradeInsParams.id+"&config_options["+upgradeInsParams.cpu_config_id+"]="+ +upgradeInsParams.cpu_id
      $.ajax({
          type:"post",
          url:"{!! \App\Services\Theme\ThemeOutput::jsFragment(($MODULE_CUSTOM_API ?? null)) !!}",
          data:data,
          success: function (res) {
              if (res.status == 200) {
                  Swal.fire('',res.msg, "success").then((isConfirm) => {
                      window.location.href="/viewbilling?id="+res.data.invoiceid
                  });
              } else {
                  Swal.fire('',res.msg||res.message, "info");
              }
          },
          error: function (res) {
              Swal.fire('',res.msg||res.message, "info");
          }
      });
  })
  //#endregion

</script>
