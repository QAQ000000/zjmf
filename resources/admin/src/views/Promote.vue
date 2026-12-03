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
            <el-form-item :label="$lang.promotion_revenue_bfb" prop="affiliate_bates">
              <el-row>
                <el-col :span="8">
                  <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :min="0" :disabled='"1" !== generalPromoteFormData.affiliate_enabled' v-model="generalPromoteFormData.affiliate_bates"></el-input-number>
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
            <el-form-item :label="$lang.promotion_payment_amount" prop="affiliate_withdraw">
              <el-row>
                <el-col :span="8">
                  <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :min="0" :disabled='"1" !== generalPromoteFormData.affiliate_enabled' v-model="generalPromoteFormData.affiliate_withdraw"></el-input-number>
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
              <el-select clearable :style='{   width: "100%" }' size="small" :placeholder="$lang.support_request_department_pla" :disabled='"1" !== generalPromoteFormData.affiliate_enabled' v-model="generalPromoteFormData.affiliate_department">
                <el-option v-for="e in affiliate_departmentOptions" :key="e.id" :label="e.name" :value="e.id"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.support_href" prop="affiliate_url">
              <el-input size="small" :placeholder="$lang.support_href_pla" clearable="" :disabled='"1" !== generalPromoteFormData.affiliate_enabled' v-model="generalPromoteFormData.affiliate_url"></el-input>
            </el-form-item>
          </el-col>
        </el-row>
      </el-col>
      <el-col :span="6" :offset="9">
        <el-form-item>
          <el-button size="small" type="primary" :disabled="!formReady" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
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
  a("a9e3");
  a("96cf");
  a("1da1");
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    i = a("a494"),
    l = {
      data: function () {
        return {
          generalPromoteFormData: {
            affiliate_enabled: "0",
            affiliate_bates: void 0,
            affiliate_bonusde_posit: void 0,
            affiliate_withdraw: void 0,
            affiliate_delay_commission: void 0,
            affiliate_department: void 0,
            affiliate_url: void 0
          },
          generalPromoteFormRules: {},
          affiliate_departmentOptions: [],
          formReady: false
        };
      },
      methods: {
        async getData() {
          this.formReady = false;
          try {
            const {data: result} = await i.k();
            if (result.status !== 200) {
              this.$message.error(result.msg);
              return;
            }
            const {config_value: config, department_list: departments} = result.data;
            this.affiliate_departmentOptions = (departments || []).map(department => ({
              id: Number(department.id),
              name: department.name
            }));
            this.generalPromoteFormData = {
              ...config,
              affiliate_enabled: String(config.affiliate_enabled ?? 0),
              affiliate_bates: Number(config.affiliate_bates ?? 0),
              affiliate_bonusde_posit: Number(config.affiliate_bonusde_posit ?? 0),
              affiliate_withdraw: Number(config.affiliate_withdraw ?? 0),
              affiliate_delay_commission: Number(config.affiliate_delay_commission ?? 0),
              affiliate_department: Number(config.affiliate_department) || "",
              affiliate_url: config.affiliate_url ?? "",
              affiliate_invited: config.affiliate_invited ?? 0,
              affiliate_cookie: config.affiliate_cookie ?? 0,
              affiliate_is_reorder: config.affiliate_is_reorder ?? 0,
              affiliate_is_renew: config.affiliate_is_renew ?? 0
            };
            this.formReady = true;
          } catch {
            this.$message.error(this.$lang.request_failed);
          }
        },
        submitForm() {
          if (!this.formReady) return;
          this.$refs.generalPromoteForm.validate(async valid => {
            if (!valid) return;
            try {
              const {data: result} = await i.w(this.generalPromoteFormData);
              if (result.status !== 200) {
                this.$message.error(result.msg);
                return;
              }
              this.$message.success(result.msg);
              await this.getData();
            } catch {
              this.$message.error(this.$lang.request_failed);
            }
          });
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
