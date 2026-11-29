<template>
<div class="addNew">
  <h2>{{ id ? $lang.edit_fields : $lang.add_fields }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth">
      <el-form-item :label="$lang.fields_name" prop="fieldname">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_fields_name" clearable="" v-model="formData.fieldname"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.fields_content" prop="value">
        <el-input :style='{   width: "260px" }' size="small" type="textarea" :autosize="{   minRows: 5,   maxRows: 5 }" :placeholder="$lang.enter_fields_content" clearable="" v-model="formData.value"></el-input>
      </el-form-item>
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
// Baseline module e2e3 in js/AddCustomTemplateFields~f71cff67.def287f0.js:1:768
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("a9e3"), a("96cf"), a("1da1")),
    i = a("113a"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.edit_fields
      },
      data: function () {
        return {
          id: Number(this.$route.query.id),
          formData: {
            fieldname: "",
            value: ""
          },
          rules: {
            fieldname: [{
              required: !0,
              message: this.$lang.enter_fields_name,
              trigger: "blur"
            }],
            value: [{
              required: !0,
              message: this.$lang.enter_fields_content,
              trigger: "blur"
            }]
          },
          labelWidth: window.document.body.clientWidth > 768 ? "80px" : null,
          btnLoading: !1
        };
      },
      methods: {
        submitForm: function () {
          var e = this;
          this.id ? this.id && this.$refs.elForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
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
                    return e.formData.id = e.id, e.btnLoading = !0, t.next = 6, Object(i["e"])(e.formData);
                  case 6:
                    r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.$router.back()), e.btnLoading = !1;
                  case 10:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.$refs.elForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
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
                    return e.btnLoading = !0, t.next = 5, Object(i["a"])(e.formData);
                  case 5:
                    r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.$router.back()), e.btnLoading = !1;
                  case 9:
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
        },
        goBack: function () {
          this.$router.go(-1);
        },
        getData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.id) {
                    t.next = 6;
                    break;
                  }
                  return t.next = 3, Object(i["d"])({
                    id: e.id
                  });
                case 3:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.formData.fieldname = r.data.field, e.formData.value = r.data.value);
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      created: function () {
        this.getData();
      }
    },
    o = l,
    u = a("2877"),
    c = Object(u["a"])(o, r, n, !1, null, null, null);
  t["default"] = c.exports;
}
</script>
