<template>
<div class="dcim_server">
  <h5 class="mt-0">&#32;{{ $lang.rubiks_cube_list_hint }}&#32;<el-link type="primary" href="https://www.idcsmart.com/wiki_list/667.html" target="blank">{{ $lang.help_document }}</el-link></h5>
  <div class="dcim_server_title">
    <div>
      <el-button size="small" type="success" icon="el-icon-plus" @click="addDialogVisible = true">{{ $lang.the_new_interface }}</el-button>
      <el-input :style='{   width: "200px",   marginLeft: "15px" }' size="small" :placeholder="$lang.search_by_name_or_ip" clearable="" v-model="search">
        <el-button slot="append" size="small" icon="el-icon-search" @click="searchData"></el-button>
      </el-input>
    </div>
  </div>
  <div class="dcim_sever_box">
    <el-table style="width: 100%" :data="tableData" border="" @sort-change="changeSort">
      <div slot="empty">
        <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column prop="id" label="ID" width="70" sortable="custom" align="center"></el-table-column>
      <el-table-column prop="api_status" width="60" align="center">
        <template slot="header">
          <i class="el-icon-refresh mr-5" style="cursor: pointer" @click="getAllStatus"></i>
          <el-popover placement="top-start" title="" width="200" trigger="hover">
            <el-row>
              <el-col :span="24">{{ $lang.rubiks_cube_list_click_status_hint }}</el-col>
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
      <el-table-column :label="$lang.connection_succeed">
        <template slot-scope="{ row: r }">
          <router-link :to='"/dcim-view?id=" + r.id'>
            <el-link @click="goToView(r.id)">{{ r.name }}</el-link>
          </router-link>
        </template>
      </el-table-column>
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
      <el-table-column prop="area" :label="$lang.area">
        <template slot-scope="{ row: r }">
          <div style="display: flex">
            <div v-for="(t, r) in r.area" :key="r">
              <el-tag style="margin-right: 5px; display: flex; align-items: center" size="small">
                <img class="mr-10" style="height: 13px" :src='"/upload/common/country/" + t.area + ".png"' alt="">
                <span>{{ t.name }}</span>
              </el-tag>
            </div>
          </div>
        </template>
      </el-table-column>
      <el-table-column :label="$lang.operation" width="135" align="center">
        <template slot-scope="{ row: r }">
          <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="goToView(r.id)">{{ $lang.edit }}&#32;</el-button>
          <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" :disabled="!r.removable" @click="deleteServer(r.id)">{{ $lang.delete }}</el-button>
        </template>
      </el-table-column>
    </el-table>
  </div>
  <el-pagination :current-page="page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
  <el-dialog :title="$lang.the_new_interface" :visible="addDialogVisible" width="800px" @update:visible="addDialogVisible = $event" @close="onClose">
    <el-row :gutter="15">
      <el-form ref="addServerForm" :model="addServerFormData" :rules="addServerFormRules" label-width="auto">
        <el-col :span="24">
          <el-row :gutter="15">
            <el-col :span="24">
              <el-form-item :label="$lang.name_designation" prop="name">
                <el-input style="width: 50%" size="small" :placeholder="$lang.please_enter_name" clearable="" v-model="addServerFormData.name"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.address" prop="hostname">
                <span slot="label">&#32;{{ $lang.address }}&#32;<el-popover placement="top-start" title="" width="auto" trigger="hover"><el-row><el-col :span="24">{{ $lang.fill_in_address_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-input style="width: 50%" size="small" :placeholder="$lang.please_enter_ip_address_or_domain_name" clearable="" v-model="addServerFormData.hostname"></el-input>
                <span class="ml-10">{{ $lang.address_hint }}</span>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.api_user_name" prop="username">
                <span slot="label">&#32;{{ $lang.api_user_name }}&#32;<el-popover placement="top-start" title="" width="auto" trigger="hover"><el-row><el-col :span="24">{{ $lang.api_dcim_user_name_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-input style="width: 50%" size="small" :placeholder="$lang.please_enter_user_name" clearable="" v-model="addServerFormData.username"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item label="APIKEY" prop="password">
                <span slot="label"> APIKEY <el-popover placement="top-start" title="" width="auto" trigger="hover"><el-row><el-col :span="24">{{ $lang.rubiks_cube_dcim_api_key }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-input style="width: 50%" size="small" :placeholder="$lang.please_enter_password" type="password" clearable="" v-model="addServerFormData.password"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.port" prop="port">
                <span slot="label">&#32;{{ $lang.port }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.the_default_port_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-input-number style="width: 50%" size="small" :controls="false" :precision="0" v-model="addServerFormData.port"></el-input-number>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.financial_mark" prop="user_prefix">
                <span slot="label">&#32;{{ $lang.financial_mark }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.financial_mark_hint_dcim }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-input style="width: 50%" size="small" :placeholder="$lang.please_enter_identifier_letter_or_number" v-model="addServerFormData.user_prefix"></el-input>
              </el-form-item>
            </el-col>
            <el-col v-if="$hiddenFunc" :span="24">
              <el-form-item :label="$lang.whether_to_disable" prop="disabled">
                <el-switch :active-value="1" :inactive-value="0" v-model="addServerFormData.disabled"></el-switch>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="handelCancel">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 2229 in js/DcimServer~31ecd969.ad0c29ce.js:1:188
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("4160"), a("c975"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    l = a("5446"),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.rubik_cube_dcim
      },
      data: function () {
        var e = this,
          t = function (t, a, r) {
            -1 !== a.indexOf("http") ? r(new Error(e.$lang.enter_domain_name)) : r();
          };
        return {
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
            name: "",
            hostname: "",
            username: "",
            password: "",
            port: 443,
            user_prefix: "",
            secure: 1,
            disabled: 0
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
                  }, location.href, e.$route.query), e.tableLoading = !0, t.next = 4, Object(l["d"])(e.page, e.limit, e.orderby, e.sort, e.search);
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
          this.getData();
        },
        onClose: function () {
          this.$refs.addServerForm.resetFields();
        },
        handelCancel: function () {
          this.addDialogVisible = !1, this.$refs.addServerForm.resetFields();
        },
        handelConfirm: function () {
          var e = this;
          this.$refs.addServerForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!a) {
                      t.next = 13;
                      break;
                    }
                    return t.next = 3, Object(l["a"])(e.addServerFormData);
                  case 3:
                    if (r = t.sent, s = r.data, 200 === s.status) {
                      t.next = 8;
                      break;
                    }
                    return e.$message({
                      message: s.msg,
                      type: "error"
                    }), t.abrupt("return", !1);
                  case 8:
                    e.$message({
                      message: s.msg,
                      type: "success"
                    }), e.addDialogVisible = !1, e.getData(), t.next = 14;
                    break;
                  case 13:
                    return t.abrupt("return", !1);
                  case 14:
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
                  return a.next = 2, Object(l["b"])(e);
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
                  return e.statusLoading = !0, a.next = 3, Object(l["e"])(e.id);
                case 3:
                  r = a.sent, s = r.data, 200 !== s.status ? e.msg = s.msg : (e.api_status = s.server_status, 0 === s.server_status ? e.msg = s.msg : e.msg = t.$lang.connection_succeed), e.statusLoading = !1;
                case 7:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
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
    o = i,
    c = (a("8a02"), a("2877")),
    u = Object(c["a"])(o, r, s, !1, null, "12eafac9", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-12eafac9">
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
</style>
