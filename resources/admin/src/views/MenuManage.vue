<template>
<div class="menu-manage">
  <h2>{{ $lang.navigation_management }}</h2>
  <div class="oauth_msg pl-10">&#32;{{ $lang.navigation_management_hint }}&#32;</div>
  <el-tabs @tab-click="handleClick" v-model="activeName">
    <el-tab-pane :label="$lang.navigation_location_management" name="first">
      <div class="loding">
        <span v-if="!menuTypes.length"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      </div>
      <el-form :model="positionData" label-width="120px">
        <el-form-item v-for="item in menuTypes" :key="item.id">
          <template slot="label">&#32;{{ item.name }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ item.desc }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></template>
          <el-select size="small" :placeholder="$lang.please_choose" v-model="item.menuid">
            <el-option v-for="(e, t) in item.list" :key="t" :label="e.name" :value="e.id"></el-option>
          </el-select>
        </el-form-item>
      </el-form>
      <div class="btn-box">
        <el-button size="small" type="primary" :loading="btnLoading" @click="saveChange">{{ $lang.save_the_changes }}</el-button>
        <el-button size="small" @click="cancelChange">{{ $lang.cancel_changes }}</el-button>
      </div>
    </el-tab-pane>
    <el-tab-pane :label="$lang.all_navigation" name="second">
      <el-form :inline="true" :model="allMenuData">
        <el-form-item>
          <el-button size="small" type="primary" @click="dialogVisible = true">{{ $lang.create_navigation }}</el-button>
        </el-form-item>
      </el-form>
      <el-table class="mt-10" style="width: 100%" :data="tableData" border="">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column :label="$lang.sequence_number" type="index" align="center" width="100" :index="indexMethod"></el-table-column>
        <el-table-column prop="name" :label="$lang.navigation_name">
          <template slot-scope="{ row: a }">
            <span :class='1 == a.is_active ? "is-active" : ""'>&#32;{{ a.name }}{{ 1 == a.is_active ? "(" + $lang.at_present + a.cn_name + ")" : "" }}&#32;</span>
          </template>
        </el-table-column>
        <el-table-column prop="cn_name" :label="$lang.type">
          <template slot-scope="{ row: n }">&#32;{{ n.cn_name }}&#32;</template>
        </el-table-column>
        <el-table-column prop="hidden" width="200" :label="$lang.operate">
          <template slot-scope="t">
            <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="toEdit(t.row)">{{ $lang.modification }}&#32;</el-button>
            <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="delNews(t.row)">{{ $lang.delete }}&#32;</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination :current-page="currentPage" :page-sizes="[50, 100]" :page-size="limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
    </el-tab-pane>
  </el-tabs>
  <el-dialog :title="$lang.create_navigation" :visible="dialogVisible" width="30%" :before-close="handleClose" @update:visible="dialogVisible = $event" @closed='handleCreateClosed("createForm")'>
    <el-form ref="createForm" :model="createData" :rules="rules" label-width="100px">
      <el-form-item prop="name" :label='$lang.navigation_name + "："'>
        <el-input :style='{   width: "80%" }' size="small" maxlength="15" :placeholder="$lang.enter_name_navigation" clearable="" v-model="createData.name"></el-input>
      </el-form-item>
      <el-form-item prop="type" :label="$lang.navigation_type">
        <el-select :style='{   width: "80%" }' size="small" :placeholder="$lang.select_navigation_type" v-model="createData.type">
          <el-option v-for="(e, t) in menuTypes" :key="t" :label="e.name" :value="e.id"></el-option>
        </el-select>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button type="primary" :loading="confirmLoading" @click="createMenu">{{ $lang.confirm }}</el-button>
      <el-button @click="dialogVisible = false">{{ $lang.cancel }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="$lang.hint" :visible="showDelModal" width="30%" :before-close="handleClose" @update:visible="showDelModal = $event" @closed='handleCreateClosed("delFrom")'>
    <p>{{ $lang.dialog_hint }}</p>
    <el-form ref="delFrom" :model="delFrom" :rules="delFromRules" label-width="120px">
      <el-form-item prop="menue_id" :label="$lang.new_current_navigation">
        <el-select :style='{   width: "80%" }' size="small" :placeholder="$lang.select_new_current_navigation" v-model="delFrom.menue_id">
          <el-option v-for="(e, t) in delMenuOptions" :key="t" :label="e.name" :value="e.id"></el-option>
        </el-select>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button type="primary" @click="changeMenuConfirm">{{ $lang.confirm }}</el-button>
      <el-button @click="showDelModal = false">{{ $lang.cancel }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 7f0f in js/MenuManage~31ecd969.de60f2fe.js:1:1637
export default function (e, t, n) {
  "use strict";

  n.r(t);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    i = (n("d81d"), n("b0c0"), n("96cf"), n("1da1")),
    l = n("c5a1"),
    s = (n("019f3"), {
      metaInfo: {
        title: window.zjmf_cw_lang.navigation_management
      },
      data: function () {
        return {
          tableLoading: !1,
          dialogVisible: !1,
          btnLoading: !1,
          confirmLoading: !1,
          showDelModal: !1,
          activeMenue: void 0,
          activeName: "first",
          total: 0,
          limit: 50,
          currentPage: 1,
          tableData: [],
          delFrom: {
            menue_id: ""
          },
          delMenuOptions: [],
          menuTypes: [],
          positionData: {
            menber: ""
          },
          allMenuData: {
            type: ""
          },
          createData: {
            name: "",
            type: ""
          },
          rules: {
            name: [{
              required: !0,
              message: this.$lang.enter_name_navigation,
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: this.$lang.select_navigation_type,
              trigger: "change"
            }]
          },
          delFromRules: {
            menue_id: [{
              required: !0,
              message: this.$lang.select_new_current_navigation,
              trigger: "change"
            }]
          }
        };
      },
      mounted: function () {
        this.getMenuTypeData(), this.getTableList();
      },
      methods: {
        indexMethod: function (e) {
          return e + 1;
        },
        cancelChange: function () {
          sessionStorage.getItem("menuTypes") && (this.menuTypes = JSON.parse(sessionStorage.getItem("menuTypes")));
        },
        getTableList: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var n, a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return n = {
                    limit: e.limit,
                    page: e.currentPage
                  }, e.tableLoading = !0, t.next = 4, Object(l["l"])(n);
                case 4:
                  a = t.sent, r = a.data, 200 !== r.status ? (e.$message.error(r.msg), e.tableLoading = !1) : (e.total = r.data.count, e.tableData = r.data.list, e.tableLoading = !1);
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        saveChange: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var n, a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return n = e.menuTypes.map(function (e) {
                    var t = {
                      id: e.id,
                      val: e.menuid || ""
                    };
                    return t;
                  }), t.next = 3, Object(l["g"])({
                    data: n
                  });
                case 3:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getMenuTypeData(), e.getTableList());
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getMenuTypeData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var n, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["m"])();
                case 2:
                  n = t.sent, a = n.data, 200 !== a.status ? e.$message.error(a.msg) : (e.menuTypes = a.data, sessionStorage.setItem("menuTypes", JSON.stringify(a.data)));
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        createMenu: function () {
          var e = this;
          this.$refs.createForm.validate(function (t) {
            if (t) {
              var n = {
                menu_type: e.createData.type,
                name: e.createData.name
              };
              e.confirmLoading = !0, Object(l["b"])(n).then(function (t) {
                200 !== t.data.status ? (e.$message.error(t.data.msg), e.confirmLoading = !1) : (2 != e.createData.type && 3 != e.createData.type || e.$router.push({
                  path: "create_menu_www",
                  query: {
                    menuId: t.data.data
                  }
                }), 1 == e.createData.type && e.$router.push({
                  path: "create_menu",
                  query: {
                    menuId: t.data.data
                  }
                }), e.confirmLoading = !1);
              });
            }
          });
        },
        toEdit: function (e) {
          2 != e.type && 3 != e.type || this.$router.push({
            path: "create_menu_www",
            query: {
              menuId: e.id,
              flag: "edit"
            }
          }), 1 == e.type && this.$router.push({
            path: "create_menu",
            query: {
              menuId: e.id,
              flag: "edit"
            }
          });
        },
        changeMenuConfirm: function () {
          var e = this;
          this.$refs.delFrom.validate(function (t) {
            if (t) {
              var n = {
                menu_id: e.delFrom.menue_id,
                old_menu_id: e.activeMenue
              };
              Object(l["f"])(n).then(function (t) {
                200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(t.data.msg), e.showDelModal = !1, e.getMenuTypeData(), e.getTableList());
              });
            }
          });
        },
        delNews: function (e) {
          var t = this;
          1 === e.is_active ? (this.activeMenue = e.id, this.delMenuOptions = [], Object(l["o"])({
            id: e.id
          }).then(function (e) {
            200 == e.data.status && (t.showDelModal = !0, t.delMenuOptions = e.data.data);
          })) : this.$confirm(this.$lang.confirm_delete_hint, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(l["e"])({
              menu_id: e.id
            }).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.getTableList());
            });
          });
        },
        handleClose: function (e) {
          e();
        },
        handleCreateClosed: function (e) {
          this.$refs[e].resetFields();
        },
        handleClick: function () {},
        handleSizeChange: function (e) {
          this.limit = e, this.getTableList();
        },
        handleCurrentChange: function (e) {
          this.currentPage = e, this.getTableList();
        }
      }
    }),
    o = s,
    u = (n("9e5b"), n("2877")),
    c = Object(u["a"])(o, a, r, !1, null, "33b2283c", null);
  t["default"] = c.exports;
}
</script>
