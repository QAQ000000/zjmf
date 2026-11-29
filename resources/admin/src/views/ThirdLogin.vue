<template>
<div class="theme-template">
  <h2>{{ $lang.third_party_login }}</h2>
  <el-row class="topform_wrap" :gutter="15">
    <div class="oauth_msg pl-10">&#32;{{ $lang.select_third_party_login }}&#32;<el-link class="ml-10" type="primary" href="https://www.idcsmart.com/wiki_list/653.html" target="blank">{{ $lang.help_document }}&#32;</el-link></div>
    <el-alert v-if="0 == license_type" style="margin-bottom: 10px" title="" :closable="false" type="warning">
      <span>{{ $lang.zyb_tips_pay_text }}<el-link class="ml-10" type="primary" href="https://www.idcsmart.com/finance_business.html" target="blank">{{ $lang.mfcw_zyb }}&#32;</el-link></span>
    </el-alert>
    <el-row style="margin-bottom: 5px" type="flex" justify="end">
      <el-button type="primary" size="small" @click="jumpUrl">&#32;{{ $lang.moreInterface7 }}</el-button>
    </el-row>
    <el-table v-loading="updateLoading" :data="tableData">
      <div slot="empty">
        <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column label="ID" prop="id" width="160" align="center"></el-table-column>
      <el-table-column :label="$lang.name_designation" prop="name" align="center"></el-table-column>
      <el-table-column :label="$lang.developer" prop="author" align="center"></el-table-column>
      <el-table-column prop="version" :label="$lang.current_version"></el-table-column>
      <el-table-column prop="app_version" :label="$lang.latest_version"></el-table-column>
      <el-table-column :label="$lang.state" prop="status" align="center">
        <template slot-scope="{ row: n }">
          <i v-if="0 == n.status" class="el-icon-circle-close no-icon"></i>
          <i v-else-if="1 == n.status" class="el-icon-circle-check yes-icon"></i>
        </template>
      </el-table-column>
      <el-table-column :label="$lang.operation" width="200" align="center">
        <template slot-scope="{ row: n }">
          <el-button v-if="3 == n.status" style="color: #3B9113" size="small" type="text" :disabled="0 == license_type" @click="setItem(n)">{{ $lang.install }}</el-button>
          <el-button v-if="0 == n.status" style="color: #2E53E9" size="small" type="text" :disabled="0 == license_type" @click="suspend(n)">{{ $lang.start_using }}</el-button>
          <el-button v-if="1 == n.status" style="color: #D9001B" size="small" type="text" :disabled="0 == license_type" @click="suspend(n)">{{ $lang.forbidden }}</el-button>
          <el-button v-if="3 !== n.status" style="color: #F59A23" size="small" type="text" :disabled="0 == license_type" @click="setItem(n)">{{ $lang.uninstall }}</el-button>
          <el-button v-if="1 == n.status" style="color: #aaaaaa" size="small" type="text" :disabled="0 == license_type" @click="config(n)">{{ $lang.configuration }}</el-button>
          <el-popover v-if="3 !== n.status &amp;&amp; 1 == n.update_btn &amp;&amp; 1 == n.update_disable" placement="top-start" title="" width="100" trigger="hover">&#32;{{ $lang.plug_in_expired_please_renew }}&#32;<span slot="reference"><el-button class="ml-10" style="color: #F59A23" size="small" type="text" :disabled="0 == license_type || 1 == n.update_disable" @click="handleUpdate(n)">{{ $lang.update }}</el-button></span></el-popover>
          <template v-else>
            <el-button v-if="3 !== n.status &amp;&amp; 1 == n.update_btn" class="ml-10" style="color: #F59A23" slot="reference" size="small" type="text" :disabled="0 == license_type || 1 == n.update_disable" @click="handleUpdate(n)">{{ $lang.update }}</el-button>
          </template>
        </template>
      </el-table-column>
    </el-table>
  </el-row>
  <el-dialog :before-close="handleClose" :title="$lang.configuration" :visible="dialogVisible" width="35%" @update:visible="dialogVisible = $event">
    <el-form ref="elForm" style="padding-left: 20px" :label-width="labelWidth" size="small">
      <el-form-item v-for="(subItem, n) in configs" :key="n" :label="n" prop="">
        <el-input v-if='"text" === subItem.type' :style='{   width: "100%" }' size="small" :placeholder="$lang.please_enter" clearable="" v-model="subItem.value"></el-input>
        <el-input v-if='"textarea" === subItem.type' :style='{   width: "100%" }' size="small" type="textarea" :rows="3" :placeholder="$lang.please_enter" clearable="" v-model="subItem.value"></el-input>
        <el-select v-if='"select" === subItem.type' :style='{   width: "100%" }' size="small" :placeholder="$lang.please_choose" clearable="" v-model="subItem.value">
          <el-option v-for="(t, e) in item.options" :key="e" :label="t" :value="e"></el-option>
        </el-select>
        <el-radio v-if='"radio" === subItem.type' v-model="subItem.value">{{ $lang.alternative_option }}</el-radio>
        <el-checkbox v-if='"checkbox" === subItem.type' v-model="subItem.value">{{ $lang.alternative_option }}</el-checkbox>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button @click="cancel">{{ $lang.cancel }}</el-button>
      <el-button type="primary" @click="submit">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module f957 in js/ThirdLogin~31ecd969.935a2acd.js:1:3080
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("4de4"), a("caad"), a("b0c0"), a("2532"), a("96cf"), a("1da1")),
    i = a("e1b8"),
    l = a("8180"),
    o = a("7ded"),
    u = {
      metaInfo: {
        title: window.zjmf_cw_lang.third_party_login
      },
      data: function () {
        return {
          updateLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "auto" : null,
          row: {},
          dialogVisible: !1,
          tableLoading: !1,
          tableData: [],
          professionalFunc: void 0,
          configForm: {},
          oauthConfigList: [],
          configs: [],
          license_type: 1
        };
      },
      mounted: function () {
        this.getCommon(), this.getOauthConfig(), this.getOauth(), this.license_type = sessionStorage.getItem("zjmf_cw_license_type");
      },
      methods: {
        jumpUrl: function () {
          window.open("https://market.idcsmart.com/shop/#/app-store?type=oauth");
        },
        handleUpdate: function (t) {
          var e = this,
            a = {
              name: t.dirName,
              module: t.module,
              id: t.id,
              app_id: t.app_id
            };
          this.updateLoading = !0, Object(l["k"])(a).then(function (t) {
            200 === t.data.status ? (e.getOauth(), e.getOauthConfig(), e.$message.success(t.data.msg)) : e.$message.error(t.data.msg), e.updateLoading = !1;
          }).catch(function (t) {
            e.updateLoading = !1;
          });
        },
        setItem: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  if (!e.professionalFunc.includes("Oauth")) {
                    a.next = 14;
                    break;
                  }
                  return n = {
                    dirName: t.dirName
                  }, a.next = 4, Object(i["c"])(n);
                case 4:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 9;
                    break;
                  }
                  return e.$message.error(s.msg), a.abrupt("return");
                case 9:
                  e.$message.success(s.msg), e.getOauth(), e.getOauthConfig(), a.next = 15;
                  break;
                case 14:
                  e.$message.warning(e.$lang.free_version_this_feature_is_not_available);
                case 15:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        submit: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n, r, s, l, o;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  if (!t.professionalFunc.includes("Oauth")) {
                    e.next = 18;
                    break;
                  }
                  for (r in a = {
                    dirName: t.row.dirName
                  }, n = {}, t.configs) s = t.configs[r], n[s.name] = s.value;
                  return a.app = n, e.next = 7, Object(i["d"])(t.$qs.stringify(a));
                case 7:
                  if (l = e.sent, o = l.data, 200 === o.status) {
                    e.next = 12;
                    break;
                  }
                  return t.$message.error(o.msg), e.abrupt("return");
                case 12:
                  t.$message.success(o.msg), t.getOauth(), t.getOauthConfig(), t.dialogVisible = !1, e.next = 19;
                  break;
                case 18:
                  t.$message.warning(t.$lang.free_version_this_feature_is_not_available);
                case 19:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getOauthConfig: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["a"])();
                case 2:
                  if (a = e.sent, n = a.data, 200 === n.status) {
                    e.next = 7;
                    break;
                  }
                  return t.$message.error(n.msg), e.abrupt("return");
                case 7:
                  t.oauthConfigList = n.data;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        config: function (t) {
          this.row = t, this.configs = this.oauthConfigList.filter(function (e) {
            return e.dirName === t.dirName;
          })[0].config, this.dialogVisible = !0;
        },
        cancel: function () {
          this.dialogVisible = !1;
        },
        handleClose: function (t) {
          t();
        },
        suspend: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  if (!e.professionalFunc.includes("Oauth")) {
                    a.next = 13;
                    break;
                  }
                  return n = {
                    dirName: t.dirName
                  }, a.next = 4, Object(i["e"])(n);
                case 4:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 9;
                    break;
                  }
                  return e.$message.error(s.msg), a.abrupt("return");
                case 9:
                  e.$message.success(s.msg), e.getOauth(), a.next = 14;
                  break;
                case 13:
                  e.$message.warning(e.$lang.free_version_this_feature_is_not_available);
                case 14:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getCommon: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["b"])();
                case 2:
                  a = e.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : t.professionalFunc = n.data.pro_support_features;
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getOauth: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["b"])();
                case 2:
                  a = e.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : t.tableData = n.data;
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      }
    },
    c = u,
    d = (a("5a70"), a("2877")),
    p = Object(d["a"])(c, n, r, !1, null, "495b0d15", null);
  e["default"] = p.exports;
}
</script>

<style scoped data-scope="data-v-495b0d15">
.oauth_msg {
  margin-left: 10px;
  margin-bottom: 5px;
  background-color: rgba(255,160,0,.1);
  color: #798494;
  border-left: 4px solid #ffa000;
  font-size: 12px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  width: 100%;
  height: 20px;
}
.ml-10 {
  margin-left: 10px;
}
</style>
