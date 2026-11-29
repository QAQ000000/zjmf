<template>
<div class="generalpromote">
  <el-row :gutter="15">
    <el-form ref="generalPromoteForm" :model="generalPromoteFormData" :rules="generalPromoteFormRules" label-width="150px">
      <el-col :span="12" :offset="6">
        <el-row :gutter="15">
          <el-col :span="24">
            <el-form-item :label="$lang.is_promotion_enabled" prop="affiliate_enabled">
              <el-switch active-value="1" inactive-value="0" :active-text="$lang.is_promotion_enabled_active" v-model="generalPromoteFormData.affiliate_enabled"></el-switch>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.promotion_revenue_bfb" prop="affiliate_percent">
              <el-row>
                <el-col :span="8">
                  <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :min="0" :disabled='"1" !== generalPromoteFormData.affiliate_enabled' v-model="generalPromoteFormData.affiliate_percent"></el-input-number>
                </el-col>
                <el-col :span="15" :offset="1">{{ $lang.promotion_revenue_bfb_tips }}</el-col>
              </el-row>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.promotion_bonus" prop="affiliate_bonusde_posit">
              <el-row>
                <el-col :span="8">
                  <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :min="0" :disabled='"1" !== generalPromoteFormData.affiliate_enabled' v-model="generalPromoteFormData.affiliate_bonusde_posit"></el-input-number>
                </el-col>
                <el-col :span="15" :offset="1">{{ $lang.promotion_bonus_tips }}</el-col>
              </el-row>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.promotion_payment_amount" prop="affiliate_payout">
              <el-row>
                <el-col :span="8">
                  <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :min="0" :disabled='"1" !== generalPromoteFormData.affiliate_enabled' v-model="generalPromoteFormData.affiliate_payout"></el-input-number>
                </el-col>
                <el-col :span="15" :offset="1">{{ $lang.promotion_payment_amount_tips }}</el-col>
              </el-row>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.promotion_commission_delay_time" prop="affiliate_delay_commission">
              <el-row>
                <el-col :span="8">
                  <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :min="0" :disabled='"1" !== generalPromoteFormData.affiliate_enabled' v-model="generalPromoteFormData.affiliate_delay_commission"></el-input-number>
                </el-col>
                <el-col :span="15" :offset="1">{{ $lang.promotion_commission_delay_time_tips }}</el-col>
              </el-row>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.support_request_department" prop="affiliate_department">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.support_request_department_pla" :disabled='"1" !== generalPromoteFormData.affiliate_enabled' v-model="generalPromoteFormData.affiliate_department">
                <el-option v-for="(e, t) in affiliate_departmentOptions" :key="t" :label="e.name" :value="e.id"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.support_href" prop="affiliate_links">
              <el-input size="small" :placeholder="$lang.support_href_pla" clearable="" :disabled='"1" !== generalPromoteFormData.affiliate_enabled' v-model="generalPromoteFormData.affiliate_links"></el-input>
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
// Baseline module a8c9 in js/Promote~f71cff67.987d1e5e.js:1:3708
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (a("a9e3"), a("96cf"), a("1da1")),
    i = a("a494"),
    l = {
      data: function () {
        return {
          generalPromoteFormData: {
            affiliate_enabled: "0",
            affiliate_percent: void 0,
            affiliate_bonusde_posit: void 0,
            affiliate_payout: void 0,
            affiliate_delay_commission: void 0,
            affiliate_department: void 0,
            affiliate_links: void 0
          },
          generalPromoteFormRules: {},
          affiliate_departmentOptions: []
        };
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["k"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.affiliate_departmentOptions = r.data.department_list, e.generalPromoteFormData = r.data.config_value, e.generalPromoteFormData.affiliate_department = Number(r.data.config_value.affiliate_department);
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.generalPromoteForm.validate(function () {
            var t = Object(o["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!a) {
                      t.next = 13;
                      break;
                    }
                    return "0" === e.generalPromoteFormData.affiliate_enabled && (e.generalPromoteFormData = {
                      affiliate_enabled: "0",
                      affiliate_percent: 0,
                      affiliate_bonusde_posit: 0,
                      affiliate_payout: 0,
                      affiliate_delay_commission: 0,
                      affiliate_department: void 0,
                      affiliate_links: ""
                    }), t.next = 4, Object(i["w"])(e.generalPromoteFormData);
                  case 4:
                    if (r = t.sent, n = r.data, 200 === n.status) {
                      t.next = 9;
                      break;
                    }
                    return e.$message({
                      message: n.msg,
                      type: "error"
                    }), t.abrupt("return", !1);
                  case 9:
                    e.$message({
                      message: n.msg,
                      type: "success"
                    }), e.getData(), t.next = 14;
                    break;
                  case 13:
                    return t.abrupt("return", !1);
                  case 14:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.generalPromoteForm.resetFields(), this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    u = l,
    f = a("2877"),
    s = Object(f["a"])(u, r, n, !1, null, "2e7295da", null);
  t["default"] = s.exports;
}
</script>
