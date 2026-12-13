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
    l = (a("4160"), a("c975"), a("b0c0"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("159b"), a("a27e"));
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
        async getData() {
          this.$urlUpdate({ search: this.search }, location.href, this.$route.query);
          this.tableLoading = true;
          const { data } = await i(this.page, this.limit, this.orderby, this.sort, this.search);
          if (data.status !== 200) return false;
          (data.data.list || []).forEach(row => {
            row.statusLoading = false;
          });
          this.tableData = data.data.list;
          this.total = data.data.sum;
          this.orderby = data.data.orderby;
          this.tableLoading = false;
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
        handelConfirm() {
          this.$refs.addServerForm.validate(async valid => {
            if (!valid) return false;
            if (!this.senior) {
              this.addServerFormData.account_type = undefined;
              this.addServerFormData.user_prefix = undefined;
              this.addServerFormData.buy_times = undefined;
              this.addServerFormData.reinstall_times = undefined;
              this.addServerFormData.reinstall_price = undefined;
            }
            this.submitLoading = true;
            const save = this.dialog.type === "update" ? d : o;
            const { data } = await save(this.addServerFormData);
            this.submitLoading = false;
            if (data.status !== 200) {
              this.$message({ message: data.msg, type: "error" });
              return false;
            }
            this.$message({ message: data.msg, type: "success" });
            this.addDialogVisible = false;
            this.getData();
          });
        },
        deleteServer(id) {
          this.$confirm(this.$lang.to_delete_operation, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const { data } = await c(id);
            if (data.status !== 200) {
              this.$message({ type: "error", message: data.msg });
              return false;
            }
            this.$message({ type: "success", message: this.$lang.successfully_delete });
            this.getData();
          }).catch(() => {
            this.$message({ type: "info", message: this.$lang.canceled });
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
        async getSingleStatus(row) {
          row.statusLoading = true;
          const { data } = await u(row.id);
          if (data.status !== 200) {
            row.msg = data.msg;
          } else {
            row.api_status = data.server_status;
            row.msg = data.server_status === 0 ? data.msg : this.$lang.connection_succeed;
          }
          row.statusLoading = false;
        },
        buyTimesChange: function () {
          0 === this.addServerFormData.buy_times && (this.addServerFormData.reinstall_times = 0, this.addServerFormData.reinstall_price = 0);
        },
        reinstallTimesChange: function () {
          0 === this.addServerFormData.reinstall_times && (this.addServerFormData.buy_times = 0, this.addServerFormData.reinstall_price = 0);
        }
      },
      async created() {
        const search = location.href.split("searchObj")[1];
        const query = search ? this.$arrangeUrl(encodeURI(search)) : undefined;
        if (query) this.search = JSON.parse(query)["search"];
        await this.getData();
        this.getAllStatus();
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
