<template>
<div class="container-aftersale">
  <div @click="$router.back(-1)">
    <i class="el-icon-arrow-left" style="font-size: 18px; font-weight: bold"></i>
    <span class="ml-10" style="font-size: 18px; font-weight: bold">售后详情</span>
  </div>
  <el-row type="flex" align="middle">
    <el-col class="after-states" :span="4" :xs="10">
      <h3 :style='"Paid" == afterSaleInfo.invoice_status ? "color: #E6A23C" : "Refunded" == afterSaleInfo.invoice_status ? "color: #67C23A" : "color:#F56C6C"'>
        <i class="el-icon-time"></i>
        <span class="ml-5">{{ afterSaleInfo.after_sale_status_zh ? afterSaleInfo.after_sale_status_zh : "-" }}</span>
      </h3>
    </el-col>
  </el-row>
  <el-row class="mt-5 mb-10">
    <el-col>
      <span class="title">协商历史</span>
    </el-col>
  </el-row>
  <el-card class="aftersale-record">
    <div v-for="(e, r) in afterSaleRecord" :key="r" class="record-item">
      <div class="item-top flex">
        <div>
          <el-avatar class="mr-10" fit="cover" :size="50" src="data:image/png;base64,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"></el-avatar>
        </div>
        <div class="top-info flex">
          <span class="info-name">{{ "资源池" == e.name ? "资源池(卖家)" : e.name + "(买家)" }}</span>
          <span class="info-time">{{ e.timer }}</span>
        </div>
      </div>
      <div class="item-bottom">
        <p v-if='"agent" == e.type'>{{ e.info }}</p>
        <p v-if="e.refund_reason">【原因】{{ e.refund_reason }}</p>
        <p v-if='"agent" == e.type &amp;&amp; 0 == r &amp;&amp; afterSaleInfo.agent_img.length' class="flex">
          <span>【上传图片】</span>
          <viewer v-if="afterSaleInfo.agent_img">
            <img v-for="(t, e) in afterSaleInfo.agent_img" :key="e" class="mr-10" :src="t" alt="" width="200px" height="200px">
          </viewer>
        </p>
        <p v-if='"admin" == e.type'>{{ e.info }}</p>
        <p v-if='"admin" == e.type &amp;&amp; e.supplier_reply'>回复: {{ e.supplier_reply.info }}</p>
        <p v-if='"admin" == e.type &amp;&amp; e.supplier_reply &amp;&amp; !$valIsNull(e.supplier_reply.img)' class="flex">
          <span>上传图片:</span>
          <img v-for="(t, e) in e.supplier_reply.img" :key="e" class="mr-10 ml-10" :src="t" alt="" width="200px" height="200px">
        </p>
        <p v-if='"admin" == e.type &amp;&amp; e.agent_reply'>回复: {{ e.agent_reply.info }}</p>
        <p v-if='"admin" == e.type &amp;&amp; e.agent_reply &amp;&amp; !$valIsNull(e.agent_reply.img)' class="flex">
          <span>上传图片:</span>
          <img v-for="(t, e) in e.agent_reply.img" :key="e" class="mr-10 ml-10" :src="t" alt="" width="200px" height="200px">
        </p>
      </div>
      <el-divider v-if="afterSaleRecord.length - 1 !== r"></el-divider>
    </div>
  </el-card>
  <el-row class="mt-10 mb-10">
    <el-col>
      <span class="title">售后信息</span>
    </el-col>
  </el-row>
  <el-form size="small" label-position="right" :label-width="labelWidth">
    <el-row>
      <el-col :span="6" :xs="24">
        <el-form-item label="账单号:">
          <span>{{ afterSaleInfo.invoiceid }}</span>
        </el-form-item>
      </el-col>
      <el-col :span="12" :xs="24">
        <el-form-item label="产品名称/主机名:">
          <span>{{ afterSaleInfo.name }}</span>
          <span class="mr-5 ml-5">/</span>
          <span style="color: #999">{{ afterSaleInfo.domain }}</span>
        </el-form-item>
      </el-col>
    </el-row>
    <el-row>
      <el-col :span="6" :xs="24">
        <el-form-item label="IP:">
          <span>{{ afterSaleInfo.dedicatedip }}</span>
        </el-form-item>
      </el-col>
      <el-col :span="12" :xs="24">
        <el-form-item label="卖家:">
          <span>{{ afterSaleInfo.supplier }}</span>
        </el-form-item>
      </el-col>
    </el-row>
    <el-row>
      <el-col :span="6" :xs="24">
        <el-form-item label="买家:">
          <span>{{ afterSaleInfo.agent }}</span>
        </el-form-item>
      </el-col>
      <el-col :span="12" :xs="24">
        <el-form-item label="产品状态/订购时间:">
          <span v-if="afterSaleInfo.order_status">{{ afterSaleInfo.order_status.name }}</span>
          <span class="mr-5 ml-5">/</span>
          <span style="color: #999">{{ $moment(1e3 * afterSaleInfo.create_time).format("YYYY-MM-DD HH:mm:ss") }}</span>
        </el-form-item>
      </el-col>
    </el-row>
    <el-row>
      <el-col :span="6" :xs="24">
        <el-form-item label="金额/周期:">
          <span v-if="afterSaleInfo.currency">{{ afterSaleInfo.currency.prefix }}{{ afterSaleInfo.firstpaymentamount }}</span>
          <span class="mr-5 ml-5">/</span>
          <span style="color: #999">{{ afterSaleInfo.billingcycle_zh }}</span>
        </el-form-item>
      </el-col>
    </el-row>
  </el-form>
</div>
</template>

<script>
// Baseline module 0299 in js/refundDetail~f71cff67.8bad4374.js:1:93
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (n("96cf"), n("1da1")),
    o = n("db75"),
    i = {
      name: "aftersale",
      components: {},
      prop: {},
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          id: "",
          afterSaleInfo: {},
          afterSaleRecord: []
        };
      },
      created: function () {
        this.id = this.$route.query.id, this.getData();
      },
      mounted: function () {},
      computed: {},
      methods: {
        getData: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["a"])(t.id);
                case 2:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(a.msg));
                case 6:
                  t.afterSaleInfo = a.data.after_sale, t.afterSaleRecord = a.data.consultList;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      }
    },
    l = i,
    c = (n("2fb9"), n("2877")),
    u = Object(c["a"])(l, a, r, !1, null, "6dc3df5f", null);
  e["default"] = u.exports;
}
</script>
