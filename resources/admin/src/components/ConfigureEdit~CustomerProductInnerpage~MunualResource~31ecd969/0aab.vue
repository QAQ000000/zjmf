<template>
<div>
  <el-dialog v-on="$listeners" v-bind="$attrs" @open="onOpen" @close="onClose">
    <el-row :gutter="15">
      <el-form ref="elForm" :model="formData" :rules="rules" size="medium" label-width="107px">
        <el-col :span="22">
          <el-row>
            <el-col :span="24">
              <el-form-item :label="$lang.systematic_selection" prop="os">
                <el-cascader :style='{   width: "100%" }' filterable="" :options="pageData" :props="osProps" :placeholder="$lang.please_select_system_selection" clearable="" @change="setPort" v-model="formData.osArr"></el-cascader>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.password" prop="password">
                <el-input :style='{   width: "100%" }' :placeholder="$lang.please_enter_password" show-password="" auto-complete="new-password" v-model="formData.password">
                  <el-button slot="append" @click="creatCode(9)">{{ $lang.random_cipher }}</el-button>
                </el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.port" prop="port">
                <el-input :style='{   width: "100%" }' :placeholder="$lang.please_enter_port" v-model="formData.port">
                  <el-button slot="append" @click="portRandom">{{ $lang.random_port }}</el-button>
                </el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item v-if='"1" === ostype || "2" === ostype' :label="$lang.partition_type" prop="part_type">
                <el-radio-group size="medium" v-model="formData.part_type">
                  <el-radio v-for="(e, n) in part_typeOptions" :key="n" :label="e.value" :disabled="e.disabled">{{ e.label }}</el-radio>
                </el-radio-group>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button @click="close">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="loading" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 0aab in js/ConfigureEdit~CustomerProductInnerpage~MunualResource~31ecd969.558d4444.js:1:134
export default function (t, e, r) {
  "use strict";

  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (r("4d63"), r("ac1f"), r("25f0"), r("96cf"), r("1da1")),
    s = r("4e25"),
    i = {
      inheritAttrs: !1,
      components: {},
      props: [],
      data: function () {
        return {
          loading: !1,
          id: "",
          ostype: "",
          pageData: [],
          osProps: {
            multiple: !1,
            label: "name",
            value: "id",
            children: "os"
          },
          formData: {
            id: "",
            os: "",
            osArr: void 0,
            password: void 0,
            port: void 0,
            part_type: 0
          },
          rules: {
            os: [{
              required: !0,
              message: this.$lang.please_select_system_selection,
              trigger: "change"
            }],
            password: [{
              required: !0,
              message: this.$lang.please_enter_password,
              trigger: "blur"
            }],
            port: [{
              required: !0,
              message: this.$lang.please_enter_port,
              trigger: "blur"
            }],
            part_type: [{
              required: !0,
              message: this.$lang.the_checkbox_group_cannot_be_empty,
              trigger: "change"
            }]
          },
          part_typeOptions: [{
            label: this.$lang.full_format,
            value: 0
          }, {
            label: this.$lang.first_partition_format,
            value: 1
          }]
        };
      },
      computed: {},
      watch: {},
      created: function () {
        var t = this;
        this.$eventBus.$on("reinstall", function (e) {
          t.formData.id = e;
        });
      },
      mounted: function () {},
      methods: {
        portRandom: function () {
          var t = Math.floor(1e4 * Math.random()) + 1e4;
          this.formData.port = t;
        },
        creatCode: function (t) {
          for (var e = "", r = parseInt(t), n = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, "a", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m", "n", "o", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z", "A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z"], a = 0; a < r; a++) {
            var o = Math.floor(62 * Math.random());
            e += n[o];
          }
          var s = /^(?=.*?[a-z])(?=.*?[A-Z])(?=.*?\d).*$/,
            i = new RegExp(s);
          i.test(e) ? this.formData.password = e : this.creatCode(9);
        },
        setPort: function (t) {
          var e = t[t.length - 1];
          this.formData.os = t[t.length - 1];
          for (var r = "", n = 0; n < this.pageData.length; n++) {
            var a = this.pageData[n];
            if (a.os.length) for (var o = 0; o < a.os.length; o++) {
              var s = a.os[o];
              s.id === e && (r = s.port, this.ostype = s.ostype);
            }
          }
          this.formData.port = r;
        },
        reinstallDcim: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var r, n, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return r = {
                    id: e.formData.id
                  }, t.next = 3, Object(s["p"])(r);
                case 3:
                  if (n = t.sent, a = n.data, 200 === a.status) {
                    t.next = 8;
                    break;
                  }
                  return e.$message.error(a.msg), t.abrupt("return");
                case 8:
                  e.pageData = a.os;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        onOpen: function () {
          this.reinstallDcim();
        },
        onClose: function () {
          this.$refs.elForm.resetFields();
        },
        close: function () {
          this.$emit("update:visible", !1);
        },
        handelConfirm: function () {
          var t = this;
          this.$refs.elForm.validate(function () {
            var e = Object(o["a"])(regeneratorRuntime.mark(function e(r) {
              var n, a;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (r) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return");
                  case 2:
                    return t.loading = !0, e.next = 5, Object(s["B"])(t.formData);
                  case 5:
                    if (n = e.sent, a = n.data, 200 === a.status) {
                      e.next = 11;
                      break;
                    }
                    return t.$message.error(a.msg), t.loading = !1, e.abrupt("return");
                  case 11:
                    t.loading = !1, t.$message.success(a.msg), t.onClose(), t.$emit("reinstall-success", !0);
                  case 15:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        }
      }
    },
    u = i,
    c = r("2877"),
    l = Object(c["a"])(u, n, a, !1, null, "7cab67cb", null);
  e["a"] = l.exports;
}
</script>
