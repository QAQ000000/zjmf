<template>
<div>
  <h2>{{ $lang.add_a_group }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap pb-20">
    <el-form ref="addFromDataRef" :model="addFromData" :label-width="labelWidth" label-position="top">
      <el-form-item :label="$lang.group_name2" prop="name" :rules="[{   required: true,   message: $lang.group_name2_tips }]">
        <el-input :style='{   width: "260px" }' size="small" v-model="addFromData.name"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.describe" prop="remark">
        <el-input :style='{   width: "260px" }' size="small" v-model="addFromData.remark"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.jurisdiction">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.jurisdiction_pla" v-model="filterText"></el-input>
        <el-tree ref="powerTree" :style='{   width: "300px" }' :data="seleceArray" show-checkbox="" node-key="id" :default-checked-keys="addFromData.auth" :filter-node-method="filterNode" :props='{   children: "sublevel",   label: "title" }'></el-tree>
        <el-button size="small" @click="checkAll">{{ $lang.select_all }}</el-button>
        <el-button size="small" @click="cancelAll">{{ $lang.select_all_clear }}</el-button>
      </el-form-item>
      <el-form-item :label="$lang.forbidden" prop="status">
        <el-switch :active-value="true" :inactive-value="false" v-model="addFromData.status"></el-switch>
      </el-form-item>
      <el-form-item :label="$lang.group_user" prop="user">
        <el-tag v-for="t in addFromData.user" :key="t.id" class="mr-10" size="small" effect="plain">{{ t.user_login }}</el-tag>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="saveData">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
  </div>
  <second :secondVerifyVis="secondVerifyVis" :secondAction="secondAction" @secondClose="secondVerifyVis = false" @secondeVerifySuccess="secondeVerifySuccess"></second>
</div>
</template>

<script>
// Baseline module 7db2 in js/PermissionsEdit~31ecd969.b2153a36.js:154:3317
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (requireModule("99af"), requireModule("4de4"), requireModule("4160"), requireModule("caad"), requireModule("c975"), requireModule("b0c0"), requireModule("2532"), requireModule("159b"), requireModule("2909")),
    i = requireModule("b85c"),
    c = requireModule("224c"),
    d = requireModule("bbcf"),
    u = requireModule("7ded"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.edit_permissions
      },
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          filterText: "",
          seleceArray: [],
          addFromData: {
            id: "",
            name: "",
            remark: "",
            auth: [1329, 306, 307],
            status: !1,
            user: []
          },
          btnLoading: !1,
          second_verify_admin: 0,
          second_verify_action_admin: [],
          secondVerifyVis: !1,
          secondAction: "create_admin_group"
        };
      },
      components: {
        second: d["a"]
      },
      watch: {
        filterText: function (e) {
          this.$refs.powerTree.filter(e);
        }
      },
      methods: {
        async testFunc() {
          this.empty();
          const id = this.$route.query.id;
          this.addFromData.id = id || "";
          this.detailPermiss();
        },
        async detailPermiss() {
          if ("" === this.addFromData.id) {
            const response = await Object(c["g"])();
            const data = response.data;
            200 !== data.status ? this.$message.error(data.msg) : this.seleceArray = data.auths;
            return;
          }
          const response = await Object(c["d"])(this.addFromData.id);
          const data = response.data;
          if (!data.role) return !1;
          this.addFromData.name = data.role.name;
          this.addFromData.remark = data.role.remark;
          this.addFromData.status = 1 === data.role.status ? !1 : !0;
          this.seleceArray = await data.auths;
          setTimeout(() => {
            this.addFromData.auth = [];
            (data.auth_select || []).forEach(id => {
              const node = this.$refs.powerTree.getNode(id);
              if (node.isLeaf) this.addFromData.auth.push(id);
            });
          }, 500);
          for (const user of data.user) {
            if (null !== user.user_login) this.addFromData.user.push({id: user.id, user_login: user.user_login});
          }
        },
        async saveData() {
          const checked = this.$refs.powerTree.getCheckedKeys();
          const halfChecked = this.$refs.powerTree.getHalfCheckedKeys();
          this.addFromData.auth = [...checked, ...halfChecked];
          this.addFromData.status = this.addFromData.status ? 0 : 1;
          "" === this.addFromData.id ? 1 === this.second_verify_admin && this.second_verify_action_admin.includes("create_admin_group") ? (this.secondAction = "create_admin_group", this.secondVerifyVis = !0) : this.createApi() : 1 === this.second_verify_admin && this.second_verify_action_admin.includes("modify_admin_group") ? (this.secondAction = "modify_admin_group", this.secondVerifyVis = !0) : this.editApi();
        },
        async createApi() {
          this.btnLoading = !0;
          const response = await Object(c["a"])(this.addFromData);
          const data = response.data;
          200 === data.status ? (this.$message.success(data.msg), this.empty(), this.goBack()) : this.$message.error(data.msg);
          this.btnLoading = !1;
        },
        async editApi() {
          this.btnLoading = !0;
          const response = await Object(c["e"])(this.addFromData);
          const data = response.data;
          200 === data.status ? (this.$message.success(data.msg), this.empty(), this.goBack()) : this.$message.error(data.msg);
          this.btnLoading = !1;
        },
        checkAll() {
          this.addFromData.auth = [];
          for (const item of this.seleceArray) this.addFromData.auth.push(item.id);
        },
        cancelAll() {
          this.$refs.powerTree.setCheckedKeys([]);
        },
        goBack() {
          this.$router.push({name: "permissionsManagment"});
        },
        resetForm() {
          this.$refs.addFromDataRef.resetFields();
        },
        empty() {
          this.addFromData.name = "", this.addFromData.remark = "", this.addFromData.auth = [], this.addFromData.status = !1;
        },
        filterNode(e, t) {
          return !e || -1 !== t.title.indexOf(e);
        },
        async getCommonData() {
          const response = await Object(u["b"])();
          const data = response.data;
          if (200 !== data.status) return !1;
          this.second_verify_admin = parseInt(data.data.second_verify_admin);
          this.second_verify_action_admin = data.data.second_verify_action_admin;
        },
        secondeVerifySuccess(e) {
          this.addFromData.code = e;
          this.$route.query.id ? this.$route.query.id && this.editApi() : this.createApi();
        }
      },

      created: function () {
        this.getCommonData();
      },
      mounted: function () {
        this.testFunc();
      }
    },
    f = requireModule("zjmf-permissions-tree")(l, c),
    m = (requireModule("7223"), requireModule("2877")),
    b = Object(m["a"])(f, n, a, !1, null, "b5276ae2", null);
  exports["default"] = b.exports;
}
</script>

<style scoped data-scope="data-v-b5276ae2">
::v-deep .el-form--label-top .el-form-item__label {
  line-height: 20px !important;
}
</style>
