<template>
<div class="pay">
  <el-dialog v-on="$listeners" v-bind="$attrs" width="500px" @open="onOpen" @close="onClose">
    <div v-if="paySuccess" class="dialog_title" slot="title">支付完成</div>
    <div class="pay_main">
      <span class="pay_main_info">
        <span>总价{{ balance.total ? balance.currency.prefix + parseFloat(balance.total).toFixed(2) : "-" }}，使用余额支付抵扣</span>
        <span v-if="1 === useBalance" style="text-decoration: line-through">&#32;{{ balance.currency.prefix || "" }}&#32;{{ deduction }}&#32;</span>
      </span>
      <span class="pay_main_money">{{ balance.currency.prefix }}{{ balance.total || "-" }}</span>
      <div class="pay_area">
        <div v-if="enoughPay &amp;&amp; useBalance" class="par_balance">
          <img src="img/wallet.ef8aa46b.png" alt="">
          <span class="balance_money">&#32;{{ balance.currency.prefix || "" }}&#32;{{ balance.credit || "-" }}&#32;</span>
        </div>
        <div v-if='"url" === payInfo.type' class="pay_url">
          <vue-qr :text='payInfo.data || ""' :size="200"></vue-qr>
        </div>
        <div v-else-if='"insert" === payInfo.type' class="pay_insert">
          <iframe v-if="paymentFrameUrl" class="zfbObject" style="width: 220px; height: 220px" :src="paymentFrameUrl" sandbox="allow-forms" referrerpolicy="no-referrer" title="支付"></iframe>
        </div>
        <div v-else-if='"jump" === payInfo.type' class="pay_jump">
          <span>请在新打开的页面进行支付</span>
        </div>
        <div v-else-if='"html" === payInfo.type' class="pay_html">
          <form v-if="gatewayForm" :action="gatewayForm.action" :method="gatewayForm.method" target="_blank" rel="noopener noreferrer">
            <input v-for="(field, index) in gatewayForm.fields" :key="index" type="hidden" :name="field.name" :value="field.value">
            <button type="submit">{{ gatewayForm.label || "继续支付" }}</button>
          </form>
          <div v-else v-html="$safeHtml(payInfo.data)"></div>
        </div>
        <div v-else-if='"err" === payInfo.type' class="pay_none"></div>
        <div v-else class="pay_none">
          <Loading></Loading>
        </div>
        <div v-if="paySuccess" class="pay_area_mask">
          <svg class="icon" style="width: 73px; height: 73px" aria-hidden="true">
            <use xlink:href="#icon-wancheng"></use>
          </svg>
        </div>
      </div>
      <el-select :style='{   width: "200px" }' size="small" :disabled="paySuccess" placeholder="请选择支付方式" @change="changePayment" v-model="payment">
        <el-option v-for="(e, t) in balance.gateway_list" :key="t" :label="e.title" :value="e.name" :disabled="e.disabled"></el-option>
      </el-select>
    </div>
    <div slot="footer">
      <div class="footer_limit">
        <div class="footer_limit_l">
          <template v-if="!(paySuccess || 0 === parseFloat(balance.credit))">
            <svg class="icon" style="width: 23px; height: 23px" aria-hidden="true">
              <use xlink:href="#icon-jine-orange"></use>
            </svg>
            <span class="user_balance">&#32;{{ balance.currency.prefix || "" }}&#32;{{ balance.credit || "-" }}&#32;</span>
            <el-checkbox :true-label="1" :false-label="0" @change='useBalanceCheckd("userClick")' v-model="useBalance"></el-checkbox>
            <span style="fontSize: 12px; color: #666">使用余额支付</span>
          </template>
        </div>
        <div>
          <el-button @click="close"> 关闭 <span>{{ paySuccess ? "(" + second + ")" : "" }}</span></el-button>
          <el-button v-if="enoughPay &amp;&amp; useBalance" type="primary" :loading="loading" @click="handelConfirm">立即支付 </el-button>
        </div>
      </div>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 9146 in js/appDetail~appInner~f71cff67.83c3551c.js:1:14542
export default function (e, t, a) {
  "use strict";

  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("96cf"), a("1da1")),
    i = a("7ac2"),
    c = a("658f5"),
    o = a.n(c),
    l = a("a3ab"),
    u = {
      components: {
        vueQr: o.a,
        Loading: i["a"]
      },
      data: function () {
        return {
          loading: !1,
          timer: null,
          deduction: 0,
          enoughPay: !1,
          pageData: {},
          payInfo: {},
          balance: {
            currency: {},
            credit: {}
          },
          invoiceid: void 0,
          second: 3,
          paySuccess: !1,
          useBalance: 0,
          payment: "",
          paymentOptions: [],
          totalPrice: 0
        };
      },
      created: function () {
        var e = this;
        this.$eventBus.$on("invoiceid", function (t) {
          e.invoiceid = t;
        }), this.$eventBus.$on("balance", function (t) {
          e.balance = t;
        });
      },
      mounted: function () {},
      beforeDestroy: function () {
        this.paySuccess = !1, this.resetData();
      },
      computed: {
        gatewayForm: function () {
          return this.payInfo.type === "html" ? this.$paymentForm(this.payInfo.data) : null;
        },
        paymentFrameUrl: function () {
          return this.payInfo.type === "insert" ? this.$safePaymentUrl(this.payInfo.data) : "";
        }
      },
      methods: {
        openPayment: function (value) {
          const url = this.$safePaymentUrl(value);
          if (url) window.open(url, "_blank", "noopener,noreferrer");
        },
        changePayment: function () {
          this.startPay("noAuto");
        },
        startPay: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r, s, i, c;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.payInfo.type = "loading", n = {
                    invoiceid: t.invoiceid,
                    payment: t.payment || ""
                  }, a.next = 4, Object(l["j"])(n);
                case 4:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 10;
                    break;
                  }
                  return t.payInfo.type = "err", t.$message.error(s.msg), a.abrupt("return");
                case 10:
                  if (t.pageData = s.data, t.payInfo = s.data.pay_html, t.payment = s.data.payment, t.balance.total = s.data.total, "jump" === s.data.pay_html.type && t.openPayment(s.data.pay_html.data), i = parseInt(t.balance.credit), c = parseInt(t.balance.total), t.useBalance || (t.balance.total = parseFloat(s.data.total)), i >= c ? (t.enoughPay = !0, "noAuto" !== e && (t.useBalance = 1)) : t.enoughPay = !1, t.calcDeduction(), clearInterval(t.timer), !t.enoughPay || !t.useBalance) {
                    a.next = 24;
                    break;
                  }
                  return t.payInfo.type = "", a.abrupt("return");
                case 24:
                  t.checkOrder();
                case 26:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        checkOrder: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.paySuccess && !e.useBalance) {
                    t.next = 2;
                    break;
                  }
                  return t.abrupt("return");
                case 2:
                  e.timer = setInterval(Object(s["a"])(regeneratorRuntime.mark(function t() {
                    var a, n, r;
                    return regeneratorRuntime.wrap(function (t) {
                      while (1) switch (t.prev = t.next) {
                        case 0:
                          return a = {
                            invoiceid: e.invoiceid
                          }, t.next = 3, Object(l["d"])(a);
                        case 3:
                          n = t.sent, r = n.data, 1e3 === r.status && (e.$message.success(r.msg), e.paySuccess = !0, clearInterval(e.timer));
                        case 6:
                        case "end":
                          return t.stop();
                      }
                    }, t);
                  })), 2e3);
                case 3:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        calcDeduction: function () {
          var e = parseFloat(this.balance.credit),
            t = parseFloat(this.balance.total);
          this.deduction = e > t ? t : e;
        },
        useBalanceCheckd: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r, s, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  if (n = parseFloat(t.balance.credit), r = parseFloat(t.balance.total), t.payment = t.balance.payment, !(n >= r)) {
                    a.next = 9;
                    break;
                  }
                  t.enoughPay = !0, "userClick" !== e && (t.useBalance = !0), "userClick" === e && (t.useBalance = !t.useBalance, t.startPay("noAuto")), a.next = 31;
                  break;
                case 9:
                  if (!(n < r && 0 !== n)) {
                    a.next = 30;
                    break;
                  }
                  if (0 !== t.balance.used) {
                    a.next = 20;
                    break;
                  }
                  return t.enoughPay = !1, "userClick" !== e && (t.useBalance = !0), "userClick" === e && (t.useBalance = !t.useBalance), s = {
                    invoiceid: t.invoiceid,
                    use_credit: t.useBalance
                  }, a.next = 17, Object(l["b"])(s);
                case 17:
                  t.startPay(), a.next = 28;
                  break;
                case 20:
                  if (1 !== t.balance.used) {
                    a.next = 28;
                    break;
                  }
                  if ("userClick" !== e && (t.useBalance = !0), "userClick" !== e) {
                    a.next = 27;
                    break;
                  }
                  return t.useBalance = !t.useBalance, i = {
                    invoiceid: t.invoiceid,
                    use_credit: t.useBalance
                  }, a.next = 27, Object(l["b"])(i);
                case 27:
                  t.startPay();
                case 28:
                  a.next = 31;
                  break;
                case 30:
                  0 === n && (t.enoughPay = !1, t.startPay());
                case 31:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        resetData: function () {
          clearInterval(this.timer), Object.assign(this, this.$options.data());
        },
        onOpen: function () {
          this.useBalanceCheckd();
        },
        onClose: function () {
          this.resetData(), clearInterval(this.timer);
        },
        close: function () {
          this.paySuccess = !1, clearInterval(this.timer), this.$emit("update:visible", !1), this.resetData();
        },
        payCompleteCb: function () {
          this.$emit("pay-success", !0);
        },
        handelConfirm: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.loading = !0, a = {
                    invoiceid: e.invoiceid,
                    use_credit: 1
                  }, t.next = 4, Object(l["b"])(a);
                case 4:
                  if (n = t.sent, r = n.data, 1001 !== r.status) {
                    t.next = 12;
                    break;
                  }
                  e.$message.success(r.msg), e.paySuccess = !0, e.payCompleteCb(), t.next = 15;
                  break;
                case 12:
                  return e.payCompleteCb(), e.$message.error("出现了问题"), t.abrupt("return");
                case 15:
                  e.loading = !1;
                case 16:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        applyCheckBox: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return n = {
                    invoiceid: t.invoiceid,
                    use_credit: t.useBalance
                  }, a.next = 3, Object(l["b"])(n);
                case 3:
                  if (!e) {
                    a.next = 5;
                    break;
                  }
                  return a.abrupt("return");
                case 5:
                  t.startPay();
                case 6:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        countdown: function () {
          var e = this,
            t = setInterval(function () {
              e.second <= 0 ? (e.second = 3, clearInterval(t)) : --e.second;
            }, 1e3);
          setTimeout(function () {
            e.paySuccess = !1, e.$emit("update:visible", !1), e.resetData();
          }, 3e3);
        }
      },
      computed: {},
      watch: {
        paySuccess: function (e) {
          e && this.countdown();
        },
        useBalance: {
          handler: function (e) {
            var t = this;
            return Object(s["a"])(regeneratorRuntime.mark(function a() {
              return regeneratorRuntime.wrap(function (a) {
                while (1) switch (a.prev = a.next) {
                  case 0:
                    if (!t.$parent.payVis) {
                      a.next = 22;
                      break;
                    }
                    if (t.enoughPay || 0 !== e) {
                      a.next = 9;
                      break;
                    }
                    return clearInterval(t.timer), a.next = 5, t.applyCheckBox();
                  case 5:
                    return a.next = 7, t.checkOrder();
                  case 7:
                    a.next = 22;
                    break;
                  case 9:
                    if (t.enoughPay || 1 !== e) {
                      a.next = 13;
                      break;
                    }
                    t.applyCheckBox(), a.next = 22;
                    break;
                  case 13:
                    if (!t.enoughPay || 0 !== e) {
                      a.next = 21;
                      break;
                    }
                    return clearInterval(t.timer), a.next = 17, t.applyCheckBox(1);
                  case 17:
                    return a.next = 19, t.checkOrder();
                  case 19:
                    a.next = 22;
                    break;
                  case 21:
                    t.enoughPay && 1 === e && clearInterval(t.timer);
                  case 22:
                  case "end":
                    return a.stop();
                }
              }, a);
            }))();
          }
        }
      }
    },
    p = u,
    d = (a("eb36"), a("2877")),
    f = Object(d["a"])(p, n, r, !1, null, "82bdae62", null);
  t["a"] = f.exports;
}
</script>
