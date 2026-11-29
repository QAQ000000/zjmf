<template>
<div class="order">
  <el-dialog v-on="$listeners" v-bind="$attrs" width="500px" @open="onOpen" @close="onClose">
    <el-row :gutter="15"><!----><el-col :sm="24"><div class="order_right"><span>产品列表</span><div class="order_right_pro"><div class="pro_item"><span>{{ appInfo.products.product_name || "-" }}</span><span><span>&#32;{{ appInfo.currency.prefix || "" }}&#32;{{ appInfo.products.product_price || "-" }}&#32;</span><!----></span></div></div><div class="pro_cycle"><span>{{ appInfo.products.billingcycle_zh || "-" }}</span><span class="money">&#32;{{ appInfo.currency.prefix || "" }}&#32;{{ appInfo.products.product_price || "-" }}&#32;</span></div></div><div class="pro_total"><span>总计</span><span class="money" :style='{   color: "#2f54ea" }'>&#32;{{ appInfo.currency.prefix || "" }}&#32;{{ appInfo.products.total || "-" }}&#32;</span></div></el-col></el-row>
    <div slot="footer">
      <el-row><!----><el-col class="footer_col_r" :sm="24"><span><el-checkbox :true-label="1" :false-label="0" v-model="checked"></el-checkbox><span class="footer_col_r_text"> 我已经阅读并同意该 <span class="blueText" @click="goWeb">服务条款</span></span></span><el-button type="primary" :disabled="!checked" :loading="loading" @click="handelConfirm">立即支付</el-button></el-col></el-row>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 1169 in js/appDetail~appInner~f71cff67.83c3551c.js:1:163
export default function (e, t, a) {
  "use strict";

  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("96cf"), a("1da1")),
    i = a("a3ab"),
    c = {
      data: function () {
        return {
          createInfo: {},
          loading: !1,
          invoiceid: void 0,
          appInfo: {
            products: {},
            currency: {}
          },
          checked: 0,
          activeGateWay: -1,
          promoCode: ""
        };
      },
      created: function () {
        var e = this;
        this.$eventBus.$on("createInvoiceInfo", function (t) {
          e.createInfo = t;
        }), this.$eventBus.$on("appInfo", function (t) {
          e.appInfo = t;
        });
      },
      mounted: function () {},
      methods: {
        goWeb: function () {
          open("https://www.idcsmart.com/");
        },
        useCredit: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.loading = !0, a = {
                    invoiceid: e.invoiceid
                  }, t.next = 4, Object(i["m"])(a);
                case 4:
                  n = t.sent, r = n.data, e.$eventBus.$emit("balance", r.data);
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        resetData: function () {
          Object.assign(this, this.$options.data());
        },
        selectGateway: function (e) {
          this.activeGateWay = e;
        },
        onOpen: function () {},
        onClose: function () {},
        close: function () {
          this.checked = !1, this.$emit("update:visible", !1);
        },
        orderCompleteCb: function (e) {
          1 === e ? this.$emit("order-success", !0, e) : this.$emit("order-success", !0);
        },
        createInvoice: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.loading = !0, t.next = 3, Object(i["e"])(e.createInfo);
                case 3:
                  if (a = t.sent, n = a.data, 1001 !== n.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message.success(n.msg), e.orderCompleteCb(1), t.abrupt("return", -1);
                case 9:
                  if (200 === n.status) {
                    t.next = 13;
                    break;
                  }
                  return e.$message.error(n.msg), e.orderCompleteCb(1), t.abrupt("return");
                case 13:
                  e.invoiceid = n.data.invoiceid, e.$eventBus.$emit("invoiceid", n.data.invoiceid), e.loading = !1;
                case 16:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handelConfirm: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, e.createInvoice();
                case 2:
                  if (a = t.sent, -1 !== a) {
                    t.next = 5;
                    break;
                  }
                  return t.abrupt("return");
                case 5:
                  return t.next = 7, e.useCredit();
                case 7:
                  return t.next = 9, e.orderCompleteCb();
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    o = c,
    l = (a("01a6"), a("2877")),
    u = Object(l["a"])(o, n, r, !1, null, "202dd4cc", null);
  t["a"] = u.exports;
}
</script>
