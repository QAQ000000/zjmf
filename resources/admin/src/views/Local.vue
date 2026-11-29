<template>
<div class="generallocal">
  <el-row class="topform_wrap" :gutter="15">
    <el-form ref="generalLocalForm" :model="generalLocalFormData" :rules="generalLocalFormRules" :label-width="labelWidth" label-position="top">
      <el-form-item :label="$lang.default_language" prop="language">
        <span slot="label">&#32;{{ $lang.default_language }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.default_language_tips_text }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.default_language_pla" v-model="generalLocalFormData.language">
          <el-option v-for="(e, t) in languageOptions" :key="t" :label="e.label" :value="e.value"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.enable_language_menu" prop="allow_user_language">
        <el-switch active-value="1" inactive-value="0" :active-text="$lang.enable_language_menu_active_text" v-model="generalLocalFormData.allow_user_language"></el-switch>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module a386 in js/Local~f71cff67.e224fe8b.js:1:84
export default function (e, t, n) {
  "use strict";

  n.r(t);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    o = (n("a9e3"), n("96cf"), n("1da1")),
    u = n("a494"),
    l = {
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "170px" : null,
          generalLocalFormData: {
            charset: void 0,
            date_format: void 0,
            client_date_format: void 0,
            default_country: void 0,
            language: void 0,
            allow_user_language: "0",
            tel_cc_input: "0"
          },
          generalLocalFormRules: {
            language: [{
              required: !0,
              message: this.$lang.default_language_pla,
              trigger: "change"
            }]
          },
          date_formatOptions: [],
          client_date_formatOptions: [],
          default_countryOptions: [],
          languageOptions: [],
          btnLoading: !1
        };
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var n, a, r, o, l, c, i, g;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(u["h"])();
                case 2:
                  if (n = t.sent, a = n.data, 200 === a.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  for (r in e.date_formatOptions = [], a.data.date_format_option) o = {
                    value: r,
                    label: a.data.date_format_option[r]
                  }, e.date_formatOptions.push(o);
                  for (l in e.client_date_formatOptions = [], a.data.client_date_format_option) c = {
                    value: l,
                    label: a.data.client_date_format_option[l]
                  }, e.client_date_formatOptions.push(c);
                  for (i in e.languageOptions = [], a.data.language_option) g = {
                    value: i,
                    label: a.data.language_option[i]
                  }, e.languageOptions.push(g);
                  e.default_countryOptions = a.data.default_country_option, e.generalLocalFormData = a.data.config_value, e.generalLocalFormData.default_country = Number(a.data.config_value.default_country);
                case 15:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.generalLocalForm.validate(function () {
            var t = Object(o["a"])(regeneratorRuntime.mark(function t(n) {
              var a, r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!n) {
                      t.next = 10;
                      break;
                    }
                    return e.btnLoading = !0, t.next = 4, Object(u["t"])(e.generalLocalFormData);
                  case 4:
                    a = t.sent, r = a.data, 200 !== r.status ? e.$message({
                      message: r.msg,
                      type: "error"
                    }) : (e.$message({
                      message: r.msg,
                      type: "success"
                    }), e.getData()), e.btnLoading = !1, t.next = 11;
                    break;
                  case 10:
                    return t.abrupt("return", !1);
                  case 11:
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
          this.$refs.generalLocalForm.resetFields(), this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    c = l,
    i = n("2877"),
    g = Object(i["a"])(c, a, r, !1, null, "144decbf", null);
  t["default"] = g.exports;
}
</script>
