<template>
<div class="generalsup">
  <el-row :gutter="15">
    <el-form ref="generalSupportForm" :model="generalSupportFormData" :rules="generalSupportFormRules" label-width="150px">
      <el-col :span="12" :offset="6">
        <el-row :gutter="15">
          <el-col :span="12">
            <el-form-item :label="$lang.work_order_hf_list_sort" prop="ticket_reply_order">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.work_order_hf_list_sort_pla" v-model="generalSupportFormData.ticket_reply_order">
                <el-option v-for="(e, t) in ticket_reply_orderOptions" :key="t" :label="e.label" :value="e.value"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.kh_work_order_login" prop="nologin_send_ticket">
              <el-checkbox true-label="1" false-label="0" v-model="generalSupportFormData.nologin_send_ticket">{{ $lang.kh_work_order_login_tips }}</el-checkbox>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.product_download" prop="dl_incl_product">
              <el-checkbox true-label="1" false-label="0" v-model="generalSupportFormData.dl_incl_product">{{ $lang.product_download_tips }}</el-checkbox>
            </el-form-item>
          </el-col>
        </el-row>
      </el-col>
      <el-col :span="6" :offset="9">
        <el-form-item>
          <el-button size="small" type="primary" @click="submitForm">{{ $lang.save_submit }}</el-button>
          <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
        </el-form-item>
      </el-col>
    </el-form>
  </el-row>
</div>
</template>

<script>
// Baseline module e932 in js/Support~f71cff67.97f4bf23.js:1:3708
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (r("96cf"), r("1da1")),
    u = r("a494"),
    c = {
      data: function () {
        return {
          generalSupportFormData: {
            ticket_reply_order: void 0,
            nologin_send_ticket: "0",
            evaluate_ticket: "0",
            dl_incl_product: "0"
          },
          generalSupportFormRules: {
            ticket_reply_order: [{
              required: !0,
              message: this.$lang.work_order_hf_list_sort_pla,
              trigger: "change"
            }]
          },
          ticket_reply_orderOptions: [{
            label: this.$lang.asce,
            value: "asc"
          }, {
            label: this.$lang.desc,
            value: "desc"
          }]
        };
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(u["n"])();
                case 2:
                  if (r = t.sent, n = r.data, 200 === n.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.generalSupportFormData = n.data.config_value;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.generalSupportForm.validate(function () {
            var t = Object(o["a"])(regeneratorRuntime.mark(function t(r) {
              var n, a;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!r) {
                      t.next = 12;
                      break;
                    }
                    return t.next = 3, Object(u["z"])(e.generalSupportFormData);
                  case 3:
                    if (n = t.sent, a = n.data, 200 === a.status) {
                      t.next = 8;
                      break;
                    }
                    return e.$message({
                      message: a.msg,
                      type: "error"
                    }), t.abrupt("return", !1);
                  case 8:
                    e.$message({
                      message: a.msg,
                      type: "success"
                    }), e.getData(), t.next = 13;
                    break;
                  case 12:
                    return t.abrupt("return", !1);
                  case 13:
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
          this.$refs.generalSupportForm.resetFields(), this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    l = c,
    i = r("2877"),
    s = Object(i["a"])(l, n, a, !1, null, "2aa49380", null);
  t["default"] = s.exports;
}
</script>
