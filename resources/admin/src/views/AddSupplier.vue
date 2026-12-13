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
  e("b0c0");
  e("a9e3");
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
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
        getData() {
          const request = Object(l["c"])(this.$route.query.id);
          void (async () => {
            const { data } = await request;
            if (data.status !== 200) return;
            const supplier = data.data;
            this.formData.id = supplier.id;
            this.formData.name = supplier.name;
            this.formData.hostname = supplier.hostname;
            this.formData.username = supplier.username;
            this.formData.password = supplier.password;
            this.formData.des = supplier.des;
            this.formData.type = supplier.type;
            this.formData.contact_way = supplier.contact_way;
          })();
        },
        changeType: function () {
          this.formData.hostname = "", this.formData.username = "", this.formData.password = "", this.$refs.elForm.clearValidate();
        },
        submit() {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return false;
            const editing = Boolean(this.formData.id);
            this.btnLoading = true;
            const save = editing ? l["f"] : l["a"];
            const { data } = await save(this.formData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              const route = { name: "ZjmfApi" };
              if (editing && this.formData.type == "zjmf_api") {
                route.params = { refreshId: this.formData.id };
              } else if (!editing && data.data.id) {
                route.params = { refreshId: Number(data.data.id) };
              }
              this.$router.push(route);
            }
            this.btnLoading = false;
          });
        }
      }
    },
    i = o,
    m = e("2877"),
    c = Object(m["a"])(i, r, s, !1, null, null, null);
  t["default"] = c.exports;
}
</script>
