<template>
<div>
  <el-row class="topform_wrap">
    <el-form size="mini" label-position="top">
      <el-form-item :label="$lang.verification_code_mode">
        <el-select v-model="activeDriver" @change="selectDriver">
          <el-option v-for="driver in drivers" :key="driver.key" :label="driver.title" :value="driver.key"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item label="触发模式">
        <el-select v-model="triggerMode">
          <el-option label="关闭" value="off"></el-option>
          <el-option label="始终触发" value="always"></el-option>
          <el-option label="失败阈值触发" value="threshold"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item v-if="triggerMode === 'threshold'" :label="$lang.error_cs_tips_text">
        <el-input-number v-model="threshold" :min="1" :max="30" :precision="0"></el-input-number>
      </el-form-item>
      <el-form-item v-if="activeDriver !== 'image'" label="后台登录使用系统图片验证码">
        <el-switch v-model="adminFallback" :active-value="1" :inactive-value="0"></el-switch>
      </el-form-item>
      <el-form-item v-for="field in visibleFields" :key="activeDriver + ':' + field.key"
        :label="field.label" :required="field.required">
        <el-input v-if="field.secret || field.type === 'password'" v-model="driverConfig[field.key]" type="password"
          autocomplete="new-password" :placeholder="hasSavedSecret(field) ? '********' : ''"></el-input>
        <el-input-number v-else-if="field.type === 'number'" v-model="driverConfig[field.key]"></el-input-number>
        <el-select v-else-if="field.type === 'select'" v-model="driverConfig[field.key]">
          <el-option v-for="option in fieldOptions(field)" :key="option.value" :label="option.label" :value="option.value"></el-option>
        </el-select>
        <el-radio-group v-else-if="field.type === 'radio'" v-model="driverConfig[field.key]">
          <el-radio v-for="option in fieldOptions(field)" :key="option.value" :label="option.value">{{ option.label }}</el-radio>
        </el-radio-group>
        <el-switch v-else-if="field.type === 'switch'" v-model="driverConfig[field.key]"></el-switch>
        <el-input v-else v-model="driverConfig[field.key]"></el-input>
      </el-form-item>
      <div v-if="activeDriver === 'image'" class="bg-capcha">
                <el-form-item :label="$lang.img_code_zh" prop="captcha_combination">
                  <el-radio-group size="mini" v-model="driverConfig.captcha_combination">
                    <div class="radio-button-group">
                      <div class="radio-button" :class='{   "radio-button-check": "1" === driverConfig.captcha_combination }'>
                        <el-radio label="1">{{ $lang.number }}</el-radio>
                        <img class="img" :src="imageExamples[0]" alt="">
                      </div>
                      <div class="radio-button" :class='{   "radio-button-check": "2" === driverConfig.captcha_combination }'>
                        <el-radio label="2">{{ $lang.number_and_letter }}</el-radio>
                        <img class="img" :src="imageExamples[1]" alt="">
                      </div>
                      <div class="radio-button" :class='{   "radio-button-check": "3" === driverConfig.captcha_combination }'>
                        <el-radio label="3">{{ $lang.letter }}</el-radio>
                        <img class="img" :src="imageExamples[2]" alt="">
                      </div>
                    </div>
                  </el-radio-group>
                </el-form-item>
      </div>
      <div class="bg-capcha">
                <el-form-item :label="$lang.please_select_img_code_open_fw"></el-form-item>
                <el-form-item :label="$lang.customer_registration">
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_register_phone_captcha">{{ $lang.cellphone }}</el-checkbox>
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_register_email_captcha">{{ $lang.email }}</el-checkbox>
                </el-form-item>
                <el-form-item :label="$lang.customer_login">
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_login_phone_captcha">{{ $lang.cellphone }}</el-checkbox>
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_login_email_captcha">{{ $lang.email }}</el-checkbox>
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_login_id_captcha">ID</el-checkbox>
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_login_code_captcha">{{ $lang.verification_code }}</el-checkbox>
                </el-form-item>
                <el-form-item :label="$lang.forget_password1">
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_phone_forgetpwd_captcha">{{ $lang.phone_retriecal }}</el-checkbox>
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_email_forgetpwd_captcha">{{ $lang.email_retriecal }}</el-checkbox>
                </el-form-item>
                <el-form-item :label="$lang.security_center">
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_setpwd_captcha">{{ $lang.setting_password }}</el-checkbox>
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_resetpwd_captcha">{{ $lang.change_password }}</el-checkbox>
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_phone_bind_captcha">{{ $lang.mobile_bind }}</el-checkbox>
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_email_bind_captcha">{{ $lang.email_bind }}</el-checkbox>
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_cancel_sms_captcha">{{ $lang.cancel_login_reminder_sms }}</el-checkbox>
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_cancel_email_captcha">{{ $lang.cancel_login_reminder_email }}</el-checkbox>
                </el-form-item>
                <el-form-item :label="$lang.background_login">
                  <el-checkbox :true-label="1" :false-label="0" v-model="formData.allow_login_admin_captcha">{{ $lang.background_login }}</el-checkbox>
                </el-form-item>
      </div>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" :disabled="!drivers.length" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="getData">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<script>
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  requireModule("96cf");
  requireModule("1da1");
  var api = requireModule("a494");
  requireModule("ce3c");
  var switches = [
    "allow_register_phone_captcha", "allow_register_email_captcha",
    "allow_login_phone_captcha", "allow_login_email_captcha", "allow_login_id_captcha", "allow_login_code_captcha",
    "allow_phone_forgetpwd_captcha", "allow_email_forgetpwd_captcha", "allow_setpwd_captcha", "allow_resetpwd_captcha",
    "allow_phone_bind_captcha", "allow_email_bind_captcha", "allow_cancel_sms_captcha", "allow_cancel_email_captcha",
    "allow_login_admin_captcha"
  ];

  var component = {
    data: function () {
      return {
        drivers: [], configs: {}, activeDriver: "image", driverConfig: {}, triggerMode: "off",
        threshold: 3, adminFallback: 0, formData: {}, btnLoading: false,
        imageExamples: [requireModule("7cec"), requireModule("62eec"), requireModule("241c8")]
      };
    },
    computed: {
      fields: function () {
        var driver = this.drivers.find(item => item.key === this.activeDriver);
        return driver ? driver.fields : [];
      },
      visibleFields: function () {
        return this.fields.filter(field => this.activeDriver !== "image" || field.key !== "captcha_combination");
      }
    },
    methods: {
      fieldOptions: function (field) {
        return Object.entries(field.options || {}).map(([key, label]) => ({
          value: typeof field.default === "number" ? Number(key) : key, label: String(label)
        }));
      },
      hasSavedSecret: function (field) {
        return field.secret && this.configs[this.activeDriver]?.[field.key] === "********";
      },
      selectDriver: function () {
        var config = this.configs[this.activeDriver] || {};
        this.driverConfig = Object.fromEntries(this.fields.map(field => {
          var value = config[field.key] == null ? field.default : config[field.key];
          if (field.secret) value = "";
          else if (field.type === "number") value = Number(value);
          else if (this.activeDriver === "image" && field.key === "captcha_combination") value = String(value);
          return [field.key, value];
        }));
      },
      getData: async function () {
        try {
          var {data: response} = await api["e"]();
          if (response.status !== 200) return this.$message.error(response.msg);
          var data = response.data;
          this.drivers = data.drivers;
          this.configs = data.driver_configs;
          this.activeDriver = data.active_driver;
          this.triggerMode = data.trigger_mode;
          this.threshold = data.threshold;
          this.adminFallback = data.admin_fallback_image;
          this.formData = Object.fromEntries(switches.map(key => [key, Number(data[key]) || 0]));
          this.selectDriver();
        } catch {
          this.$message.error(this.$lang.verification_code_setting);
        }
      },
      submitForm: async function () {
        if (!Number.isInteger(this.threshold) || this.threshold < 1 || this.threshold > 30) {
          return this.$message.error(this.$lang.error_cs_tips_text_pla);
        }
        var config = Object.assign({}, this.driverConfig);
        for (var field of this.fields) {
          if (field.secret && !config[field.key]) delete config[field.key];
        }
        this.btnLoading = true;
        try {
          var {data: response} = await api["E"]({
            ...this.formData, active_driver: this.activeDriver, trigger_mode: this.triggerMode,
            threshold: this.threshold, admin_fallback_image: this.adminFallback, driver_config: config
          });
          if (response.status !== 200) return this.$message.error(response.msg);
          this.$message.success(response.msg);
          await this.getData();
        } catch {
          this.$message.error(this.$lang.verification_code_setting);
        } finally {
          this.btnLoading = false;
        }
      }
    },
    created: function () {
      this.getData();
    }
  };
  requireModule("711c");
  var normalize = requireModule("2877");
  exports.default = normalize["a"](component, __adminRender0, __adminStaticRenderFns0, !1, null, "4308f7f0", null).exports;
}
</script>

<style scoped data-scope="data-v-4308f7f0">
.bg-capcha {
  padding-top: 20px;
  padding-left: 20px;
  background-color: #f5f4f7;
  border-radius: 4px;
  border: 1px solid #eaeaea;
}
.bg-capcha::v-deep .el-checkbox__label {
  font-size: 12px;
  min-width: 48px;
}
.bg-capcha .radio-button-group {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -ms-flex-wrap: wrap;
  flex-wrap: wrap;
}
.bg-capcha .radio-button-group .radio-button {
  margin: 10px 0;
  padding-left: 15px;
  margin-right: 20px;
  width: 135px;
  height: 100px;
  background-color: #fff;
  border-radius: 4px;
  border: 1px solid #eaeaea;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
}
.bg-capcha .radio-button-group .radio-button .img {
  margin-top: 10px;
  width: 118px;
  height: 30px;
}
.bg-capcha .radio-button-group .radio-button-check {
  border: 1px solid #2f54ea;
}
</style>
