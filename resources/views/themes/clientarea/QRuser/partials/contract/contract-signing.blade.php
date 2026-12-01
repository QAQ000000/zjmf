<!-- 签订合同弹窗 -->
  <div class="modal fade" id="signContract" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
aria-hidden="true">
<div class="signContract-modal-dialog modal-dialog modal-dialog-centered" role="document">
  <div class="modal-content">
<div class="modal-header" style="border-color: #fff;">
  <h5 class="modal-title" id="customTitle"></h5>
  <button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
  </button>
</div>
<div class="modal-body" id="qdhtBody" style="max-height: 600px;overflow-y: auto;">
  <div class="content_html">
<div style="text-align:center;margin-bottom:30px;">
  <h3 class="content_title"></h3>
</div>
<div class="contractfirstParty">
  <!--<div class="contractfirstPartyDiv">
<div style="font-weight: 600;">甲方：<span class="party_institutions"></span></div>
<div>地址：<span class="party_addr"></span></div>
<div>联系人：<span class="party_username"></span></div>
<div>联系电话：<span class="party_phone"></span></div>
<div>联系邮箱：<span class="party_email"></span></div>
  </div>
  <div class="contractfirstPartyDiv contractfirstPartyDivTwo">
  <div style="font-weight: 600;">乙方：<span class="party_b_institutions"></span></div>
  <div>地址：<span class="party_b_addr"></span></div>
  <div>联系人：<span class="party_b_username"></span></div>
  <div>联系电话：<span class="party_b_phone"></span></div>
  <div>联系邮箱：<span class="party_b_email"></span></div>
  </div>-->

  <table border="0" cellspacing="0" cellpadding="7" style="width: 100%;">
<thead>
<tr>
<td align="left" style="width: 50%">甲方：<span class="party_institutions"></span></td>
<td align="left" style="width: 50%">乙方：<span class="party_b_institutions"></span></td>
</tr>
<tr>
<td align="left" style="width: 50%">地址：<span class="party_addr"></span></td>
<td align="left" style="width: 50%">地址：<span class="party_b_addr"></span></td>
</tr>
<tr>
<td align="left" style="width: 50%">联系人：<span class="party_username"></span></td>
<td align="left" style="width: 50%">联系人：<span class="party_b_username"></span></td>
</tr>
<tr>
<td align="left" style="width: 50%">联系电话：<span class="party_phone"></span></td>
<td align="left" style="width: 50%">联系电话：<span class="party_b_phone"></span></td>
</tr>
<tr>
<td align="left" style="width: 50%">联系邮箱：<span class="party_email"></span></td>
<td align="left" style="width: 50%">联系邮箱：<span class="party_b_email"></span></td>
</tr>
</thead>
</table>
</div>
<div class="modal-body" id="signContractContent">
</div>
<div class="contractfirstParty">
  <table border="0" cellspacing="0" cellpadding="7" style="width: 100%;">
  <thead>
  <tr>
  <td align="left" style="width: 50%">甲方：<span class="party_institutions"></span></td>
  <td align="left" style="width: 50%">乙方：<span class="party_b_institutions"></span></td>
  </tr>
  <tr>
  <td align="left" style="width: 50%">（签章）</td>
  <td align="left" style="width: 50%">（签章）</td>
  </tr>
  <tr>
  <td align="left" style="width: 50%" class="time-add">时间：&nbsp;&nbsp;&nbsp;年&nbsp;&nbsp;&nbsp;月&nbsp;&nbsp;&nbsp;日</td>
  <td align="left" style="width: 50%" class="time-add">时间：&nbsp;&nbsp;&nbsp;年&nbsp;&nbsp;&nbsp;月&nbsp;&nbsp;&nbsp;日</td>
  </tr>
  </thead>
  </table>
</div>
  </div>
  <div class="enclosure">
<h5>附件</h5>
<div style="width:100%;font-weight: 600;text-align: center;">服务清单</div>
<div class="cost">费用总计：<span class="fj_amount"></span></div>
<div style="max-width: 100%;overflow-x: auto;">
  <div>
<table class="table table-bordered">
  <thead>
<tr>
  <th>序号</th>
  <th>订单号</th>
  <th>产品名称</th>
  <th>产品详情</th>
  <th>数量</th>
  <th>单价</th>
  <th>服务期限</th>
  <th>费用</th>
</tr>
  </thead>
  <tbody>
<tr>
  <td>1</td>
  <td class="fj_ordernum"></td>
  <td class="fj_name"></td>
  <td class="fj_description"></td>
  <td>1</td>
  <td class="fj_amount"></td>
  <td class="fj_nextduedate"></td>
  <td class="fj_amount"></td>
</tr>
  </tbody>
</table>
  </div>
</div>
  </div>
</div>
<div class="modal-footer justify-content-center">
  <button type="button" style="width:100px;" class="btn btn-primary" id="signcontractSub" data-toggle="modal"
data-target="#autographDialog">签订合同</button>
  <button type="button" style="width:100px;" class="btn btn-outline-light" data-dismiss="modal">关闭</button>
</div>
  </div>
</div>
  </div>
