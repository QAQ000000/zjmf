<template>
<div>
  <el-row class="topform_wrap">
    <h2>API</h2>
    <el-form ref="financeForm" :model="formData" label-width="150px" label-position="top">
      <el-form-item :label='$lang.whether_open_resource + "API"' prop="allow_resource_api">
        <el-switch active-value="1" inactive-value="0" v-model="formData.allow_resource_api"></el-switch>
      </el-form-item>
      <template v-if="1 == formData.allow_resource_api">
        <el-form-item><h2 class="dis-inline">API{{ $lang.the_secret_key_acquisition_condition }}</h2>&#32;<span class="gray">{{ $lang.get_the_key }}</span></el-form-item>
        <el-row>
          <el-col :span="4" :xs="12" :md="6">
            <el-form-item :label="$lang.name_authentication" prop="allow_resource_api_realname">
              <el-switch active-value="1" inactive-value="0" v-model="formData.allow_resource_api_realname"></el-switch>
            </el-form-item>
          </el-col>
          <el-col :span="4" :xs="12" :md="6">
            <el-form-item :label="$lang.binding_mobile_phone" prop="allow_resource_api_phone">
              <el-switch active-value="1" inactive-value="0" v-model="formData.allow_resource_api_phone"></el-switch>
            </el-form-item>
          </el-col>
        </el-row>
      </template>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module fdb8 in js/ApiSetUp~f71cff67.2fe5868f.js:1:3798
export default function (e, t, n) {
  "use strict";

  n.r(t);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (n("96cf"), n("1da1")),
    u = n("a494"),
    c = {
      metaInfo: {
        title: window.zjmf_cw_lang.api_set
      },
      data: function () {
        return {
          formData: {
            allow_resource_api: "0",
            allow_resource_api_realname: void 0,
            allow_resource_api_phone: void 0
          },
          btnLoading: !1
        };
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(u["a"])();
                case 2:
                  if (n = t.sent, r = n.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.formData = r.data;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        submitForm: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.btnLoading = !0, t.next = 3, Object(u["b"])(e.formData);
                case 3:
                  n = t.sent, r = n.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData()), e.btnLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        resetForm: function () {
          this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    i = c,
    l = (n("1b12"), n("2877")),
    f = Object(l["a"])(i, r, a, !1, null, null, null);
  t["default"] = f.exports;
}
</script>
