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
    o = n("a9e3"),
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
        async getData() {
          const {data} = await Object(u["h"])();
          if (data.status !== 200) return false;
          const config = data.data;
          this.date_formatOptions = [];
          for (const value in config.date_format_option) {
            this.date_formatOptions.push({value, label: config.date_format_option[value]});
          }
          this.client_date_formatOptions = [];
          for (const value in config.client_date_format_option) {
            this.client_date_formatOptions.push({value, label: config.client_date_format_option[value]});
          }
          this.languageOptions = [];
          for (const value in config.language_option) {
            this.languageOptions.push({value, label: config.language_option[value]});
          }
          this.default_countryOptions = config.default_country_option;
          this.generalLocalFormData = config.config_value;
          this.generalLocalFormData.default_country = Number(config.config_value.default_country);
        },
        submitForm: function () {
          this.$refs.generalLocalForm.validate(async valid => {
            if (!valid) return false;
            this.btnLoading = true;
            const {data} = await Object(u["t"])(this.generalLocalFormData);
            if (data.status !== 200) {
              this.$message({message: data.msg, type: "error"});
            } else {
              this.$message({message: data.msg, type: "success"});
              this.getData();
            }
            this.btnLoading = false;
          });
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
