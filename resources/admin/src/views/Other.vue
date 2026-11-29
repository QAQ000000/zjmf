<template>
<div class="generalothers">
  <el-row :gutter="15">
    <el-form ref="generalOtherForm" :model="generalOtherFormData" :rules="generalOtherFormRules" label-width="150px">
      <el-col :span="12" :offset="6">
        <el-row :gutter="15">
          <el-col :span="24">
            <el-form-item :label="$lang.optional_fields_for_registration" prop="clients_profoptional">
              <el-checkbox-group v-model="generalOtherFormData.clients_profoptional">
                <el-checkbox v-for="(t, r) in clients_profoptionalOptions" :key="r" :label="t.value">{{ t.label }}</el-checkbox>
              </el-checkbox-group>
            </el-form-item>
          </el-col>
        </el-row>
      </el-col>
      <el-col :span="6" :offset="9">
        <el-form-item>
          <el-button size="small" type="primary" @click="submitForm">{{ $lang.submit }}</el-button>
          <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
        </el-form-item>
      </el-col>
    </el-form>
  </el-row>
</div>
</template>

<script>
// Baseline module fe46 in js/Other~f71cff67.e03f6792.js:1:3706
export default function (e, t, n) {
  "use strict";

  n.r(t);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (n("96cf"), n("1da1")),
    u = n("a494"),
    i = {
      data: function () {
        return {
          generalOtherFormData: {
            clients_profoptional: [],
            clients_profuneditable: [],
            show_cancel: "0",
            aff_report: "0",
            display_errors: "0",
            sql_error_reporting: "0",
            hooks_debug_mode: "0"
          },
          generalOtherFormRules: {},
          clients_profoptionalOptions: [],
          clients_profuneditableOptions: []
        };
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var n, r, a, o, i, c;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(u["j"])();
                case 2:
                  if (n = t.sent, r = n.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  for (a in e.clients_profoptionalOptions = [], r.data.clients_profoptional_list) o = {
                    value: a,
                    label: r.data.clients_profoptional_list[a]
                  }, e.clients_profoptionalOptions.push(o);
                  for (i in e.clients_profuneditableOptions = [], r.data.clients_profuneditable_list) c = {
                    value: i,
                    label: r.data.clients_profuneditable_list[i]
                  }, e.clients_profuneditableOptions.push(c);
                  e.generalOtherFormData = r.data.config_value, e.generalOtherFormData.clients_profoptional = r.data.config_value.clients_profoptional_checked, e.generalOtherFormData.clients_profuneditable = r.data.config_value.clients_profuneditable_checked;
                case 13:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.generalOtherForm.validate(function () {
            var t = Object(o["a"])(regeneratorRuntime.mark(function t(n) {
              var r, a;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!n) {
                      t.next = 12;
                      break;
                    }
                    return t.next = 3, Object(u["v"])(e.generalOtherFormData);
                  case 3:
                    if (r = t.sent, a = r.data, 200 === a.status) {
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
          this.$refs.generalOtherForm.resetFields(), this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    c = i,
    l = n("2877"),
    f = Object(l["a"])(c, r, a, !1, null, "0445d179", null);
  t["default"] = f.exports;
}
</script>
