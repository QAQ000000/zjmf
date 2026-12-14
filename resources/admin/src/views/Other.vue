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
            sql_error_reporting: "0"
          },
          generalOtherFormRules: {},
          clients_profoptionalOptions: [],
          clients_profuneditableOptions: []
        };
      },
      methods: {
        async getData() {
          const {data} = await Object(u["j"])();
          if (data.status !== 200) return false;
          const config = data.data;
          this.clients_profoptionalOptions = [];
          for (const value in config.clients_profoptional_list) {
            this.clients_profoptionalOptions.push({value, label: config.clients_profoptional_list[value]});
          }
          this.clients_profuneditableOptions = [];
          for (const value in config.clients_profuneditable_list) {
            this.clients_profuneditableOptions.push({value, label: config.clients_profuneditable_list[value]});
          }
          this.generalOtherFormData = config.config_value;
          this.generalOtherFormData.clients_profoptional = config.config_value.clients_profoptional_checked;
          this.generalOtherFormData.clients_profuneditable = config.config_value.clients_profuneditable_checked;
        },
        submitForm: function () {
          this.$refs.generalOtherForm.validate(async valid => {
            if (!valid) return false;
            const {data} = await Object(u["v"])(this.generalOtherFormData);
            if (data.status !== 200) {
              this.$message({message: data.msg, type: "error"});
              return false;
            }
            this.$message({message: data.msg, type: "success"});
            this.getData();
          });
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
