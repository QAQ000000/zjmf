<template>
<div class="generalsafe">
  <el-row :gutter="15">
    <el-col :span="12" :offset="6">
      <el-form ref="generalSafeForm" :model="generalSafeFormData" :rules="generalSafeFormRules" label-width="190px">
        <el-form-item :label="$lang.pwd_strength" prop="required_pwstrength">
          <el-select style="width: 100%" size="small" :disabled="loading || saving" :placeholder="$lang.pwd_strength_pla" v-model="generalSafeFormData.required_pwstrength">
            <el-option v-for="option in required_pwstrengthOptions" :key="option.value" :label="option.label" :value="option.value"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item v-for="field in policyFields" :key="field.key" :label="field.label" :prop="field.key">
          <el-input-number :key="field.key + ':' + (loading || saving)" size="small" :controls="false" :min="field.min" :max="field.max" :disabled="loading || saving" v-model="generalSafeFormData[field.key]"></el-input-number>
          <span v-if="field.unit">{{ field.unit }}</span>
        </el-form-item>
        <el-form-item v-for="field in loginMethods" :key="field.key" :label="field.label">
          <el-switch v-model="generalSafeFormData[field.key]" :active-value="1" :inactive-value="0" :disabled="loading || saving" />
        </el-form-item>
        <el-form-item label="OAuth 回调白名单" prop="oauth_redirect_allowlist">
          <el-input type="textarea" :rows="3" :maxlength="8192" placeholder="每行一个完整回调地址" :disabled="loading || saving" v-model="generalSafeFormData.oauth_redirect_allowlist"></el-input>
        </el-form-item>
        <el-form-item>
          <el-button size="small" type="primary" :loading="saving" :disabled="loading || !formReady" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
          <el-button size="small" :disabled="loading || saving" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
        </el-form-item>
      </el-form>
    </el-col>
  </el-row>
</div>
</template>

<script>
// Baseline module ffae in js/Safe~f71cff67.1ddc8075.js:1:3705
export default function (e, t, n) {
  "use strict";

  n.r(t);
  n("96cf");
  n("1da1");
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    u = n("a494"),
    loginMethods = [
      {key: "client_email_code_login", label: "客户邮箱验证码登录"},
      {key: "client_passkey_login", label: "客户 Passkey 登录"},
      {key: "admin_email_code_login", label: "管理员邮箱验证码登录"},
      {key: "admin_passkey_login", label: "管理员 Passkey 登录"}
    ],
    policyFields = [
      {key: "admin_login_pair_limit", label: "管理员账号与IP失败次数", min: 1, max: 50, value: 5},
      {key: "admin_login_ip_limit", label: "管理员单IP失败次数", min: 5, max: 500, value: 30},
      {key: "admin_login_window", label: "登录计数窗口", min: 30, max: 3600, value: 300, unit: "秒"},
      {key: "admin_login_cooldown", label: "登录限制时长", min: 30, max: 1800, value: 300, unit: "秒"},
      {key: "client_login_pair_limit", label: "客户账号与IP失败次数", min: 1, max: 50, value: 5},
      {key: "client_login_ip_limit", label: "客户单IP失败次数", min: 5, max: 500, value: 30},
      {key: "client_login_window", label: "客户登录计数窗口", min: 30, max: 3600, value: 300, unit: "秒"},
      {key: "client_login_cooldown", label: "客户登录限制时长", min: 30, max: 1800, value: 300, unit: "秒"},
      {key: "resource_api_login_pair_limit", label: "资源池账号与IP失败次数", min: 1, max: 50, value: 5},
      {key: "resource_api_login_ip_limit", label: "资源池单IP失败次数", min: 5, max: 500, value: 30},
      {key: "resource_api_login_window", label: "资源池登录计数窗口", min: 30, max: 3600, value: 300, unit: "秒"},
      {key: "resource_api_login_cooldown", label: "资源池登录限制时长", min: 30, max: 1800, value: 300, unit: "秒"},
      {key: "password_reset_code_ttl", label: "重置验证码有效期", min: 60, max: 1800, value: 600, unit: "秒"},
      {key: "password_reset_max_attempts", label: "重置验证码尝试次数", min: 1, max: 10, value: 5}
    ],
    validPolicyValue = (value, field) => Number.isInteger(value) && value >= field.min && value <= field.max,
    validAllowlist = value => {
      if (typeof value !== "string" || value.length > 8192) return false;
      const lines = value.split(/\r\n|\r|\n/).map(line => line.trim()).filter(Boolean);
      return lines.length <= 50 && lines.every(line => {
        try {
          const url = new URL(line);
          return /^https?:\/\//i.test(line) && ["http:", "https:"].includes(url.protocol) &&
            !url.username && !url.password && !/[\s\\*\u0000-\u001f\u007f]/.test(line);
        } catch (_) { return false; }
      });
    },
    i = {
      data: function () {
        const values = {required_pwstrength: "", oauth_redirect_allowlist: ""};
        loginMethods.forEach(field => {values[field.key] = 0;});
        const rules = {
          required_pwstrength: [{required: true, message: "请选择密码强度", trigger: "change"}],
          oauth_redirect_allowlist: [{validator: (rule, value, callback) => callback(validAllowlist(value) ? undefined :
            new Error("请输入有效的回调地址，每行一个，最多50条")), trigger: "blur"}]
        };
        policyFields.forEach(field => {
          values[field.key] = field.value;
          rules[field.key] = [{
            validator: (rule, value, callback) => callback(validPolicyValue(value, field) ? undefined :
              new Error(field.label + "需为" + field.min + "至" + field.max + "的整数")),
            trigger: "blur"
          }];
        });
        return {
          generalSafeFormData: values,
          generalSafeFormRules: rules,
          required_pwstrengthOptions: [],
          policyFields, loginMethods,
          loading: false,
          saving: false,
          formReady: false,
          loadVersion: 0
        };
      },
      methods: {
        async getData() {
          const version = ++this.loadVersion;
          this.loading = true;
          try {
            const response = (await Object(u["m"])()).data;
            if (version !== this.loadVersion) return false;
            if (response.status !== 200) throw new Error(response.msg || "加载失败");
            const {config_value: config, pass_strength_list: strengths} = response.data;
            const options = Object.entries(strengths).map(([value, label]) => ({value, label}));
            const values = {required_pwstrength: config.required_pwstrength, oauth_redirect_allowlist: config.oauth_redirect_allowlist ?? ""};
            policyFields.forEach(field => {
              const value = config[field.key];
              values[field.key] = typeof value === "number" || (typeof value === "string" && value.trim() !== "") ? Number(value) : undefined;
            });
            loginMethods.forEach(field => {values[field.key] = Number(config[field.key] || 0);});
            this.required_pwstrengthOptions = options;
            this.generalSafeFormData = values;
            this.formReady = true;
            if (this.$refs.generalSafeForm) this.$refs.generalSafeForm.clearValidate();
            return true;
          } catch (error) {
            if (version === this.loadVersion && !error.__CANCEL__) {
              this.$message({message: error.message || "加载失败", type: "error"});
            }
            return false;
          } finally {
            if (version === this.loadVersion) this.loading = false;
          }
        },
        async submitForm() {
          if (this.loading || this.saving || !this.formReady) return false;
          this.saving = true;
          try {
            const valid = await new Promise(resolve => this.$refs.generalSafeForm.validate(resolve));
            if (!valid) return false;
            const values = this.generalSafeFormData;
            const payload = {required_pwstrength: values.required_pwstrength, oauth_redirect_allowlist: values.oauth_redirect_allowlist};
            if (!this.required_pwstrengthOptions.some(option => option.value === payload.required_pwstrength) ||
                !validAllowlist(payload.oauth_redirect_allowlist) ||
                !policyFields.every(field => validPolicyValue(values[field.key], field))) return false;
            policyFields.forEach(field => {payload[field.key] = values[field.key];});
            loginMethods.forEach(field => {payload[field.key] = values[field.key];});
            const response = (await Object(u["y"])(payload)).data;
            if (response.status !== 200) throw new Error(response.msg || "保存失败");
            this.$message({message: response.msg || "保存成功", type: "success"});
            return true;
          } catch (error) {
            if (!error.__CANCEL__) this.$message({message: error.message || "保存失败", type: "error"});
            return false;
          } finally {
            this.saving = false;
          }
        },
        resetForm() {
          if (this.loading || this.saving) return false;
          return this.getData();
        }
      },
      created: function () {
        this.getData();
      },
      beforeDestroy: function () {
        this.loadVersion++;
      }
    },
    l = n("2877"),
    s = Object(l["a"])(i, r, a, !1, null, "500dc672", null);
  t["default"] = s.exports;
}
</script>
