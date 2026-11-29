<template>
<div class="box">
  <h3 class="mt-0 mb-10">{{ $lang.product_suspension_request }}</h3>
  <h5 class="mt-0 mb-10">{{ $lang.select_cancel_order }}<el-link @click="openDoc">{{ $lang.help_document }}</el-link></h5>
  <div style="display: flex; justify-content: space-between">
    <el-button type="primary" size="small" :loading="loading" @click="cancelReason">{{ $lang.cancel_cause_management }}</el-button>
    <el-dialog v-on="$listeners" v-bind="$attrs" :visible="diaVisible" :title="$lang.cancel_cause_management" width="500px" @update:visible="diaVisible = $event" @open="onOpen" @close="onClose">
      <div class="limit_reason">
        <el-row v-for="(item, n) in cancelReasonOptions" :key="n" :style='{   marginBottom: "10px" }' :gutter="15">
          <el-col :span="21">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_reason" v-model="item.reason"></el-input>
          </el-col>
          <el-col v-if="1 !== item.id &amp;&amp; 2 !== item.id" class="removeIcon" :span="1">
            <i class="el-icon-remove" @click="removeReason(item, n)"></i>
          </el-col>
          <el-col v-if="n === cancelReasonOptions.length - 1" class="addIcon" :span="1">
            <i class="el-icon-circle-plus" @click="addReason"></i>
          </el-col>
        </el-row>
      </div>
      <div slot="footer">
        <el-button size="small" @click="close">{{ $lang.cancel }}</el-button>
        <el-button size="small" type="primary" @click="handelConfirm">{{ $lang.confirm }}</el-button>
      </div>
    </el-dialog>
  </div>
  <el-table class="mt-10" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="username" :label="$lang.name" align="center">
      <template slot-scope="{ row: n }">
        <div class="first-row">
          <router-link :to='{   path: "/customer-view/abstract",   query: {     id: n.uid   } }'>
            <el-link :style="{   color: n.group_colour }" type="primary" @click="goToView(n.uid)">&#32;{{ n.username }}&#32;</el-link>
          </router-link>
          <el-tooltip v-if="n.company_status === $lang.certified" class="item" effect="light" :content="$lang.enterprise_certified" placement="right">
            <i class="iconfont icon-qiyerenzheng color-suc indent2"></i>
          </el-tooltip>
          <el-tooltip v-else-if="n.company_status === $lang.unverified &amp;&amp; n.person_status === $lang.certified" class="item" effect="light" :content="$lang.person_certified" placement="right">
            <i class="iconfont icon-gerenrenzheng1 color-suc indent2"></i>
          </el-tooltip>
        </div>
        <div class="second-row">&#32;{{ n.companyname || "" }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="domain" :label="$lang.product" width="240" align="center">
      <template slot-scope="scope">
        <span v-show="!scope.row.hosts.length"></span>
        <el-tooltip v-if='scope.row.hosts.length &amp;&amp; "upgrade" === scope.row.hosts[0].invoice_type' effect="light" :content="$lang.demotioneing_run_product" placement="top">
          <img style="float: left; margin: 3px 5px 0 0" src="img/upgrade.4d4bbae5.svg" alt="" width="13">
        </el-tooltip>
        <el-popover v-show="scope.row.hosts.length" trigger="hover" placement="bottom" width="600">
          <table style="border-spacing: 0" cellpadding="10">
            <thead>
              <tr>
                <th class="popover_table_th1">{{ $lang.product }}</th>
                <th class="popover_table_th2">{{ $lang.sum }}</th>
                <th class="popover_table_th3" style="width: 60px">{{ $lang.period }}</th>
                <th class="popover_table_th4" style="width: 200px">IP</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(n, r) in scope.row.hosts" :key="r" class="popover_table_tr">
                <td class="popover_table_th1">
                  <router-link v-if="scope.row.hosts.length &amp;&amp; 0 !== scope.row.hosts[0].hostid" :to='{   name: "productInnerpage",   query: {     id: n.uid,     hid: n.hostid,     fa: "product-list"   } }'>
                    <el-link>{{ n.name + (n.domain ? "(" + n.domain + ")" : "") }}</el-link>
                  </router-link>
                  <span v-else>{{ n.name + (n.domain ? "(" + n.domain + ")" : "") }}</span>
                </td>
                <td class="popover_table_th2">
                  <el-row>
                    <el-col>{{ n.firstpaymentamount }}</el-col>
                    <el-col v-if="1 === n.initiative_renew">
                      <span style="font-size: 12px; color: #798494">{{ $lang.automatic_renewal }}</span>
                    </el-col>
                  </el-row>
                </td>
                <td class="popover_table_th3" style="width: 60px">{{ n.billingcycle }}</td>
                <td class="popover_table_th4" style="width: 200px">{{ n.dedicatedip }}</td>
              </tr>
            </tbody>
          </table>
          <div class="name-wrapper" slot="reference">
            <router-link v-if="scope.row.hosts.length &amp;&amp; 0 !== scope.row.hosts[0].hostid" :to='{   name: "productInnerpage",   query: {     id: scope.row.hosts[0].uid,     hid: scope.row.hosts.length ? scope.row.hosts[0].hostid : "",     fa: "productList"   } }'>
              <el-link>&#32;{{ scope.row.hosts.length ? scope.row.hosts[0].name : "" }}&#32;</el-link>
              <div class="second-row">{{ scope.row.hosts[0] ? scope.row.hosts[0].domain : "" }}</div>
            </router-link>
            <span v-else>
              <div>{{ scope.row.hosts.length ? scope.row.hosts[0].name : "" }}</div>
              <div class="second-row">{{ scope.row.hosts[0] ? scope.row.hosts[0].domain : "" }}</div>
            </span>
          </div>
        </el-popover>
      </template>
    </el-table-column>
    <el-table-column prop="dedicatedip" label="IP" width="120"></el-table-column>
    <el-table-column prop="type" :label="$lang.type_immediate_due" width="165" align="center"></el-table-column>
    <el-table-column prop="reason" :label="$lang.reason" width="200"></el-table-column>
    <el-table-column prop="create_time" :label="$lang.req_time" sortable="" width="180" align="center">
      <template slot-scope="{ row: n }">
        <span>{{ n.create_time ? $moment(1e3 * n.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="nextduedate" :label="$lang.delete_time" sortable="" width="180" align="center">
      <template slot-scope="{ row: n }">
        <span>{{ n.nextduedate ? $moment(1e3 * n.nextduedate).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="domainstatus" :label="$lang.product_status" sortable="" align="center">
      <template slot-scope="{ row: n }">
        <span :style="{   color: n.domainstatus.color }">{{ n.domainstatus.name }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="cancel_status" :label="$lang.execution_status" align="center"></el-table-column>
    <el-table-column prop="" :label="$lang.operation" width="80" align="center">
      <template slot-scope="{ row: n }">
        <el-button v-if='"被删除" !== n.domainstatus.name' class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteHanleClick(n)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 551f2 in js/CustomerCancelReq~31ecd969.b5f51b9d.js:1:198
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (n("a434"), n("a9e3"), n("ac1f"), n("841c"), n("96cf"), n("1da1")),
    o = n("c2b8"),
    i = n("f6b0"),
    c = {
      metaInfo: {
        title: window.zjmf_cw_lang.product_suspension_request
      },
      data: function () {
        return {
          tableLoading: !1,
          loading: !1,
          delArr: [],
          cancelReasonOptions: [],
          diaVisible: !1,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc"
          },
          tableData: [],
          total: 0
        };
      },
      methods: {
        goToView: function (t) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: t
            }
          });
        },
        openDoc: function () {
          open("https://www.idcsmart.com/wiki_list/654.html");
        },
        removeReason: function (t, e) {
          0 !== e && 1 !== e ? (this.delArr.push(t.id), this.cancelReasonOptions.splice(e, 1)) : this.$message.error(this.$lang.reason_modified_nodelete);
        },
        addReason: function () {
          var t = {
            id: "",
            reason: ""
          };
          this.cancelReasonOptions.push(t);
        },
        onOpen: function () {
          this.delArr = [];
        },
        onClose: function () {
          this.$emit("update:visible", !1), this.diaVisible = !1, this.delArr = [];
        },
        close: function () {
          this.diaVisible = !1, this.delArr = [];
        },
        handelConfirm: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a, r, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  if (n = t.lodash.pullAllWith(t.cancelReasonOptions, [{
                    id: "",
                    reason: ""
                  }], t.lodash.isEqual), n.length) {
                    e.next = 4;
                    break;
                  }
                  return t.$message.error(t.$lang.enter_reason_submit), e.abrupt("return");
                case 4:
                  return a = {
                    reason: n,
                    del: t.delArr
                  }, e.next = 7, Object(o["c"])(a);
                case 7:
                  r = e.sent, s = r.data, 200 !== s.status ? t.$message.error(s.msg) : (t.$message.success(s.msg), t.diaVisible = !1);
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        cancelReason: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.loading = !0, e.next = 3, Object(o["a"])();
                case 3:
                  n = e.sent, a = n.data, t.cancelReasonOptions = a.data, t.diaVisible = !0, t.loading = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getData: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(i["C"])(t.search);
                case 3:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : (t.tableData = a.data.list, t.total = a.data.total), t.tableLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function (t) {
          this.search.page = 1, this.getData();
        },
        sortChange: function (t, e, n) {
          this.search.order = t.prop, "ascending" === t.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        deleteHanleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function n() {
            var a, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(i["l"])(t.id);
                case 2:
                  a = n.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData());
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))).catch(function () {});
        }
      },
      created: function () {
        this.getData();
      }
    },
    l = c,
    u = (n("7618"), n("2877")),
    d = Object(u["a"])(l, a, r, !1, null, "5e963c19", null);
  e["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-5e963c19">
.box::v-deep .el-table td {
  height: 45px !important;
  padding: 0 !important;
}
.box::v-deep .el-table .not_first_group td {
  padding: 0 !important;
}
.addIcon,.removeIcon {
  color: #5cb6ff;
  font-size: 20px;
  cursor: pointer;
  height: 32px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  -webkit-transition: all .1s;
  transition: all .1s;
}
.addIcon {
  margin-left: 4px;
}
.addIcon:hover {
  color: #67c23a;
}
.removeIcon:hover {
  color: red;
}
.limit_reason {
  padding: 0 10px;
  max-height: 400px;
  overflow-x: hidden;
  overflow-y: scroll;
}
.limit_reason::-webkit-scrollbar {
  width: 5px;
  height: 8px;
}
.limit_reason::-webkit-scrollbar-thumb {
  border-radius: 10px;
  background-image: -webkit-gradient(linear,left bottom,left top,from(#ddd),to(#ddd));
  background-image: linear-gradient(0deg,#ddd 0,#ddd);
  -webkit-box-shadow: none;
}
.limit_reason::-webkit-scrollbar-track {
  border-radius: 10px;
  background-color: none;
  -webkit-box-shadow: none;
}
.popover_table_th1 {
  width: 550px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 4px;
}
.popover_table_th2 {
  width: 170px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 4px;
}
.popover_table_th3 {
  width: 105px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 4px;
  white-space: nowrap;
}
.popover_table_th4,.popover_table_th5,.popover_table_th6 {
  width: 300px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 4px;
}
.popover_table_tr:hover {
  background-color: #f5f7fa !important;
}
</style>
