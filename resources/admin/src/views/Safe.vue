<template>
<div class="generalsafe">
  <el-row :gutter="15">
    <el-form ref="generalSafeForm" :model="generalSafeFormData" :rules="generalSafeFormRules" label-width="150px">
      <el-col :span="12" :offset="6">
        <el-row :gutter="15">
          <el-col :span="24">
            <el-form-item :label="$lang.pwd_strength" prop="required_pwstrength">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.pwd_strength_pla" v-model="generalSafeFormData.required_pwstrength">
                <el-option v-for="(e, t) in required_pwstrengthOptions" :key="t" :label="e.label" :value="e.value"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.admin_not_log_time" prop="invalid_logins_banlength">
              <el-row>
                <el-col :span="8">
                  <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :min="0" v-model="generalSafeFormData.invalid_logins_banlength"></el-input-number>
                </el-col>
                <el-col :span="15" :offset="1">{{ $lang.admin_not_log_time_tips }}</el-col>
              </el-row>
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
// Baseline module ffae in js/Safe~f71cff67.1ddc8075.js:1:3705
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
          generalSafeFormData: {
            required_pwstrength: void 0,
            invalid_logins_banlength: void 0
          },
          generalSafeFormRules: {},
          required_pwstrengthOptions: []
        };
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var n, r, a, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(u["m"])();
                case 2:
                  if (n = t.sent, r = n.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  for (a in e.required_pwstrengthOptions = [], r.data.pass_strength_list) o = {
                    value: a,
                    label: r.data.pass_strength_list[a]
                  }, e.required_pwstrengthOptions.push(o);
                  e.generalSafeFormData = r.data.config_value;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.generalSafeForm.validate(function () {
            var t = Object(o["a"])(regeneratorRuntime.mark(function t(n) {
              var r, a;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!n) {
                      t.next = 12;
                      break;
                    }
                    return t.next = 3, Object(u["y"])(e.generalSafeFormData);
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
          this.$refs.generalSafeForm.resetFields(), this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    c = i,
    l = n("2877"),
    s = Object(l["a"])(c, r, a, !1, null, "500dc672", null);
  t["default"] = s.exports;
}
</script>
