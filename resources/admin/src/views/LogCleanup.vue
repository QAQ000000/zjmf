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
    o = (a("96cf"), a("1da1")),
    i = a("90ba"),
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
        getData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["d"])(e.formData);
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(r.msg), t.abrupt("return");
                case 7:
                  e.pageData = r.data;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(o["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return e.subLoading = !0, e.formData.time = Math.floor(e.formData.time_show / 1e3), t.next = 6, Object(i["c"])(e.formData);
                  case 6:
                    if (r = t.sent, n = r.data, 200 === n.status) {
                      t.next = 11;
                      break;
                    }
                    return e.$message.error(n.msg), t.abrupt("return");
                  case 11:
                    e.subLoading = !1, e.$confirm(e.$lang.is_delete + "".concat(e.$moment(e.formData.time_show).format("YYYY-MM-DD")) + e.$lang.prevenient + "".concat(e.pageData.type[e.formData.type], ",") + e.$lang.owned_by_all + "".concat(n.data.count) + e.$lang.strip_data, e.$lang.hint, {
                      confirmButtonText: e.$lang.confirm,
                      cancelButtonText: e.$lang.cancel,
                      type: "warning"
                    }).then(function () {
                      Object(i["e"])(e.formData).then(function (t) {
                        200 !== t.data.status ? e.$message.error(t.data.msg) : (e.formData.time = null, e.formData.time_show = null, e.$nextTick(function () {
                          e.$refs.elForm.clearValidate();
                        }), e.$message.success(t.data.msg), e.getData());
                      });
                    }).catch(function () {});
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
