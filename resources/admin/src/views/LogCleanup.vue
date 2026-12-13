<template>
<div>
  <h2>{{ $lang.log_cleaning }}</h2>
  <h5>{{ $lang.log_cleaning_hint }}</h5>
  <el-divider></el-divider>
  <el-form ref="elForm" :model="formData" :rules="rules" label-width="auto" size="small">
    <el-row :gutter="15">
      <el-form-item :label="$lang.select_log" prop="type">
        <el-select :style='{   width: "200px" }' :placeholder="$lang.please_select_log" @change="getData" v-model="formData.type">
          <el-option v-for="(e, t) in pageData.type" :key="t" :label="e" :value="t" :disabled="e.disabled"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.log_total_num">&#32;{{ pageData.count || "-" }}{{ $lang.strip }}&#32;</el-form-item>
      <el-form-item :label="$lang.delete" prop="time_show">
        <el-row><el-date-picker :style='{   width: "200px" }' type="datetime" :picker-options="pickerOptions" value-format="timestamp" :placeholder="$lang.select_time" v-model="formData.time_show"></el-date-picker>&#32;<span style="height: 30px; display: inline-block">&#32;{{ $lang.logging_before }}&#32;</span></el-row>
      </el-form-item>
    </el-row>
  </el-form>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="subLoading" @click="submitForm">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module b4b7 in js/LogCleanup~f71cff67.9b6bbb2e.js:1:1371
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = a("90ba"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.log_cleaning
      },
      data: function () {
        return {
          subLoading: !1,
          pageData: {},
          logNum: 1155,
          pickerOptions: {
            shortcuts: [{
              text: this.$lang.today,
              onClick: function (e) {
                e.$emit("pick", new Date());
              }
            }, {
              text: this.$lang.a_week_ago,
              onClick: function (e) {
                var t = new Date();
                t.setTime(t.getTime() - 6048e5), e.$emit("pick", t);
              }
            }, {
              text: this.$lang.thirty_days_before,
              onClick: function (e) {
                var t = new Date();
                t.setTime(t.getTime() - 2592e6), e.$emit("pick", t);
              }
            }, {
              text: this.$lang.sixty_days_before,
              onClick: function (e) {
                var t = new Date();
                t.setTime(t.getTime() - 5184e6), e.$emit("pick", t);
              }
            }, {
              text: this.$lang.ninety_days_before,
              onClick: function (e) {
                var t = new Date();
                t.setTime(t.getTime() - 7776e6), e.$emit("pick", t);
              }
            }]
          },
          formData: {
            type: "system_log",
            time: null,
            time_show: null
          },
          rules: {
            type: [{
              required: !0,
              message: this.$lang.please_select_log,
              trigger: "change"
            }],
            time_show: [{
              required: !0,
              message: this.$lang.select_time,
              trigger: "change"
            }]
          }
        };
      },
      created: function () {
        this.getData();
      },
      mounted: function () {},
      methods: {
        async getData() {
          const a = await Object(o["d"])(this.formData), r = a.data;
          if (200 !== r.status) return this.$message.error(r.msg);
          this.pageData = r.data;
        },
        submitForm() {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return !1;
            this.subLoading = !0, this.formData.time = Math.floor(this.formData.time_show / 1e3);
            const response = await Object(o["c"])(this.formData), n = response.data;
            if (200 !== n.status) return this.$message.error(n.msg);
            this.subLoading = !1;
            this.$confirm(this.$lang.is_delete + "".concat(this.$moment(this.formData.time_show).format("YYYY-MM-DD")) + this.$lang.prevenient + "".concat(this.pageData.type[this.formData.type], ",") + this.$lang.owned_by_all + "".concat(n.data.count) + this.$lang.strip_data, this.$lang.hint, {
              confirmButtonText: this.$lang.confirm,
              cancelButtonText: this.$lang.cancel,
              type: "warning"
            }).then(async () => {
              const result = await Object(o["e"])(this.formData);
              200 !== result.data.status ? this.$message.error(result.data.msg) : (this.formData.time = null, this.formData.time_show = null, this.$nextTick(() => {
                this.$refs.elForm.clearValidate();
              }), this.$message.success(result.data.msg), this.getData());
            }).catch(function () {});
          });
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        }
      },
      computed: {},
      watch: {}
    },
    s = l,
    c = a("2877"),
    u = Object(c["a"])(s, r, n, !1, null, "fd5975ea", null);
  t["default"] = u.exports;
}
</script>
