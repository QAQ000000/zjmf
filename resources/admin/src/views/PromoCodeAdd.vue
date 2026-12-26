<template>
<div class="add">
  <h2>{{ $route.query.id ? $lang.edit : $lang.add }}{{ $lang.promotion_code }}</h2>
  <el-divider></el-divider>
  <el-row :gutter="15">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth">
      <el-col :xs="24" :sm="16" :md="16" :lg="12">
        <el-row :gutter="15">
          <el-col :span="24">
            <el-form-item :label="$lang.promotion_code" prop="code">
              <el-input :style='{   width: "110%" }' size="small" :placeholder="$lang.enter_promotion_code" clearable="" v-model="formData.code">
                <el-button slot="append" size="small" @click="randomPromo(8)">{{ $lang.create_promotion_code }}</el-button>
              </el-input>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.type" prop="type">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_type" clearable="" v-model="formData.type">
                <el-option v-for="(e, t) in typeOptions" :key="t" :label="e.label" :value="e.value" :disabled="e.disabled"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item label="适用场景">
              <el-checkbox-group v-model="scenes" :min="1" @change="changeScenes">
                <el-checkbox :label="1">新购</el-checkbox>
                <el-checkbox :label="2">续费</el-checkbox>
                <el-checkbox :label="4">升级</el-checkbox>
              </el-checkbox-group>
              <div v-if="scenes.includes(2)" class="el-form-item__tip">续费仅优惠本次。百分比填 90 表示九折，固定金额每单减免一次。</div>
            </el-form-item>
          </el-col>
          <el-col v-if="scenes.includes(1)" :span="24">
            <el-form-item :label="$lang.is_it_revolving_offer" prop="recurring">
              <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.start_using" v-model="formData.recurring"></el-switch>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.discount" prop="value">
              <el-input :style='{   width: "100%" }' size="small" :placeholder='"percent" === formData.type ? $lang.please_enter_discount : " "' clearable="" :suffix-icon='"percent" === formData.type ? "iconfont icon-80" : ""' v-model="formData.value"></el-input>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.agents_available">
              <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.start_using" v-model="formData.is_discount"></el-switch>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.for" prop="appliesto">
              <el-select :style='{   width: "100%" }' size="small" filterable="" collapse-tags="" multiple="" :placeholder="$lang.for_pla" v-model="formData.appliesto">
                <el-option-group v-for="t in appliestoOptions" :key="t.id" class="specWarpper" :label="t.name" @click.native='clickSelectGroup(t, "appliesto", "product")'>
                  <el-option v-for="(e, t) in t.product" :key='e.id + "a1sd" + t' :label="e.name" :value="e.id"></el-option>
                </el-option-group>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.need" prop="requires">
              <el-select :style='{   width: "100%" }' size="small" filterable="" collapse-tags="" multiple="" :placeholder="$lang.for_pla" v-model="formData.requires">
                <el-option-group v-for="t in requiresOptions" :key="t.id" class="specWarpper" :label="t.name" @click.native='clickSelectGroup(t, "requires", "product")'>
                  <el-option v-for="(e, t) in t.product" :key='e.id + "a1sd" + t' :label="e.name" :value="e.id"></el-option>
                </el-option-group>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item label="" prop="requires_exist">
              <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.need_active" v-model="formData.requires_exist"></el-switch>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.settiement_cycle_product_service" prop="cycles">
              <el-checkbox-group v-model="formData.cycles">
                <el-checkbox v-for="(t, a) in cyclesOptions" :key="a" :label="t.value" :disabled="t.disabled">{{ t.label }}</el-checkbox>
              </el-checkbox-group>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.start_time" prop="start_time">
              <el-date-picker :style='{   width: "100%" }' size="small" format="yyyy-MM-dd" value-format="timestamp" :placeholder="$lang.select_start_time" clearable="" v-model="formData.start_time"></el-date-picker>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.failure_time" prop="expiration_time">
              <el-date-picker :style='{   width: "100%" }' size="small" format="yyyy-MM-dd" value-format="timestamp" :placeholder="$lang.failure_time_pla" clearable="" v-model="formData.expiration_time"></el-date-picker>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.maximum_usage" prop="max_times">
              <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.maximum_usage_pla" clearable="" v-model="formData.max_times"></el-input>
            </el-form-item>
          </el-col>
          <el-col v-if="scenes.includes(4)" :span="24">
            <el-form-item :label="$lang.up_down_product_config" prop="lifelong">
              <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.up_down_product_config_active" v-model="formData.lifelong"></el-switch>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.onetime" prop="one_time">
              <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.onetime_active" v-model="formData.one_time"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if="!scenes.includes(2)" :span="24">
            <el-form-item :label="$lang.new_reg_user" prop="only_new_client">
              <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.new_reg_user_active" v-model="formData.only_new_client"></el-switch>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.existing_user" prop="only_old_client">
              <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.existing_user_active" v-model="formData.only_old_client"></el-switch>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.user_can_only_once" prop="once_per_client">
              <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.user_can_only_once_active" v-model="formData.once_per_client"></el-switch>
            </el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item :label="$lang.admin_remark" prop="notes">
              <el-input :style='{   width: "100%" }' size="small" type="textarea" :placeholder="$lang.enter_admin_remark" :autosize="{   minRows: 4,   maxRows: 4 }" v-model="formData.notes"></el-input>
            </el-form-item>
          </el-col>
          <el-col v-if="scenes.includes(4) && formData.upgrades" :span="24">
            <el-divider></el-divider>
            <el-row :gutter="15">
              <el-col v-if='"option" === formData.upgrade_type' :span="24">
                <el-form-item :label="$lang.upgrade_configuration_options" prop="upgrade_options">
                  <el-select :style='{   width: "100%" }' size="small" multiple="" filterable="" collapse-tags="" :placeholder="$lang.please_select_needs" v-model="formData.upgrade_options">
                    <el-option-group v-for="t in upgrade_optionsOptions" :key="t.id" class="specWarpper" :label="t.name" @click.native='clickSelectGroup(t, "upgrade_options", "options")'>
                      <el-option v-for="(e, t) in t.options" :key="t" :label="e.option_name" :value="e.id"></el-option>
                    </el-option-group>
                  </el-select>
                </el-form-item>
              </el-col>
            </el-row>
          </el-col>
        </el-row>
      </el-col>
      <el-col style="opacity: 0" :xs="24" :sm="4" :md="4" :lg="6">.</el-col>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 5486 in js/PromoCodeAdd~31ecd969.f088be51.js:1:3344
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (r("99af"), r("4de4"), r("4160"), r("caad"), r("d81d"), r("45fc"), r("a434"), r("d3b7"), r("4d63"), r("ac1f"), r("25f0"), r("6062"), r("2532"), r("3ca3"), r("159b"), r("ddb0")),
    i = r("2909"),
    l = r("6a8e"),
    s = r("f235"),
    c = {
      metaInfo: {
        title: window.zjmf_cw_lang.promotion_code
      },
      data: function () {
        return {
          clickGroup: [],
          scenes: [1],
          formData: {
            is_discount: 1,
            code: void 0,
            type: void 0,
            recurring: 0,
            recurfor: void 0,
            value: void 0,
            appliesto: void 0,
            requires: void 0,
            requires_exist: !1,
            cycles: [],
            start_time: null,
            expiration_time: null,
            max_times: void 0,
            lifelong: !1,
            one_time: !1,
            only_new_client: !1,
            only_old_client: !1,
            once_per_client: !1,
            notes: void 0,
            upgrades: !1,
            upgrade_type: void 0,
            upgrade_value: void 0,
            upgrade_value_type: void 0,
            upgrade_options: void 0
          },
          rules: {
            code: [{
              required: !0,
              message: this.$lang.enter_promotion_code,
              trigger: "blur"
            }],
            type: [],
            recurring: [],
            recurfor: [],
            value: [],
            appliesto: [],
            requires: [],
            requires_exist: !1,
            cycles: [],
            start_time: [],
            expiration_time: [],
            max_times: [],
            lifelong: !1,
            one_time: !1,
            only_new_client: !1,
            only_old_client: !1,
            once_per_client: !1,
            notes: [],
            upgrades: !1,
            upgrade_type: [],
            upgrade_value: [],
            upgrade_value_type: [],
            upgrade_options: []
          },
          typeOptions: [],
          recurringOptions: [{
            label: this.$lang.start_using,
            value: 1
          }],
          appliestoOptions: [],
          requiresOptions: [],
          cyclesOptions: [],
          upgrade_typeOptions: [{
            label: this.$lang.product,
            value: "product"
          }, {
            label: this.$lang.configurable_options,
            value: "option"
          }],
          upgrade_value_typeOptions: [],
          upgrade_optionsOptions: [],
          labelWidth: window.document.body.clientWidth > 768 ? "150px" : null,
          btnLoading: !1
        };
      },
      methods: {
        changeScenes: function (scenes) {
          if (scenes.includes(2)) {
            this.formData.only_new_client = 0;
            if (!this.$route.query.id && !this.renewSelected) this.formData.is_discount = 0;
          }
          this.renewSelected = scenes.includes(2);
        },
        selectedGroup: function (e, t, r, a, n) {
          var o = this;
          if (e.includes(t)) (function () {
            for (var i = [], l = 0; l < r.length; l++) {
              var s = r[l];
              s.id === t && s[n].forEach(function (e) {
                i.push(e.id);
              });
            }
            var c = o.formData[a].concat(),
              u = c.filter(function (e) {
                return !i.includes(e);
              });
            o.formData[a] = u;
            for (var p = 0; p < e.length; p++) {
              var d = e[p];
              d === t && e.splice(p, 1);
            }
          })();else {
            e.push(t), e = Object(i["a"])(new Set(e));
            for (var l = r, s = 0; s < l.length; s++) {
              var c = l[s];
              if (t === c.id && c[n]) for (var u = 0; u < c[n].length; u++) {
                var p = c[n][u];
                this.formData[a].push(p.id);
              }
            }
            this.formData[a] = Object(i["a"])(new Set(this.formData[a]));
          }
        },
        clickSelectGroup: function (e, t, r) {
          e.choose ? this.formData[t] = this.formData[t].filter(function (t) {
            return !e[r].some(function (e) {
              return t === e.id;
            });
          }) : this.formData[t] = Object(i["a"])(new Set(this.formData[t].concat(e[r].map(function (e) {
            return e.id;
          })))), e.choose = !e.choose;
        },
        addInitData: async function () {
          var e = await Object(s["a"])(), t = e.data;
          this.objToArr(t.cycles, this.cyclesOptions), this.objToArr(t.type, this.typeOptions), this.objToArr(t.type_upgrade, this.upgrade_value_typeOptions);
        },
        editInitData: async function () {
          var e = await Object(s["d"])(this.$route.query.id), t = e.data;
          if (200 !== t.status) {
            this.$message.error(t.msg);
            return;
          }
          var a = t.promo_code;
          this.scenes = [1, 2, 4].filter(value => ((a.promotion_scope == null ? 5 : a.promotion_scope) & value) !== 0);
          "" === a.cycles && (a.cycles = []), this.objToArr(t.cycles, this.cyclesOptions), this.objToArr(t.type, this.typeOptions), this.objToArr(t.type_upgrade, this.upgrade_value_typeOptions), a.start_time = a.start_time ? 1e3 * a.start_time : null, a.expiration_time = a.expiration_time ? 1e3 * a.expiration_time : null, this.formData = a;
        },
        submitForm: function () {
          this.formData.promotion_scope = this.scenes.reduce((mask, value) => mask | value, 0);
          if (this.scenes.includes(2) && !['fixed', 'percent'].includes(this.formData.type)) {
            return this.$message.error('续费仅支持百分比折扣或固定减免');
          }
          var e = this;
          this.$route.query.id ? this.$route.query.id && this.$refs.elForm.validate(async function (t) {
            if (!t) {
              e.$message.error(e.$lang.please_complete_the_form);
              return;
            }
            e.formData.expiration_time = Math.round(e.formData.expiration_time), e.formData.start_time = Math.round(e.formData.start_time);
            var a = await Object(s["e"])(e.formData);
            200 !== a.data.status ? e.$message.error(a.data.msg) : (e.$message.success(a.data.msg), e.$router.push({
              name: "promoCode"
            }));
          }) : this.$refs.elForm.validate(async function (t) {
            if (!t) {
              e.$message.error(e.$lang.please_complete_the_form);
              return;
            }
            e.formData.expiration_time = Math.round(e.formData.expiration_time), e.formData.start_time = Math.round(e.formData.start_time), e.btnLoading = !0;
            var a = await Object(s["b"])(e.formData);
            200 !== a.data.status ? e.$message.error(a.data.msg) : (e.$message.success(a.data.msg), e.$router.push({
              name: "promoCode"
            })), e.btnLoading = !1;
          });
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        objToArr: function (e, t) {
          for (var r in e) {
            var a = {
              value: r,
              label: e[r]
            };
            t.push(a);
          }
        },
        randomPromo: function (e) {
          for (var t = "", r = parseInt(e), a = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, "a", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m", "n", "o", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z", "A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z"], n = 0; n < r; n++) {
            var o = Math.floor(62 * Math.random());
            t += a[o];
          }
          var i = /^(?=.*?[a-z])(?=.*?[A-Z])(?=.*?\d).*$/,
            l = new RegExp(i);
          l.test(t) ? (this.formData.code = t, this.$refs["elForm"].validateField("code")) : this.randomPromo(e);
        },
        getProductsList: async function () {
          var e = await Object(l["f"])(), t = e.data;
          if (200 !== t.status) {
            this.$message.error(t.msg);
            return;
          }
          this.appliestoOptions = t.client_groups, this.requiresOptions = t.client_groups;
        },
        productConfigOptions: async function () {
          var e = await Object(l["j"])(), t = e.data;
          if (200 !== t.status) {
            this.$message.error(t.msg);
            return;
          }
          for (var a = t.data.groups, n = 0; n < a.length; n++) a[n].options.length;
          this.upgrade_optionsOptions = a;
        }
      },
      created: function () {
        this.productConfigOptions(), this.getProductsList(), this.$route.query.id ? this.$route.query.id && this.editInitData() : this.addInitData();
      }
    },
    u = c,
    p = (r("15ca"), r("2877")),
    d = Object(p["a"])(u, a, n, !1, null, "610dc680", null);
  t["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-610dc680">
.add {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  overflow-y: auto;
  overflow-x: hidden;
  height: calc(100vh - 220px) !important;
  padding-bottom: 50px;
}
.specWarpper::v-deep .el-select-group__title {
  cursor: pointer;
}
.specWarpper::v-deep .el-select-group__title:hover {
  background-color: #f5f7fa;
}
.wrapper {
  position: relative;
}
.percentage {
  position: absolute;
  right: 125px;
  top: 50%;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
}
</style>
