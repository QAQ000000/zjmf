<template>
<div class="generalinvoice">
  <el-row :gutter="15">
    <el-form ref="generalInvoiceForm" :model="generalInvoiceFormData" :rules="generalInvoiceFormRules" label-width="150px">
      <el-col :span="12" :offset="6">
        <el-row :gutter="15">
          <el-col :span="24">
            <el-form-item :label="$lang.customer_chooses_gateway" prop="in_select_payment">
              <el-checkbox true-label="1" false-label="0" v-model="generalInvoiceFormData.in_select_payment">{{ $lang.customer_chooses_gateway_tips_text }}</el-checkbox>
            </el-form-item>
          </el-col>
        </el-row>
      </el-col>
      <el-col :span="6" :offset="9">
        <el-form-item>
          <el-button size="small" type="primary" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
          <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
        </el-form-item>
      </el-col>
    </el-form>
  </el-row>
</div>
</template>

<script>
// Baseline module f769 in js/Invoice~f71cff67.eb438507.js:1:3708
export default function (e, n, t) {
  "use strict";

  t.r(n);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (t("96cf"), t("1da1")),
    u = t("a494"),
    c = {
      data: function () {
        return {
          generalInvoiceFormData: {
            in_circulation_create: "0",
            in_pdf: "0",
            in_save_user_info: "0",
            in_batch_pay: "0",
            in_select_payment: "0",
            in_unpaid_tick: "0",
            in_continuous_pay_num: "0",
            in_continuous_pay_num_type: void 0,
            in_overdue_fine: "0",
            in_overdue_fine_min: 0
          },
          generalInvoiceFormRules: {},
          in_overdue_fineOptions: [{
            label: this.$lang.percentage,
            value: "1"
          }, {
            label: this.$lang.fixed_amount1,
            value: "0"
          }]
        };
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function n() {
            var t, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(u["g"])();
                case 2:
                  if (t = n.sent, r = t.data, 200 === r.status) {
                    n.next = 6;
                    break;
                  }
                  return n.abrupt("return", !1);
                case 6:
                  e.generalInvoiceFormData = r.data.config_value;
                case 7:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.generalInvoiceForm.validate(function () {
            var n = Object(o["a"])(regeneratorRuntime.mark(function n(t) {
              var r, a;
              return regeneratorRuntime.wrap(function (n) {
                while (1) switch (n.prev = n.next) {
                  case 0:
                    if (!t) {
                      n.next = 12;
                      break;
                    }
                    return n.next = 3, Object(u["s"])(e.generalInvoiceFormData);
                  case 3:
                    if (r = n.sent, a = r.data, 200 === a.status) {
                      n.next = 8;
                      break;
                    }
                    return e.$message({
                      message: a.msg,
                      type: "error"
                    }), n.abrupt("return", !1);
                  case 8:
                    e.$message({
                      message: a.msg,
                      type: "success"
                    }), e.getData(), n.next = 13;
                    break;
                  case 12:
                    return n.abrupt("return", !1);
                  case 13:
                  case "end":
                    return n.stop();
                }
              }, n);
            }));
            return function (e) {
              return n.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.generalInvoiceForm.resetFields(), this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    i = c,
    l = t("2877"),
    f = Object(l["a"])(i, r, a, !1, null, "23d8c836", null);
  n["default"] = f.exports;
}
</script>
