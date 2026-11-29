<template>
<div>
  <h2>{{ $route.query.data ? $lang.edit_supplier : $lang.add_supplier }}</h2>
  <div>
    <el-form ref="elForm" :model="formData" :rules="rules" label-width="168px">
      <div class="mb-20 mt-20">{{ $lang.basic_information }}</div>
      <el-form-item :label="$lang.supplier_name" prop="name">
        <span slot="label">&#32;{{ $lang.name_designation }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.name_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input style="width: 220px" size="small" v-model="formData.name"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.contact_information" prop="contact_way">
        <el-input style="width: 220px" size="small" v-model="formData.contact_way"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.remark" prop="des">
        <el-input style="width: 220px" size="small" type="textarea" v-model="formData.des"></el-input>
      </el-form-item>
      <div class="mb-20 mt-20">{{ $lang.automatic_setup }}</div>
      <el-form-item :label="$lang.interface_type">
        <el-select style="width: 220px" :placeholder="$lang.select_sort" size="small" @change="changeType" v-model="formData.type">
          <el-option value="manual" :label="$lang.manual"></el-option>
          <el-option value="zjmf_api" :label="$lang.zjmf"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item v-if='"zjmf_api" == formData.type || "whmcs" == formData.type' :label="$lang.address_of_the_interface" prop="hostname">
        <span slot="label">&#32;{{ $lang.address_of_the_interface }}&#32;<el-popover placement="top-start" title="" width="230" trigger="hover"><el-row><el-col :span="24">{{ $lang.interface_address_prompt }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input style="width: 220px" size="small" v-model="formData.hostname"></el-input>
      </el-form-item>
      <el-form-item v-if='"zjmf_api" == formData.type || "whmcs" == formData.type' :label="$lang.user_name" prop="username">
        <span slot="label">&#32;{{ $lang.user_name }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.the_upstream_registered }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input style="width: 220px" size="small" v-model="formData.username"></el-input>
      </el-form-item>
      <el-form-item v-if='"zjmf_api" == formData.type || "whmcs" == formData.type' :label="$lang.api_secret_key" prop="password">
        <span slot="label">&#32;{{ $lang.api_secret_key }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.api_secret_key_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input style="width: 220px" size="small" show-password="" v-model="formData.password"></el-input>
      </el-form-item>
    </el-form>
    <div class="mt-20 ml-20">
      <el-button size="small" @click='$router.push({   path: "zjmf-api" })'>{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="submit">{{ $lang.confirm }}</el-button>
    </div>
  </div>
</div>
</template>

<script>
// Baseline module ef86 in js/addSupplier~f71cff67.cbc03931.js:1:947
export default function (a, t, e) {
  "use strict";

  e.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (e("b0c0"), e("a9e3"), e("96cf"), e("1da1")),
    l = e("e52a"),
    o = {
      data: function () {
        return {
          formData: {
            id: 0,
            name: "",
            hostname: "",
            username: "",
            password: "",
            des: "",
            type: "manual",
            contact_way: ""
          },
          rules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_name,
              trigger: "blur"
            }],
            hostname: [{
              required: !0,
              message: this.$lang.plaese_enter_api_addr,
              trigger: "blur"
            }],
            username: [{
              required: !0,
              message: this.$lang.please_enter_user_name,
              trigger: "blur"
            }],
            password: [{
              required: !0,
              message: this.$lang.please_enter_password,
              trigger: "blur"
            }]
          },
          btnLoading: !1
        };
      },
      mounted: function () {
        this.$route.query.id && this.getData();
      },
      methods: {
        getData: function () {
          var a = this;
          Object(l["c"])(this.$route.query.id).then(function (t) {
            200 === t.data.status && (a.formData.id = t.data.data.id, a.formData.name = t.data.data.name, a.formData.hostname = t.data.data.hostname, a.formData.username = t.data.data.username, a.formData.password = t.data.data.password, a.formData.des = t.data.data.des, a.formData.type = t.data.data.type, a.formData.contact_way = t.data.data.contact_way);
          });
        },
        changeType: function () {
          this.formData.hostname = "", this.formData.username = "", this.formData.password = "", this.$refs.elForm.clearValidate();
        },
        submit: function () {
          var a = this;
          this.$refs.elForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(e) {
              var r, s, n, o;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (e) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    if (a.formData.id) {
                      t.next = 12;
                      break;
                    }
                    return a.btnLoading = !0, t.next = 6, Object(l["a"])(a.formData);
                  case 6:
                    r = t.sent, s = r.data, 200 !== s.status ? a.$message.error(s.msg) : (a.$message.success(s.msg), s.data.id ? a.$router.push({
                      name: "ZjmfApi",
                      params: {
                        refreshId: Number(s.data.id)
                      }
                    }) : a.$router.push({
                      name: "ZjmfApi"
                    })), a.btnLoading = !1, t.next = 19;
                    break;
                  case 12:
                    return a.btnLoading = !0, t.next = 15, Object(l["f"])(a.formData);
                  case 15:
                    n = t.sent, o = n.data, 200 !== o.status ? a.$message.error(o.msg) : (a.$message.success(o.msg), "zjmf_api" == a.formData.type ? a.$router.push({
                      name: "ZjmfApi",
                      params: {
                        refreshId: a.formData.id
                      }
                    }) : a.$router.push({
                      name: "ZjmfApi"
                    })), a.btnLoading = !1;
                  case 19:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (a) {
              return t.apply(this, arguments);
            };
          }());
        }
      }
    },
    i = o,
    m = e("2877"),
    c = Object(m["a"])(i, r, s, !1, null, null, null);
  t["default"] = c.exports;
}
</script>
