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
    s = (requireModule("96cf"), requireModule("1da1")),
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
        testFunc: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.empty(), r = e.$route.query.id, e.addFromData.id = r || "", e.detailPermiss();
                case 4:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        detailPermiss: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, n, a, o, s, d, u;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if ("" !== e.addFromData.id) {
                    t.next = 8;
                    break;
                  }
                  return t.next = 3, Object(c["g"])();
                case 3:
                  r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : e.seleceArray = n.auths, t.next = 23;
                  break;
                case 8:
                  return t.next = 10, Object(c["d"])(e.addFromData.id);
                case 10:
                  if (a = t.sent, o = a.data, o.role) {
                    t.next = 14;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 14:
                  return e.addFromData.name = o.role.name, e.addFromData.remark = o.role.remark, 1 === o.role.status ? e.addFromData.status = !1 : e.addFromData.status = !0, t.next = 19, o.auths;
                case 19:
                  e.seleceArray = t.sent, setTimeout(function () {
                    e.addFromData.auth = [], (o.auth_select || []).forEach(function (t) {
                      var r = e.$refs.powerTree.getNode(t);
                      r.isLeaf && e.addFromData.auth.push(t);
                    });
                  }, 500), s = Object(i["a"])(o.user);
                  try {
                    for (s.s(); !(d = s.n()).done;) u = d.value, null !== u.user_login && e.addFromData.user.push({
                      id: u.id,
                      user_login: u.user_login
                    });
                  } catch (l) {
                    s.e(l);
                  } finally {
                    s.f();
                  }
                case 23:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        saveData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  r = e.$refs.powerTree.getCheckedKeys(), n = e.$refs.powerTree.getHalfCheckedKeys(), e.addFromData.auth = [].concat(Object(o["a"])(r), Object(o["a"])(n)), e.addFromData.status = e.addFromData.status ? 0 : 1, "" === e.addFromData.id ? 1 === e.second_verify_admin && e.second_verify_action_admin.includes("create_admin_group") ? (e.secondAction = "create_admin_group", e.secondVerifyVis = !0) : e.createApi() : 1 === e.second_verify_admin && e.second_verify_action_admin.includes("modify_admin_group") ? (e.secondAction = "modify_admin_group", e.secondVerifyVis = !0) : e.editApi();
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        createApi: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.btnLoading = !0, t.next = 3, Object(c["a"])(e.addFromData);
                case 3:
                  r = t.sent, n = r.data, 200 === n.status ? (e.$message.success(n.msg), e.empty(), e.goBack()) : e.$message.error(n.msg), e.btnLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        editApi: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.btnLoading = !0, t.next = 3, Object(c["e"])(e.addFromData);
                case 3:
                  r = t.sent, n = r.data, 200 === n.status ? (e.$message.success(n.msg), e.empty(), e.goBack()) : e.$message.error(n.msg), e.btnLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        checkAll: function () {
          this.addFromData.auth = [];
          var e,
            t = Object(i["a"])(this.seleceArray);
          try {
            for (t.s(); !(e = t.n()).done;) {
              var r = e.value;
              this.addFromData.auth.push(r.id);
            }
          } catch (n) {
            t.e(n);
          } finally {
            t.f();
          }
        },
        cancelAll: function () {
          this.$refs.powerTree.setCheckedKeys([]);
        },
        goBack: function () {
          this.$router.push({
            name: "permissionsManagment"
          });
        },
        resetForm: function () {
          this.$refs.addFromDataRef.resetFields();
        },
        empty: function () {
          this.addFromData.name = "", this.addFromData.remark = "", this.addFromData.auth = [], this.addFromData.status = !1;
        },
        filterNode: function (e, t) {
          return !e || -1 !== t.title.indexOf(e);
        },
        getCommonData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(u["b"])();
                case 2:
                  if (r = t.sent, n = r.data, 200 === n.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.second_verify_admin = parseInt(n.data.second_verify_admin), e.second_verify_action_admin = n.data.second_verify_action_admin;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        secondeVerifySuccess: function (e) {
          this.addFromData.code = e, this.$route.query.id ? this.$route.query.id && this.editApi() : this.createApi();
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
