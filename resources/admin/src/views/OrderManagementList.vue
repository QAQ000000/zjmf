<template>
<div class="custom-tabs">
  <el-tabs v-model="activeName">
    <el-tab-pane label="订单" name="first">
      <OrderDetail v-if='"first" == activeName'></OrderDetail>
    </el-tab-pane>
    <el-tab-pane label="续费订单" name="second">
      <RenewOrder v-if='"second" == activeName'></RenewOrder>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<legacy-template index="1">
<div class="mt-10">
  <h2>订单管理列表</h2>
  <div class="mb-20 list_header">
    <div>
      <el-button size="small" @click="showSearchArea = !showSearchArea">{{ showSearchArea ? "收起搜索" : "高级搜索" }}</el-button>
    </div>
  </div>
  <transition name="el-zoom-in-top">
    <el-form v-if="showSearchArea" ref="elForm" class="mt-20 mb-20 unfold-search" inline="" :model="search" label-width="100px">
      <el-form-item label="订单ID">
        <el-input :style='{   width: "200px" }' size="small" placeholder="请输入订单id" clearable="" @keyup.enter.native="searchHandeClick" v-model="search.id"></el-input>
      </el-form-item>
      <el-form-item label="商品名称/主机名">
        <el-input :style='{   width: "200px" }' size="small" placeholder="请输入商品名称/主机名" clearable="" @keyup.enter.native="searchHandeClick" v-model="search.name"></el-input>
      </el-form-item>
      <el-form-item label="订单状态">
        <el-select :style='{   width: "200px" }' size="small" placeholder="请选择订单状态" clearable="" v-model="search.order_status">
          <el-option v-for="(t, r) in orderStatus" :key="r" :label="t.name" :value="r">
            <span :style="{   color: t.color }">{{ t.name }}</span>
          </el-option>
        </el-select>
      </el-form-item>
      <el-form-item label="订单类型">
        <el-select :style='{   width: "200px" }' size="small" placeholder="请选择订单类型" clearable="" v-model="search.order_type">
          <el-option v-for="(e, t) in orderType" :key="t" :label="e" :value="t"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item label="金额">
        <el-input :style='{   width: "200px" }' size="small" placeholder="请输入金额" clearable="" v-model="search.amount"></el-input>
      </el-form-item>
      <el-form-item label="订购时间" prop="time">
        <el-date-picker :style='{   width: "350px" }' size="small" type="datetimerange" value-format="timestamp" start-placeholder="开始时间" end-placeholder="结束时间" range-separator="~" clearable="" @change="dateSelectChange" v-model="searchTime"></el-date-picker>
      </el-form-item>
      <el-form-item label=" ">
        <el-button size="mini" type="primary" icon="el-icon-search" :loading="tableLoading" @click="handleSearch">搜索</el-button>
        <el-button size="mini" icon="el-icon-delete" :loading="tableLoading" @click="handleDelete">清空</el-button>
      </el-form-item>
    </el-form>
  </transition>
  <el-table v-loading="tableLoading" :data="tableList" border="">
    <el-table-column prop="id" label="ID" width="80px" align="center">
      <template slot-scope="{ row: r }">
        <router-link v-if="r.local_id" :to='{   path: "/order-detail",   query: {     id: r.local_id   } }'>
          <el-link>{{ r.id }}</el-link>
        </router-link>
        <span v-else>{{ r.id }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="active_type" label="商品" width="200" align="center">
      <template slot-scope="{ row: r }">
        <el-popover v-if="r.name" placement="top-start" trigger="hover">
          <el-form label-position="right" label-width="68px">
            <el-form-item style="margin: 0 !important" label="商品名称:">
              <span>{{ r.name }}</span>
            </el-form-item>
            <el-form-item style="margin: 0 !important" label="主机名:">&#32;{{ r.domain }}&#32;</el-form-item>
          </el-form>
          <div slot="reference">
            <div v-if="r.hosts[0]">
              <el-link v-if="r.local_uid &amp;&amp; r.local_hostid" :href='"#/customer-view/product-innerpage??id=" + r.local_uid + "&amp;hid=" + r.local_hostid'>{{ r.local_name }}</el-link>
              <span v-else>{{ r.name }}</span>
            </div>
          </div>
        </el-popover>
        <span v-else>-</span>
      </template>
    </el-table-column>
    <el-table-column prop="product_type" label="产品类型" align="center"></el-table-column>
    <el-table-column prop="dedicatedip" label="IP" align="center">
      <template slot-scope="{ row: r }">
        <span v-if="r.dedicatedip">{{ r.dedicatedip }}</span>
        <span v-else>-</span>
      </template>
    </el-table-column>
    <el-table-column prop="supplier_username" label="卖家" align="center"></el-table-column>
    <el-table-column prop="agent_username" label="用户" align="center">
      <template slot-scope="{ row: r }">
        <el-link v-if="r.local_username &amp;&amp; r.local_uid" :href='"#/customer-view/abstract?id=" + r.local_uid'>{{ r.local_username }}</el-link>
        <span v-else>{{ r.local_username }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="active_type" label="订单状态/产品状态" align="center" width="150">
      <template slot-scope="{ row: r }">
        <el-popover v-if='r.order_status &amp;&amp; "退款失败" == r.order_status.name' placement="top-start" title="失败原因" trigger="hover" :content="r.refund_fail_reason">
          <div slot="reference">
            <span v-if="r.order_status" :style="{   color: r.order_status.color }">{{ r.order_status.name }}</span>
          </div>
        </el-popover>
        <div v-else>
          <span v-if="r.order_status" :style="{   color: r.order_status.color }">{{ r.order_status.name }}</span>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="active_type" label="订购时间" align="center" width="150">
      <template slot-scope="t">
        <span>{{ 0 === t.row.create_time ? "-" : $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm:ss") }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="invoice_type_zh" label="订单类型" align="center"></el-table-column>
    <el-table-column prop="active_type" label="金额" align="center" width="120">
      <template slot-scope="{ row: r }">
        <el-popover placement="top-start" trigger="hover">
          <div>
            <p style="margin: 0">相对汇率:<span class="ml-5" style="font-weight: bold">{{ Number(r.current_rate).toFixed(4) }}</span></p>
            <p style="margin: 0">资源池金额:<span class="ml-5" style="font-weight: bold">{{ r.resource_amount }}</span></p>
          </div>
          <span slot="reference">{{ r.local_amount }}</span>
        </el-popover>
      </template>
    </el-table-column>
    <el-table-column label="利润" align="center" width="120">
      <template slot-scope="{ row: r }">
        <div>
          <span>{{ r.local_profit }}</span>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="payment" label="付款方式" align="center"></el-table-column>
    <el-table-column label="操作" width="240">
      <template slot-scope="{ row: r }">
        <el-button v-if='"信用额支付" != r.payment &amp;&amp; "Refunding" != r.status &amp;&amp; "Refunded" != r.status &amp;&amp; r.invoiceid &amp;&amp; 1 == r.allow_refund' type="text" size="small" @click="refund(r)">退款</el-button>
        <el-button v-if="r.r_status" type="text" size="small" @click='$router.push({   path: "refund-detail",   query: {     id: r.invoiceid   } })'>退款详情</el-button>
        <el-button v-if="$valIsNull(r.after_sale.id)" type="text" size="small" @click="applyAftersale(r)">申请售后</el-button>
        <el-button v-else type="text" size="small" @click='$router.push({   path: "aftersale-detail",   query: {     id: r.after_sale.id   } })'>售后详情</el-button>
        <el-button v-if='!($valIsNull(r.after_sale.id) || "Cancelled" == r.after_sale.status)' type="text" size="small" @click="revoke(r)">撤销申请</el-button>
        <el-button v-if="!(1 != r.sign_for_status || r.evaluation_id)" type="text" size="small" @click="handleIsEvaluation(r)">评价</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog title="退款" :visible="DialogVisiable" width="500px" @update:visible="DialogVisiable = $event" @closed="resetForm">
    <el-form ref="refundForm" :model="formData" :rules="rules" label-width="100px">
      <el-row :gutter="15">
        <el-col :xs="24">
          <el-form-item label="订单号：">
            <span>{{ formData.invoiceid }}</span>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item label="商品名称：">
            <span>{{ formData.name }}</span>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item label="退款金额：" prop="amount">
            <el-input :style='{   width: "100%" }' size="small" :placeholder='"" == formData.amount ? "请输入退款金额" : parseFloat(diff_amount) &gt; formData.amount ? "超出" : "请输入退款金额"' v-model="formData.amount"></el-input>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item label="退款原因：" prop="refundReason">
            <el-input :style='{   width: "100%" }' size="small" type="textarea" placeholder="请输入退款原因" v-model="formData.refundReason"></el-input>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="DialogVisiable = false">取消</el-button>
      <el-button size="small" type="primary" :loading="btnloding" @click="submitForm">确定</el-button>
    </div>
  </el-dialog>
  <el-dialog title="申请平台介入" :visible="DialogVisiableTwo" width="500px" @update:visible="DialogVisiableTwo = $event" @closed="resetForm">
    <el-form ref="interventionForm" :model="formData" :rules="rules" label-width="100px">
      <el-row :gutter="15">
        <el-col :xs="24">
          <el-form-item label="订单号：">
            <span>{{ formData.orderNum }}</span>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item label="商品名称：">
            <span>{{ formData.name }}</span>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item label="申请原因：" prop="applyReason">
            <el-input :style='{   width: "100%" }' size="small" type="textarea" placeholder="请输入申请原因" v-model.number="formData.applyReason"></el-input>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item label="上传图片：">
            <el-upload ref="afterUpload" :action="uploadAction" name="image" list-type="picture-card" :with-credentials="true" :on-success="handleUploadSuccessAgent" :on-remove="handleUploadRemovAgent">
              <i class="el-icon-plus"></i>
            </el-upload>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" type="primary" :loading="btnloding" @click="submitFormTwo">确定</el-button>
      <el-button size="small" @click="DialogVisiableTwo = false">取消</el-button>
    </div>
  </el-dialog>
  <el-dialog title="商品评价" :visible="evaluationDialogVisible" width="25%" @update:visible="evaluationDialogVisible = $event" @closed='handleEvaluateDialogVisibleClosed("evaluateRef")'>
    <el-form ref="evaluateRef" size="small" label-width="80px" label-position="top" :model="evaluationForm" :rules="evaluateReles">
      <el-form-item label="店铺名称">
        <span>{{ evaluationForm.supplier_username }}</span>
      </el-form-item>
      <el-form-item label="评价" prop="type">
        <el-radio-group v-model="evaluationForm.type">
          <el-radio label="great">好评</el-radio>
          <el-radio label="middle">中评</el-radio>
          <el-radio label="bad">差评</el-radio>
        </el-radio-group>
      </el-form-item>
      <el-form-item label="综合评价" prop="score">
        <el-rate v-model="evaluationForm.score"></el-rate>
      </el-form-item>
      <el-form-item label="网络质量" prop="netword_score">
        <el-rate v-model="evaluationForm.netword_score"></el-rate>
      </el-form-item>
      <el-form-item label="硬件年限" prop="hardware_score">
        <el-rate v-model="evaluationForm.hardware_score"></el-rate>
      </el-form-item>
      <el-form-item label="评价内容" prop="content">
        <el-input type="textarea" rows="5" maxlength="100" show-word-limit="" v-model="evaluationForm.content"></el-input>
      </el-form-item>
      <el-form-item label="上传图片">
        <el-upload ref="evaluateUpload" :action="uploadAction" name="image" list-type="picture" :with-credentials="true" :on-success="handleUploadSuccessEvaluate" :on-remove="handleUploadRemovEvaluate">
          <el-button size="small" type="primary">点击上传</el-button>
          <div class="el-upload__tip" slot="tip">格式支持PNG、JPG、GIF</div>
        </el-upload>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button type="primary" @click='handleEvaluation("evaluateRef")'>保存</el-button>
      <el-button @click="evaluationDialogVisible = false">取消</el-button>
    </span>
  </el-dialog>
</div>
</legacy-template>

<legacy-template index="2">
<div class="mt-10">
  <el-row>
    <el-col>
      <h2>续费订单管理列表</h2>
    </el-col>
  </el-row>
  <div class="mb-20 list_header">
    <div>
      <el-button size="small" @click="showSearchArea = !showSearchArea">{{ showSearchArea ? "收起搜索" : "高级搜索" }}</el-button>
    </div>
  </div>
  <transition name="el-zoom-in-top">
    <el-form v-if="showSearchArea" ref="elForm" class="mt-20 mb-20 unfold-search" inline="" :model="formData" label-width="100px">
      <el-form-item label="订单ID">
        <el-input :style='{   width: "200px" }' size="small" placeholder="请输入订单id" clearable="" @keyup.enter.native="searchHandeClick" v-model="formData.id"></el-input>
      </el-form-item>
      <el-form-item label="商品名称/主机名">
        <el-input :style='{   width: "200px" }' size="small" placeholder="请输入商品名称/主机名" clearable="" @keyup.enter.native="searchHandeClick" v-model="formData.name"></el-input>
      </el-form-item>
      <el-form-item label="金额">
        <el-input :style='{   width: "200px" }' size="small" placeholder="请输入金额" clearable="" v-model="formData.amount"></el-input>
      </el-form-item>
      <el-form-item label="订购时间" prop="time">
        <el-date-picker :style='{   width: "350px" }' size="small" type="datetimerange" value-format="timestamp" start-placeholder="开始时间" end-placeholder="结束时间" range-separator="~" clearable="" @change="dateSelectChange" v-model="searchTime"></el-date-picker>
      </el-form-item>
      <el-form-item label=" ">
        <el-button size="mini" type="primary" icon="el-icon-search" :loading="tableLoading" @click="handleSearch">搜索</el-button>
        <el-button size="mini" icon="el-icon-delete" :loading="tableLoading" @click="handleDelete">重置</el-button>
      </el-form-item>
    </el-form>
  </transition>
  <el-table v-loading="tableLoading" :data="tableData" border="">
    <el-table-column label="ID" prop="id" width="70" align="center"></el-table-column>
    <el-table-column label="商品" width="200" align="center">
      <template slot-scope="{ row: r }">
        <el-popover v-if="r.name" placement="top-start" trigger="hover">
          <el-form label-position="right" label-width="68px">
            <el-form-item style="margin: 0 !important" label="商品名称:">
              <span>{{ r.name }}</span>
            </el-form-item>
            <el-form-item style="margin: 0 !important" label="主机名:">&#32;{{ r.domain }}&#32;</el-form-item>
          </el-form>
          <div slot="reference">
            <div>
              <el-link v-if="r.local_uid &amp;&amp; r.local_hostid" :href='"#/customer-view/product-innerpage??id=" + r.local_uid + "&amp;hid=" + r.local_hostid'>{{ r.local_name }}</el-link>
              <span v-else>{{ r.name }}</span>
            </div>
          </div>
        </el-popover>
        <span v-else>-</span>
      </template>
    </el-table-column>
    <el-table-column label="产品类型" prop="product_type" align="center"></el-table-column>
    <el-table-column label="IP" prop="dedicatedip" align="center">
      <template slot-scope="{ row: r }">
        <span v-if="r.dedicatedip">{{ r.dedicatedip }}</span>
        <span v-else>-</span>
      </template>
    </el-table-column>
    <el-table-column label="卖家" align="center">
      <template slot-scope="{ row: r }">
        <span>{{ r.supplier_username }}</span>
      </template>
    </el-table-column>
    <el-table-column label="用户" align="center">
      <template slot-scope="{ row: r }">
        <el-link v-if="r.local_username &amp;&amp; r.local_uid" :href='"#/customer-view/abstract?id=" + r.local_uid'>{{ r.local_username }}</el-link>
        <span v-else>{{ r.local_username }}</span>
      </template>
    </el-table-column>
    <el-table-column label="续费时间" align="center">
      <template slot-scope="{ row: r }">
        <span>{{ 0 === r.paid_time ? "-" : $moment(1e3 * r.paid_time).format("YYYY-MM-DD HH:mm:ss") }}</span>
      </template>
    </el-table-column>
    <el-table-column label="金额" prop="amount" align="center">
      <template slot-scope="{ row: r }">
        <el-popover placement="top-start" trigger="hover">
          <div>
            <p style="margin: 0">相对汇率:<span class="ml-5" style="font-weight: bold">{{ Number(r.current_rate).toFixed(4) }}</span></p>
            <p style="margin: 0">资源池金额:<span class="ml-5" style="font-weight: bold">{{ r.resource_amount }}</span></p>
          </div>
          <span slot="reference">{{ r.local_amount }}</span>
        </el-popover>
      </template>
    </el-table-column>
    <el-table-column label="利润" align="center">
      <template slot-scope="{ row: r }">
        <span>{{ r.local_profit }}</span>
      </template>
    </el-table-column>
    <el-table-column label="付款方式" prop="payment" align="center"></el-table-column>
    <el-table-column label="操作">
      <template slot-scope="{ row: r }">
        <el-link v-if="!(1 != r.sign_for_status || r.evaluation_id)" @click="handleIsEvaluation(r)">评价</el-link>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" layout="total, sizes, prev, pager, next, jumper" :disabled="tableLoading" :total="total" :page-size="formData.limit" :current-page="formData.page" :page-sizes="[10, 15, 20, 25, 50, 100]" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
  <el-dialog title="评价" :visible="evaluationDialogVisible" width="30%" @update:visible="evaluationDialogVisible = $event" @closed='handleEvaluateDialogVisibleClosed("evaluateRef")'>
    <el-form ref="evaluateRef" size="small" label-width="80px" label-position="top" :model="evaluationForm" :rules="evaluateReles">
      <el-form-item label="店铺名称">
        <span>{{ evaluationForm.supplier_username }}</span>
      </el-form-item>
      <el-form-item label="评价" prop="type">
        <el-radio-group v-model="evaluationForm.type">
          <el-radio label="great">好评</el-radio>
          <el-radio label="middle">中评</el-radio>
          <el-radio label="bad">差评</el-radio>
        </el-radio-group>
      </el-form-item>
      <el-form-item label="综合评价" prop="score">
        <el-rate v-model="evaluationForm.score"></el-rate>
      </el-form-item>
      <el-form-item label="网络质量" prop="netword_score">
        <el-rate v-model="evaluationForm.netword_score"></el-rate>
      </el-form-item>
      <el-form-item label="硬件年限" prop="hardware_score">
        <el-rate v-model="evaluationForm.hardware_score"></el-rate>
      </el-form-item>
      <el-form-item label="评价内容" prop="content">
        <el-input type="textarea" rows="5" maxlength="100" show-word-limit="" v-model="evaluationForm.content"></el-input>
      </el-form-item>
      <el-form-item label="上传图片">
        <el-upload ref="evaluateUpload" :action="uploadAction" name="image" list-type="picture" :with-credentials="true" :on-success="handleUploadSuccessEvaluate" :on-remove="handleUploadRemovEvaluate">
          <el-button size="small" type="primary">点击上传</el-button>
          <div class="el-upload__tip" slot="tip">格式支持PNG、JPG、GIF</div>
        </el-upload>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button type="primary" @click='handleEvaluation("evaluateRef")'>确 定</el-button>
      <el-button @click="evaluationDialogVisible = false">取 消</el-button>
    </span>
  </el-dialog>
</div>
</legacy-template>

<script>
// Baseline module 6012c in js/orderManagementList~31ecd969.32f8c6b4.js:1:393
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = __adminRender1,
    i = __adminStaticRenderFns1,
    l = (a("c740"), a("b0c0"), a("a9e3"), a("ac1f"), a("841c"), a("4c53"), a("96cf"), a("1da1")),
    s = a("db75"),
    u = {
      data: function () {
        var e = this,
          t = function (t, a, r) {
            a > e.diff_amount && r(new Error("可退款金额不足")), r();
          };
        return {
          uploadAction: this.$baseUrl + "/agent/upload",
          showSearchArea: !1,
          orderStatus: [],
          orderType: [],
          supplier: [],
          searchTime: [],
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            type: "order_type",
            id: void 0,
            name: void 0,
            order_status: void 0,
            order_type: void 0,
            amount: void 0,
            supplier: void 0,
            start_time: void 0,
            end_time: void 0
          },
          searchOptions: [{
            label: "全部",
            value: "all"
          }],
          tableList: [],
          tableLoading: !1,
          total: 0,
          DialogVisiable: !1,
          formData: {
            invoiceid: void 0,
            orderNum: void 0,
            name: void 0,
            amount: void 0,
            subtotal: void 0,
            refundReason: void 0,
            applyReason: void 0,
            agent_img: []
          },
          rules: {
            amount: [{
              required: !0,
              message: "请输入退款金额",
              trigger: "blur"
            }, {
              validator: t,
              trigger: "blur"
            }],
            refundReason: [{
              required: !0,
              message: "请输入退款原因",
              trigger: "blur"
            }],
            applyReason: [{
              required: !0,
              message: "请输入售后原因",
              trigger: "blur"
            }]
          },
          diff_amount: 0,
          DialogVisiableTwo: !1,
          btnloding: !1,
          evaluationDialogVisible: !1,
          evaluationForm: {
            supplier_username: void 0,
            id: void 0,
            content: void 0,
            type: void 0,
            score: void 0,
            netword_score: void 0,
            hardware_score: void 0,
            img: []
          },
          evaluateReles: {
            content: [{
              required: !0,
              message: "请输入评价内容",
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: "请选择评价",
              trigger: "change"
            }],
            score: [{
              required: !0,
              message: "请选择综合评价",
              trigger: "change"
            }],
            netword_score: [{
              required: !0,
              message: "请选择网络质量评价",
              trigger: "change"
            }],
            hardware_score: [{
              required: !0,
              message: "请选择硬件年限评价",
              trigger: "change"
            }]
          }
        };
      },
      mounted: function () {
        this.getData(!0), this.getSearchStatus();
      },
      methods: {
        handleDelete: function () {
          this.search.id = void 0, this.search.name = void 0, this.search.order_status = void 0, this.search.order_type = void 0, this.search.amount = void 0, this.search.supplier = void 0, this.search.start_time = void 0, this.search.end_time = void 0, this.searchTime = [];
        },
        handleSearch: function () {
          for (var e in this.search) this.search[e] || (this.search[e] = void 0);
          this.getData();
        },
        dateSelectChange: function (e) {
          e ? (this.search.start_time = e[0] / 1e3, this.search.end_time = e[1] / 1e3) : (this.search.start_time = void 0, this.search.end_time = void 0);
        },
        getSearchStatus: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(s["v"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", e.$message.error(r.msg));
                case 6:
                  e.orderStatus = r.data.order_status, e.orderType = r.data.order_type, e.supplier = r.data.supplier;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        revoke: function (e) {
          var t = this;
          this.$confirm("是否撤销申请", this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(s["x"])({
              id: e.id
            }).then(function (e) {
              200 == e.data.status ? (t.$message.success(e.data.msg), t.getData()) : t.$message.error(e.data.msg);
            });
          });
        },
        handleUploadRemovAgent: function (e) {
          if (200 !== e.response.status) return this.$message.error(e.msg);
          this.$delete(this.formData.agent_img, this.formData.agent_img.findIndex(function (t) {
            return t == e.response.savename;
          }));
        },
        handleUploadSuccessAgent: function (e) {
          if (200 !== e.status) return this.$message.error(e.msg);
          this.formData.agent_img.push(e.savename);
        },
        submitFormTwo: function () {
          var e = this,
            t = {
              orderid: this.formData.orderNum,
              reason: this.formData.applyReason,
              agent_img: this.formData.agent_img
            };
          this.$refs.interventionForm.validate(function () {
            var a = Object(l["a"])(regeneratorRuntime.mark(function a(r) {
              var n, o;
              return regeneratorRuntime.wrap(function (a) {
                while (1) switch (a.prev = a.next) {
                  case 0:
                    if (!r) {
                      a.next = 15;
                      break;
                    }
                    return e.btnloding = !0, a.next = 4, Object(s["b"])(t);
                  case 4:
                    if (n = a.sent, o = n.data, e.btnloding = !1, 200 != o.status) {
                      a.next = 14;
                      break;
                    }
                    e.$message.success(o.msg), e.$refs.afterUpload.clearFiles(), e.DialogVisiableTwo = !1, e.getData(), a.next = 15;
                    break;
                  case 14:
                    return a.abrupt("return", e.$message.error(o.msg));
                  case 15:
                  case "end":
                    return a.stop();
                }
              }, a);
            }));
            return function (e) {
              return a.apply(this, arguments);
            };
          }());
        },
        applyAftersale: function (e) {
          this.formData.orderNum = e.id, this.formData.name = e.name, this.DialogVisiableTwo = !0;
        },
        submitForm: function () {
          var e = this,
            t = {
              invoiceid: this.formData.invoiceid,
              amount: this.formData.amount,
              subtotal: this.formData.subtotal,
              refund_reason: this.formData.refundReason
            };
          this.$refs.refundForm.validate(function () {
            var a = Object(l["a"])(regeneratorRuntime.mark(function a(r) {
              var n, o;
              return regeneratorRuntime.wrap(function (a) {
                while (1) switch (a.prev = a.next) {
                  case 0:
                    if (!r) {
                      a.next = 14;
                      break;
                    }
                    return e.btnloding = !0, a.next = 4, Object(s["o"])(t);
                  case 4:
                    if (n = a.sent, o = n.data, e.btnloding = !1, 200 != o.status) {
                      a.next = 13;
                      break;
                    }
                    e.$message.success(o.msg), e.DialogVisiable = !1, e.getData(), a.next = 14;
                    break;
                  case 13:
                    return a.abrupt("return", e.$message.error(o.msg));
                  case 14:
                  case "end":
                    return a.stop();
                }
              }, a);
            }));
            return function (e) {
              return a.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.formData = {
            orderNum: "",
            name: "",
            invoiceid: void 0,
            subtotal: void 0,
            amount: void 0,
            refundReason: "",
            applyReason: ""
          }, this.diff_amount = 0, this.$valIsNull(this.evaluationForm.img) || this.$refs.afterUpload.clearFiles(), this.$refs.refundForm && this.$refs.refundForm.resetFields(), this.$refs.interventionForm && this.$refs.interventionForm.resetFields();
        },
        refund: function (e) {
          this.formData.invoiceid = e.invoiceid, this.formData.name = e.name, this.formData.amount = Number(e.sub), this.formData.subtotal = Number(e.sub), this.diff_amount = Number(e.sub), this.DialogVisiable = !0;
        },
        getData: function (e) {
          var t = this;
          return Object(l["a"])(regeneratorRuntime.mark(function a() {
            var r, n, o;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.tableLoading = !0, a.next = 3, Object(s["e"])(t.search);
                case 3:
                  if (r = a.sent, n = r.data, 200 === n.status) {
                    if (t.tableList = n.data.rows, t.total = n.data.count, t.tableLoading = !1, e) for (o in n.data.type) "all" != o && t.searchOptions.push({
                      label: n.data.type[o],
                      value: o
                    });
                  } else t.tableLoading = !1, t.$message.error(n.msg);
                case 6:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getData();
        },
        handleIsEvaluation: function (e) {
          this.evaluationForm.id = e.invoiceid, this.evaluationForm.supplier_username = e.supplier_username, this.evaluationDialogVisible = !0;
        },
        handleUploadSuccessEvaluate: function (e) {
          if (200 !== e.status) return this.$message.error(data.msg);
          this.evaluationForm.img.push(e.savename);
        },
        handleUploadRemovEvaluate: function (e) {
          if (200 !== e.response.status) return this.$message.error("移除图片有误");
          this.$delete(this.evaluationForm.img, this.evaluationForm.img.findIndex(function (t) {
            return t == e.response.savename;
          }));
        },
        handleEvaluation: function (e) {
          var t = this;
          this.$refs[e].validate(function () {
            var e = Object(l["a"])(regeneratorRuntime.mark(function e(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (!a) {
                      e.next = 14;
                      break;
                    }
                    return delete t.evaluationForm.supplier_username, e.next = 4, Object(s["j"])(t.evaluationForm);
                  case 4:
                    if (r = e.sent, n = r.data, 200 === n.status) {
                      e.next = 8;
                      break;
                    }
                    return e.abrupt("return", t.$message.error(n.msg));
                  case 8:
                    t.$message.success(n.msg), t.getData(), t.$refs.evaluateUpload.clearFiles(), t.evaluationDialogVisible = !1, e.next = 15;
                    break;
                  case 14:
                    return e.abrupt("return", !1);
                  case 15:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        handleEvaluateDialogVisibleClosed: function (e) {
          this.evaluationForm.id = void 0, this.evaluationForm.supplier_username = void 0, this.evaluationForm.content = void 0, this.evaluationForm.type = void 0, this.evaluationForm.score = void 0, this.evaluationForm.netword_score = void 0, this.evaluationForm.hardware_score = void 0, this.evaluationForm.img = [], this.$refs.evaluateUpload.clearFiles(), this.$refs[e].resetFields();
        }
      }
    },
    c = u,
    d = (a("bf7b"), a("2877")),
    m = Object(d["a"])(c, o, i, !1, null, "5ef01862", null),
    p = m.exports,
    f = __adminRender2,
    v = __adminStaticRenderFns2,
    h = {
      name: "RenewOrder",
      components: {},
      prop: {},
      data: function () {
        return {
          uploadAction: this.$baseUrl + "/agent/upload",
          evaluationDialogVisible: !1,
          showSearchArea: !1,
          tableLoading: !1,
          searchTime: [],
          formData: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            type: "order_type",
            id: void 0,
            name: void 0,
            order_status: void 0,
            order_type: void 0,
            amount: void 0,
            supplier: void 0,
            start_time: void 0,
            end_time: void 0
          },
          total: 0,
          tableData: [],
          supplier: [],
          evaluationForm: {
            supplier_username: void 0,
            id: void 0,
            content: void 0,
            type: void 0,
            score: void 0,
            netword_score: void 0,
            hardware_score: void 0,
            img: []
          },
          evaluateReles: {
            content: [{
              required: !0,
              message: "请输入评价内容",
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: "请选择评价",
              trigger: "change"
            }],
            score: [{
              required: !0,
              message: "请选择综合评价",
              trigger: "change"
            }],
            netword_score: [{
              required: !0,
              message: "请选择网络质量评价",
              trigger: "change"
            }],
            hardware_score: [{
              required: !0,
              message: "请选择硬件年限评价",
              trigger: "change"
            }]
          }
        };
      },
      created: function () {
        this.getData();
      },
      mounted: function () {},
      computed: {},
      methods: {
        getData: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(s["q"])(e.formData);
                case 3:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 7;
                    break;
                  }
                  return t.abrupt("return", e.$message.error(r.msg));
                case 7:
                  e.tableData = r.data.rows, e.total = r.data.count, e.tableLoading = !1;
                case 10:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getRenewSearchData: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(s["r"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", e.$message.error(r.msg));
                case 6:
                  e.supplier = r.data.supplier;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleCurrentChange: function (e) {
          this.formData.page = e, this.getData();
        },
        handleSizeChange: function (e) {
          this.formData.limit = e, this.getData();
        },
        searchHandeClick: function () {},
        handleSearch: function () {
          for (var e in this.formData) this.formData[e] || (this.formData[e] = void 0);
          this.getData();
        },
        dateSelectChange: function (e) {
          e ? (this.formData.start_time = e[0] / 1e3, this.formData.end_time = e[1] / 1e3) : (this.formData.start_time = void 0, this.formData.end_time = void 0);
        },
        handleDelete: function () {
          this.formData.id = void 0, this.formData.name = void 0, this.formData.order_status = void 0, this.formData.order_type = void 0, this.formData.amount = void 0, this.formData.supplier = void 0, this.formData.start_time = void 0, this.formData.end_time = void 0, this.searchTime = [], this.getData();
        },
        handleIsEvaluation: function (e) {
          this.evaluationForm.id = e.id, this.evaluationForm.supplier_username = e.supplier_username, this.evaluationDialogVisible = !0;
        },
        handleUploadSuccessEvaluate: function (e) {
          if (200 !== e.status) return this.$message.error(data.msg);
          this.evaluationForm.img.push(e.savename);
        },
        handleUploadRemovEvaluate: function (e) {
          if (200 !== e.response.status) return this.$message.error("移除图片有误");
          this.$delete(this.evaluationForm.img, this.evaluationForm.img.findIndex(function (t) {
            return t == e.response.savename;
          }));
        },
        handleEvaluation: function (e) {
          var t = this;
          this.$refs[e].validate(function () {
            var e = Object(l["a"])(regeneratorRuntime.mark(function e(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (!a) {
                      e.next = 14;
                      break;
                    }
                    return delete t.evaluationForm.supplier_username, e.next = 4, Object(s["j"])(t.evaluationForm);
                  case 4:
                    if (r = e.sent, n = r.data, 200 === n.status) {
                      e.next = 8;
                      break;
                    }
                    return e.abrupt("return", t.$message.error(n.msg));
                  case 8:
                    t.$message.success(n.msg), t.getData(), t.$refs.evaluateUpload.clearFiles(), t.evaluationDialogVisible = !1, e.next = 15;
                    break;
                  case 14:
                    return e.abrupt("return", !1);
                  case 15:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        handleEvaluateDialogVisibleClosed: function (e) {
          this.evaluationForm.id = void 0, this.evaluationForm.supplier_username = void 0, this.evaluationForm.content = void 0, this.evaluationForm.type = void 0, this.evaluationForm.score = void 0, this.evaluationForm.netword_score = void 0, this.evaluationForm.hardware_score = void 0, this.evaluationForm.img = [], this.$refs.evaluateUpload.clearFiles(), this.$refs[e].resetFields();
        }
      }
    },
    g = h,
    b = (a("996a"), Object(d["a"])(g, f, v, !1, null, "06b441b3", null)),
    _ = b.exports,
    w = {
      name: "Orede",
      components: {
        OrderDetail: p,
        RenewOrder: _
      },
      data: function () {
        return {
          activeName: "first"
        };
      },
      mounted: function () {},
      methods: {}
    },
    y = w,
    D = Object(d["a"])(y, r, n, !1, null, "6ba261e4", null);
  t["default"] = D.exports;
}
</script>

<style scoped data-scope="data-v-5ef01862">
.list_header {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
::v-deep .el-form-item__label {
  margin-bottom: 10px;
}
@media screen and (max-width:768px) {
  .list_header {
    display: block;
  }
  .list_header div {
    margin-bottom: 5px;
  }
}
</style>

<style scoped data-scope="data-v-06b441b3">
::v-deep .el-form-item__label {
  margin-bottom: 10px;
}
</style>
