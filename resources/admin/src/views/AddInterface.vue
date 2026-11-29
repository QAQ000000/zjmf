<template>
<div class="add">
  <h2>{{ "edit" === $route.query.type ? $lang.edit_interface : $lang.create_the_interface }}</h2>
  <el-row class="topform_wrap pb-20">
    <el-form ref="form" :model="formData" :rules="rules" label-width="80px" label-position="top">
      <el-form-item prop="name" :label="$lang.name_designation">
        <el-input style="width: 260px" type="text" size="small" :placeholder="$lang.please_enter_name" v-model="formData.name"></el-input>
      </el-form-item>
      <el-form-item prop="ip_address" :label="$lang.ip_address">
        <el-input style="width: 260px" type="text" size="small" :placeholder="$lang.enter_IP_address1" v-model="formData.ip_address"></el-input>
      </el-form-item>
      <el-form-item prop="type" :label="$lang.server_module">
        <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_server_module" clearable="" @change="changeType" v-model="formData.type">
          <el-option v-for="e in interfaceType" :key="e.value" :label="e.name" :value="e.value"></el-option>
        </el-select>
        <el-button style="margin-left: 10px" type="primary" size="small" @click="jumpUrl">{{ $lang.moreInterface6 }}</el-button>
      </el-form-item>
      <el-form-item prop="max_accounts">
        <span slot="label">&#32;{{ $lang.interface_capacity }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.fill_upper_limit }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input style="width: 260px" type="text" size="small" :placeholder="$lang.enter_interface_capacity" v-model="formData.max_accounts"></el-input>
      </el-form-item>
      <el-form-item prop="hostname" :label="$lang.host_name">
        <el-input style="width: 260px" type="text" size="small" :placeholder="$lang.enter_host_name" v-model="formData.hostname"></el-input>
      </el-form-item>
      <el-form-item prop="gid" :label="$lang.interface_group_name">
        <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_interface_group" clearable="" v-model="formData.gid">
          <el-option v-for="e in gidOptions" :key="e.id" :label="e.name" :value="e.id"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item prop="username" :label="$lang.user_name">
        <el-input style="width: 260px" type="text" size="small" :placeholder="$lang.please_enter_user_name" v-model="formData.username"></el-input>
      </el-form-item>
      <el-form-item prop="password" :label="$lang.password">
        <el-input style="width: 260px" type="text" size="small" :placeholder="$lang.enter_password" v-model="formData.password"></el-input>
      </el-form-item>
      <el-form-item prop="port" :label="$lang.port">
        <el-input style="width: 260px" type="text" size="small" :placeholder="$lang.please_enter_port" v-model="formData.port"></el-input>
      </el-form-item>
      <el-form-item prop="ssl" label="secure">
        <el-switch :active-value="1" :inactive-value="0" v-model="formData.secure"></el-switch>
        <span class="ml-10">{{ $lang.check_enable_SSL }}</span>
      </el-form-item>
      <el-form-item prop="disabled" :label="$lang.enable_disable">
        <el-switch :active-value="1" :inactive-value="0" v-model="formData.disabled"></el-switch>
        <span class="ml-10">{{ $lang.check_disable_interface }}</span>
      </el-form-item>
      <el-form-item prop="accesshash" label="Hash">
        <el-input style="width: 260px" type="textarea" :autosize="{   minRows: 5,   maxRows: 5 }" :placeholder="$lang.enter_Hash" v-model="formData.accesshash"></el-input>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" @click="submit">{{ $lang.submit }}</el-button>
    <el-button size="small" type="default" @click="back">{{ $lang.get_back }}</el-button>
    <el-button size="small" type="default" @click="reset">{{ $lang.reset }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 67a5 in js/AddInterface~31ecd969.e3e29fab.js:1:1082
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("b0c0"), a("5530")),
    o = a("bdf0"),
    i = {
      data: function () {
        var e = this,
          t = function (t, a, r) {
            var s = /^[0-9]*$/;
            if (s.test(a)) return r();
            r(new Error(e.$lang.only_enter_integer));
          };
        return {
          gidOptions: [],
          interfaceType: [],
          formData: {
            name: "",
            ip_address: "",
            type: "",
            hostname: "",
            gid: "",
            username: "",
            password: "",
            port: "",
            secure: "",
            disabled: "",
            accesshash: "",
            max_accounts: ""
          },
          rules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_name,
              trigger: "blur"
            }],
            ip_address: [{
              required: !0,
              message: this.$lang.enter_IP_address1,
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: this.$lang.enter_interface_type,
              trigger: "change"
            }],
            max_accounts: [{
              required: !0,
              message: this.$lang.enter_interface_capacity,
              trigger: "blur"
            }, {
              validator: t,
              trigger: "blur"
            }]
          }
        };
      },
      mounted: function () {
        this.getData();
      },
      methods: {
        jumpUrl: function () {
          window.open("https://market.idcsmart.com/shop/#/app-store?type=servers");
        },
        changeType: function (e, t) {
          var a = this;
          this.formData.gid = "", Object(o["l"])({
            modules: e
          }).then(function (e) {
            200 === e.data.status && (a.gidOptions = e.data.data.groups, t && (a.formData.gid = t));
          });
        },
        addServerInit: function () {
          var e = this;
          Object(o["c"])().then(function (t) {
            200 === t.data.status && (e.interfaceType = t.data.data.modules);
          });
        },
        getData: function () {
          var e = this;
          "edit" === this.$route.query.type && Object(o["m"])(this.$route.query.id).then(function (t) {
            200 === t.data.status && (e.interfaceType = t.data.modules, e.formData.name = t.data.server.name, e.formData.ip_address = t.data.server.ip_address, e.formData.type = t.data.server.type, e.formData.hostname = t.data.server.hostname, e.formData.username = t.data.server.username, e.formData.password = t.data.server.password, e.formData.port = t.data.server.port, e.formData.secure = t.data.server.secure, e.formData.disabled = t.data.server.disabled, e.formData.accesshash = t.data.server.accesshash, e.formData.max_accounts = t.data.server.max_accounts, e.changeType(t.data.server.type, t.data.server.gid));
          }), "add" === this.$route.query.type && this.addServerInit();
        },
        submit: function () {
          var e = this;
          this.$refs.form.validate(function (t) {
            if (t) if ("add" === e.$route.query.type) Object(o["d"])(e.formData).then(function (t) {
              200 === t.data.status ? (e.$message.success(t.data.msg), e.$router.back()) : e.$message.error(t.data.msg);
            });else {
              var a = Object(n["a"])({}, e.formData, {
                id: e.$route.query.id
              });
              Object(o["h"])(a).then(function (t) {
                200 === t.data.status ? (e.$message.success(t.data.msg), e.$router.back()) : e.$message.error(t.data.msg);
              });
            }
          });
        },
        back: function () {
          this.$router.back();
        },
        reset: function () {
          var e = this;
          "add" == this.$route.query.type ? this.$nextTick(function () {
            e.$refs.form.resetFields();
          }) : this.getData();
        }
      }
    },
    l = i,
    c = (a("dbee"), a("2877")),
    u = Object(c["a"])(l, r, s, !1, null, "8a93e366", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-8a93e366">
.text-cent {
  text-align: center;
}
::v-deep .el-input--suffix .el-input__inner {
  padding-right: 55px;
}
::v-deep .el-form-item__label {
  line-height: 20px;
}
@media screen and (max-width:767px) {
  .from-box {
    margin: 0;
  }
}
</style>
