<template>
<div class="config">
  <el-dialog v-on="$listeners" v-bind="$attrs" width="700px" @open="onOpen" @close="onClose">
    <el-row :style='{   marginBottom: "22px" }'>
      <el-col>
        <span :style='{   color: "#2f54ea" }'>{{ pageData.product.name || "-" }}</span>
      </el-col>
      <el-col>
        <div class="html-warpper" v-html='$safeHtml(pageData.product.description || "-")'></div>
      </el-col>
    </el-row>
    <el-form ref="elForm" :model="formData" :rules="rules" size="medium" :label-width="null">
      <el-row :gutter="15">
        <el-col :sm="12">
          <el-form-item label="付款周期" prop="billingcycle">
            <el-select :style='{   width: "100%" }' size="mini" placeholder="请选择付款周期" @change="getTotal" v-model="formData.billingcycle">
              <el-option v-for="(t, n) in billingcycleOptions" :key="n" :label='"" + currency.prefix + t.product_price + "/ " + t.billingcycle_zh' :value="t.billingcycle" :disabled="t.disabled"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <div slot="footer">
      <div class="footer_limit">
        <span> 您有疑问？可以联系我们的工作人员 <span class="footer_contact" @click="goWeb">点击此处</span></span>
        <span>
          <el-button @click="close">关闭</el-button>
          <el-button type="primary" :disabled="disabled" :loading="loading" @click="handelConfirm">立即购买 </el-button>
        </span>
      </div>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 43b4 in js/appDetail~appInner~f71cff67.83c3551c.js:1:7071
export default function (e, t, a) {
  "use strict";

  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("96cf"), a("1da1")),
    i = a("a3ab"),
    c = {
      data: function () {
        return {
          loading: !1,
          disabled: !1,
          pageData: {
            product: {}
          },
          id: void 0,
          currency: {},
          formData: {
            billingcycle: void 0
          },
          rules: {
            billingcycle: [{
              required: !1,
              message: "请选择付款周期",
              trigger: "blur"
            }]
          },
          billingcycleOptions: []
        };
      },
      created: function () {},
      mounted: function () {},
      methods: {
        goWeb: function () {
          open("https://www.idcsmart.com/");
        },
        getTotal: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.disabled = !0, a = {
                    id: e.id,
                    billingcycle: e.formData.billingcycle
                  }, t.next = 4, Object(i["f"])(a);
                case 4:
                  if (n = t.sent, r = n.data, 200 === r.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message.error(r.msg), t.abrupt("return");
                case 9:
                  e.$eventBus.$emit("appInfo", r), e.disabled = !1;
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        resetData: function () {
          Object.assign(this, this.$options.data());
        },
        buy: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r, s, c, o, l;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["c"])(e.id);
                case 2:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(n.msg), t.abrupt("return");
                case 7:
                  for (r = n.dafault_currencyid, s = 0; s < n.currency.length; s++) c = n.currency[s], c.default === r && (e.currency = c);
                  if (e.pageData = n, e.billingcycleOptions = n.product.cycle, 1 === n.product.cycle.length) e.formData.billingcycle = n.product.cycle[0].billingcycle;else for (o = 0; o < n.product.cycle.length; o++) l = n.product.cycle[o], "annually" === l.billingcycle && (e.formData.billingcycle = l.billingcycle);
                  e.getTotal();
                case 13:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        onOpen: function () {
          this.buy();
        },
        onClose: function () {
          this.$refs.elForm.resetFields(), this.resetData();
        },
        close: function () {
          this.$emit("update:visible", !1), this.resetData();
        },
        configCompleteCb: function () {
          this.$emit("config-success", !0, this.formData.billingcycle);
        },
        handelConfirm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    if (e.formData.billingcycle) {
                      t.next = 5;
                      break;
                    }
                    return e.$message.error("请选择付款周期"), t.abrupt("return");
                  case 5:
                    return n = {
                      id: e.id,
                      data: {
                        billingcycle: e.formData.billingcycle,
                        currencyid: e.currency.id
                      }
                    }, e.$eventBus.$emit("createInvoiceInfo", n), t.next = 9, e.configCompleteCb();
                  case 9:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        }
      },
      computed: {},
      watch: {}
    },
    o = c,
    l = (a("7c89"), a("2877")),
    u = Object(l["a"])(o, n, r, !1, null, "49b18948", null);
  t["a"] = u.exports;
}
</script>
