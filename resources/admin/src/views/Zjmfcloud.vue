<template>
<div class="dcim_server">
  <h5 class="mt-0">&#32;{{ $lang.rubiks_cube_cloud_list_hint }}&#32;<el-link type="primary" href="https://www.idcsmart.com/wiki_list/669.html" target="blank">{{ $lang.help_document }}</el-link></h5>
  <div class="dcim_server_title">
    <div>
      <el-button size="small" type="success" icon="el-icon-plus" @click="clickAddShow">{{ $lang.the_new_interface }}</el-button>
      <el-input :style='{   width: "250px",   marginLeft: "15px" }' size="small" :placeholder="$lang.search_by_name_or_ip" clearable="" v-model="search">
        <el-button slot="append" size="small" icon="el-icon-search" @click="searchData"></el-button>
      </el-input>
    </div>
  </div>
  <div class="dcim_sever_box">
    <el-table :data="tableData" border="" @sort-change="changeSort">
      <div slot="empty">
        <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column prop="id" label="ID" width="70" sortable="custom" align="center"></el-table-column>
      <el-table-column prop="api_status" width="140" align="center">
        <template slot="header">
          <i class="el-icon-refresh mr-5" style="cursor: pointer" @click="getAllStatus"></i>
          <el-popover placement="top-start" title="" width="200" trigger="hover">
            <el-row>
              <el-col :span="24">{{ $lang.rubiks_cube_cloud_status_hint }}</el-col>
            </el-row>
            <i class="el-icon-question blue_qus" slot="reference"></i>
          </el-popover>
        </template>
        <template slot-scope="{ row: r }">
          <el-tooltip v-if="!(0 !== r.api_status || r.statusLoading)" effect="light" :content="r.msg ? r.msg : $lang.connection_fail" placement="right">
            <i class="el-icon-circle-close no-icon" @click="getSingleStatus(r)"></i>
          </el-tooltip>
          <el-tooltip v-if="!(0 === r.api_status || r.statusLoading)" effect="light" :content="r.msg ? r.msg : $lang.connection_succeed" placement="right">
            <i class="el-icon-circle-check yes-icon" @click="getSingleStatus(r)"></i>
          </el-tooltip>
          <i v-if="r.statusLoading" class="el-icon-loading"></i>
        </template>
      </el-table-column>
      <el-table-column :label="$lang.name_designation" prop="name"></el-table-column>
      <el-table-column prop="hostname" label="IP"></el-table-column>
      <el-table-column prop="server_num" :label="$lang.number_of_servers" sortable="custom">
        <template slot="header">
          <span class="mr-5">{{ $lang.number_of_servers }}</span>
          <el-popover placement="top-start" title="" width="200" trigger="hover">
            <el-row>
              <el-col :span="24">{{ $lang.servers_hint }}</el-col>
            </el-row>
            <i class="el-icon-question blue_qus" slot="reference"></i>
          </el-popover>
        </template>
      </el-table-column>
      <el-table-column :label="$lang.operation" width="135" align="center">
        <template slot-scope="{ row: r }">
          <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="clickUpdateShow(r)">&#32;{{ $lang.edit }}</el-button>
          <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" :disabled="!r.removable" @click="deleteServer(r.id)">{{ $lang.delete }}</el-button>
        </template>
      </el-table-column>
    </el-table>
  </div>
  <el-pagination :current-page="page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
  <el-dialog :title="dialog.title" :visible="addDialogVisible" width="800px" @update:visible="addDialogVisible = $event" @closed="onClose">
    <el-row :gutter="15">
      <el-form ref="addServerForm" :model="addServerFormData" :rules="addServerFormRules" label-width="120px">
        <el-col :span="24">
          <el-row :gutter="15">
            <el-col :span="24">
              <el-form-item :label="$lang.name_designation" prop="name">
                <el-input style="width: 50%" size="small" :placeholder="$lang.please_enter_name" clearable="" v-model="addServerFormData.name"></el-input>
              </el-form-item>
            </el-col>
            <div class="senior">
              <el-checkbox :true-label="1" :false-label="0" v-model="senior">{{ $lang.senior }}</el-checkbox>
            </div>
            <el-col :span="24">
              <el-form-item :label="$lang.address" prop="hostname">
                <span slot="label">&#32;{{ $lang.address }}&#32;</span>
                <el-input style="width: 50%" size="small" :placeholder="$lang.please_enter_ip_address_or_domain_name" clearable="" v-model="addServerFormData.hostname"></el-input>
                <span class="ml-10">{{ $lang.address_hint }}</span>
              </el-form-item>
              <p style="text-indent: 120px; font-size: 12px; color: #666">{{ $lang.fill_in_the_demonstration }}</p>
            </el-col>
            <el-col v-if="1 == senior" :span="24">
              <el-form-item :label="$lang.account_type" prop="account_type">
                <el-select style="width: 50%" size="small" :placeholder="$lang.select_account_type" v-model="addServerFormData.account_type">
                  <el-option :label="$lang.admin" value="admin"></el-option>
                  <el-option :label="$lang.agent" value="agent"></el-option>
                </el-select>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.account_number" prop="username">
                <span slot="label">&#32;{{ $lang.account_number }}&#32;<el-popover placement="top-start" title="" width="auto" trigger="hover"><el-row><el-col :span="24">{{ $lang.api_user_name_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-input style="width: 50%" size="small" :placeholder="$lang.please_enter_user_name" clearable="" v-model="addServerFormData.username"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.password" prop="password">
                <span slot="label">&#32;{{ $lang.password }}&#32;<el-popover placement="top-start" title="" width="auto" trigger="hover"><el-row><el-col :span="24">{{ $lang.api_key_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-input style="width: 50%" size="small" :placeholder="$lang.please_enter_password" type="password" clearable="" show-password="" v-model="addServerFormData.password"></el-input>
              </el-form-item>
            </el-col>
            <el-col v-if="1 == senior" :span="24">
              <el-form-item :label="$lang.financial_mark" prop="user_prefix">
                <span slot="label">&#32;{{ $lang.financial_mark }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.financial_mark_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-input style="width: 50%" size="small" :placeholder="$lang.please_enter_identifier_letter_or_number" type="text" clearable="" v-model="addServerFormData.user_prefix"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.whether_https" prop="secure">
                <el-switch :active-value="1" :inactive-value="0" v-model="addServerFormData.secure"></el-switch>
              </el-form-item>
            </el-col>
            <el-col v-if="1 == senior" :span="6">
              <el-form-item :label="$lang.whether_to_charge_for_reloading" prop="buy_times">
                <el-switch :active-value="1" :inactive-value="0" @change="buyTimesChange" v-model="addServerFormData.buy_times"></el-switch>
              </el-form-item>
            </el-col>
            <el-col v-if="addServerFormData.buy_times &amp;&amp; 1 == senior" :span="9">
              <el-form-item :label="$lang.number_of_free_reloads" prop="reinstall_times">
                <span slot="label">&#32;{{ $lang.number_of_free_reloads }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover">&#32;{{ $lang.number_of_free_reloads_hint }}&#32;<i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-input-number size="small" :min="0" @change="reinstallTimesChange" v-model="addServerFormData.reinstall_times"></el-input-number>
              </el-form-item>
            </el-col>
            <el-col v-if="addServerFormData.buy_times &amp;&amp; 1 == senior" :span="9">
              <el-form-item :label="$lang.after_exceeding_the_unit_price_of_reloading" prop="reinstall_price">
                <span slot="label">&#32;{{ $lang.after_exceeding_the_unit_price_of_reloading }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover">&#32;{{ $lang.after_exceeding_the_unit_price_of_reloading_hint }}&#32;<i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-input-number size="small" :controls="false" :precision="2" :min="0" :disabled="0 === addServerFormData.reinstall_times || 0 === addServerFormData.buy_times" v-model="addServerFormData.reinstall_price"></el-input-number>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.whether_to_enable" prop="disabled">
                <el-switch :active-value="0" :inactive-value="1" v-model="addServerFormData.disabled"></el-switch>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="handelCancel">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module f01c in js/CloudServer~31ecd969.2c694d89.js:1:723
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("4160"), a("c975"), a("b0c0"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    l = a("a27e");
  function i(e, t, a, r, s) {
    return Object(l["a"])({
      url: "dcimcloud/server",
      params: {
        page: e,
        limit: t,
        orderby: a,
        sort: r,
        search: s
      }
    });
  }
  function o(e) {
    return Object(l["a"])({
      url: "dcimcloud/server",
      method: "post",
      data: e
    });
  }
  function c(e) {
    return Object(l["a"])({
      url: "dcimcloud/server",
      method: "delete",
      data: {
        id: e
      }
    });
  }
  function d(e) {
    return Object(l["a"])({
      url: "dcimcloud/server",
      method: "put",
      data: e
    });
  }
  function u(e) {
    return Object(l["a"])({
      url: "dcimcloud/server/".concat(e, "/status"),
      method: "post"
    });
  }
  var m = {
      metaInfo: {
        title: window.zjmf_cw_lang.cube_cloud
      },
      data: function () {
        var e = this,
          t = function (t, a, r) {
            -1 !== a.indexOf("http") ? r(new Error(e.$lang.enter_domain_name)) : r();
          };
        return {
          senior: 0,
          submitLoading: !1,
          tableLoading: !1,
          tableData: [],
          page: 1,
          limit: Number(localStorage.getItem("limit")) || 50,
          total: 0,
          orderby: "id",
          sort: "desc",
          search: "",
          addDialogVisible: !1,
          addServerFormData: {
            id: "",
            name: "",
            hostname: "",
            username: "",
            password: "",
            user_prefix: "",
            port: 0,
            secure: 1,
            disabled: 0,
            buy_times: 0,
            reinstall_times: 0,
            reinstall_price: 0,
            account_type: "admin"
          },
          addServerFormRules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_name,
              trigger: "blur"
            }],
            user_prefix: [{
              required: !1,
              pattern: /^[A-Za-z0-9]+$/,
              message: this.$lang.please_enter_the_correct_identification,
              trigger: "blur"
            }],
            hostname: [{
              required: !0,
              message: this.$lang.please_enter_ip_address_or_domain_name,
              trigger: "blur"
            }, {
              trigger: "blur",
              validator: t
            }]
          },
          dialog: {
            title: this.$lang.the_new_interface,
            type: "add"
          }
        };
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.$urlUpdate({
                    search: e.search
                  }, location.href, e.$route.query), e.tableLoading = !0, t.next = 4, i(e.page, e.limit, e.orderby, e.sort, e.search);
                case 4:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 8;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 8:
                  (r.data.list || []).forEach(function (e) {
                    e.statusLoading = !1;
                  }), e.tableData = r.data.list, e.total = r.data.sum, e.orderby = r.data.orderby, e.tableLoading = !1;
                case 13:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSizeChange: function (e) {
          this.limit = e, this.getData();
        },
        handleCurrentChange: function (e) {
          this.page = e, this.getData();
        },
        changeSort: function (e) {
          "descending" === e.order ? (this.orderby = e.prop, this.sort = "desc") : (this.orderby = e.prop, this.sort = "asc"), this.getData();
        },
        searchData: function () {
          this.page = 1, this.getData();
        },
        clickAddShow: function () {
          this.dialog = {
            title: this.$lang.the_new_interface,
            type: "add"
          }, this.addDialogVisible = !0;
        },
        clickUpdateShow: function (e) {
          this.addDialogVisible = !0, this.addServerFormData = {
            id: e.id,
            name: e.name,
            hostname: e.hostname,
            username: e.username,
            password: e.password,
            account_type: e.account_type,
            user_prefix: e.user_prefix,
            port: 0,
            secure: e.secure,
            disabled: e.disabled,
            buy_times: e.buy_times,
            reinstall_times: e.reinstall_times,
            reinstall_price: e.reinstall_price
          }, this.dialog = {
            title: this.$lang.modify_the_interface,
            type: "update"
          };
        },
        onClose: function () {
          this.senior = 0, this.addServerFormData = {
            name: "",
            hostname: "",
            username: "",
            account_type: "admin",
            password: "",
            user_prefix: "",
            port: 0,
            secure: 1,
            disabled: 0,
            buy_times: 0,
            reinstall_times: 0,
            reinstall_price: 0
          }, this.$refs.addServerForm.resetFields();
        },
        handelCancel: function () {
          this.addDialogVisible = !1, this.$refs.addServerForm.resetFields();
        },
        handelConfirm: function () {
          var e = this;
          this.$refs.addServerForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!a) {
                      t.next = 23;
                      break;
                    }
                    if (e.senior || (e.addServerFormData.account_type = void 0, e.addServerFormData.user_prefix = void 0, e.addServerFormData.buy_times = void 0, e.addServerFormData.reinstall_times = void 0, e.addServerFormData.reinstall_price = void 0), e.submitLoading = !0, r = {}, "update" !== e.dialog.type) {
                      t.next = 10;
                      break;
                    }
                    return t.next = 7, d(e.addServerFormData);
                  case 7:
                    r = t.sent, t.next = 13;
                    break;
                  case 10:
                    return t.next = 12, o(e.addServerFormData);
                  case 12:
                    r = t.sent;
                  case 13:
                    if (r = r.data, e.submitLoading = !1, 200 === r.status) {
                      t.next = 18;
                      break;
                    }
                    return e.$message({
                      message: r.msg,
                      type: "error"
                    }), t.abrupt("return", !1);
                  case 18:
                    e.$message({
                      message: r.msg,
                      type: "success"
                    }), e.addDialogVisible = !1, e.getData(), t.next = 24;
                    break;
                  case 23:
                    return t.abrupt("return", !1);
                  case 24:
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
        deleteServer: function (e) {
          var t = this;
          this.$confirm(this.$lang.to_delete_operation, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, c(e);
                case 2:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 7;
                    break;
                  }
                  return t.$message({
                    type: "error",
                    message: s.msg
                  }), a.abrupt("return", !1);
                case 7:
                  t.$message({
                    type: "success",
                    message: t.$lang.successfully_delete
                  }), t.getData();
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {
            t.$message({
              type: "info",
              message: t.$lang.canceled
            });
          });
        },
        goToView: function (e) {
          this.$router.push({
            path: "/dcim-view",
            query: {
              id: e
            }
          });
        },
        getAllStatus: function () {
          var e = this;
          (this.tableData || []).forEach(function (t) {
            e.getSingleStatus(t);
          });
        },
        getSingleStatus: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.statusLoading = !0, a.next = 3, u(e.id);
                case 3:
                  r = a.sent, s = r.data, 200 !== s.status ? e.msg = s.msg : (e.api_status = s.server_status, 0 === s.server_status ? e.msg = s.msg : e.msg = t.$lang.connection_succeed), e.statusLoading = !1;
                case 7:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        buyTimesChange: function () {
          0 === this.addServerFormData.buy_times && (this.addServerFormData.reinstall_times = 0, this.addServerFormData.reinstall_price = 0);
        },
        reinstallTimesChange: function () {
          0 === this.addServerFormData.reinstall_times && (this.addServerFormData.buy_times = 0, this.addServerFormData.reinstall_price = 0);
        }
      },
      created: function () {
        var e = this;
        return Object(n["a"])(regeneratorRuntime.mark(function t() {
          var a;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return a = location.href.split("searchObj")[1] ? e.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0, a && (e.search = JSON.parse(a)["search"]), t.next = 4, e.getData();
              case 4:
                e.getAllStatus();
              case 5:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      watch: {
        search: function (e) {
          "" === e && this.getData();
        }
      }
    },
    p = m,
    _ = (a("bc47"), a("2877")),
    g = Object(_["a"])(p, r, s, !1, null, "04a66c5c", null);
  t["default"] = g.exports;
}
</script>

<style scoped data-scope="data-v-04a66c5c">
.fr {
  float: right;
}
.dcim_sever_box {
  margin: 20px 0;
}
i {
  cursor: pointer;
}
@media screen and (max-width:767px) {
  .dcim_server_title .el-input-group {
    margin-top: 20px;
  }
  ::v-deep .el-dialog {
    width: 90% !important;
  }
}
.senior {
  position: absolute;
  right: 3rem;
  top: 10px;
}
</style>
