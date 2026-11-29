<template>
<div>
  <el-row>
    <el-col :span="24">
      <el-select class="mr-10" style="width: 200px" size="small" multiple="" clearable="" placeholder="请选择状态" @change="getData" v-model="search.developer_status">
        <el-option v-for="(e, t) in statusOptions" :key="t" :value="e.value" :label="e.label"></el-option>
      </el-select>
      <span class="search-mobile">
        <el-input class="mr-10" style="width: 200px" size="small" placeholder="请输入关键字" @keyup.enter.native="getData" v-model="search.keywords">
          <el-button slot="append" size="small" type="primary" icon="el-icon-search" @click="getData"></el-button>
        </el-input>
      </span>
    </el-col>
  </el-row>
  <el-table class="mt-10" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i> 正在加载 ... </span>
      <span v-if="!(tableData.length || tableLoading)">暂无数据</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="" width="70"></el-table-column>
    <el-table-column prop="name" label="昵称" sortable="">
      <template slot-scope="{ row: n }">
        <el-popover placement="right" width="200" trigger="hover" :content='"开发者描述:" + n.desc'>
          <router-link v-if='"Active" === n.status || "Suspended" === n.status' slot="reference" :to='{   path: "/customer-view/developer",   query: {     id: n.uid   } }'>
            <el-link type="primary">{{ n.name }}</el-link>
          </router-link>
          <span v-else slot="reference">{{ n.name }}</span>
        </el-popover>
      </template>
    </el-table-column>
    <el-table-column prop="phonenumber" label="手机号" sortable="" align="center"></el-table-column>
    <el-table-column prop="certifi_status" label="认证信息" sortable="" align="center" width="110"></el-table-column>
    <el-table-column prop="sell_app" label="可售应用" sortable="" width="120"></el-table-column>
    <el-table-column prop="sell.count" label="销量" sortable=""></el-table-column>
    <el-table-column prop="sell.total" label="收入" sortable=""></el-table-column>
    <el-table-column prop="create_time" label="创建时间" sortable="" width="135" align="center">
      <template slot-scope="{ row: n }">
        <span>{{ n.create_time ? $moment(1e3 * n.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="status_zh" label="状态" sortable="" align="center" width="85">
      <template slot-scope="{ row: n }">
        <el-popover v-if='"Suspended" === n.status || "Cancelled" === n.status' placement="top" title="" width="250" trigger="hover" content="">
          <span v-if='"Suspended" === n.status'> 停用原因: {{ n.suspended_reason }}&#32;</span>
          <span v-if='"Cancelled" === n.status'> 驳回原因: {{ n.cancelled_reason }}&#32;</span>
          <span slot="reference">{{ n.status_zh }}</span>
        </el-popover>
        <span v-else>{{ n.status_zh }}</span>
      </template>
    </el-table-column>
    <el-table-column label="操作" width="140">
      <template slot-scope="{ row: n }">
        <el-button v-if='"Pending" === n.status' class="span-primary" size="small" type="text" @click='optHandleClick(n, "Active")'> 通过</el-button>
        <el-button v-if='"Pending" === n.status' class="span-danger" size="small" type="text" @click='optHandleClick(n, "Cancelled")'>驳回</el-button>
        <el-button v-if='"Active" === n.status' class="span-danger" size="small" type="text" @click='optHandleClick(n, "Suspended")'>停用</el-button>
        <el-button v-if='"Suspended" === n.status' class="span-primary" size="small" type="text" @click='optHandleClick(n, "Active")'>启用</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 0426 in js/customerDeveloperList~31ecd969.59747099.js:1:102
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    o = a("8bd6"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.developer_list
      },
      data: function () {
        return {
          tableLoading: !1,
          statusOptions: [{
            value: "Active",
            label: "启用  "
          }, {
            value: "Suspended",
            label: "停用"
          }, {
            value: "Pending",
            label: "审核中"
          }, {
            value: "Cancelled",
            label: "未通过"
          }],
          search: {
            keywords: "",
            developer_status: [],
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
        getData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(o["m"])(e.search);
                case 3:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.tableData = n.data.developer, e.total = n.data.count), e.tableLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        sortChange: function (e, t, a) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        optHandleClick: function (e, t) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            var r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  r = "", "Pending" === e.status ? "Active" === t ? (r = "确认审核通过？", a.optApi(e.id, t, r)) : "Cancelled" === t && (r = "请输入驳回原因", a.optApiReason(e.id, t, r)) : "Suspended" === e.status ? (r = "确认启用？", a.optApi(e.id, t, r)) : "Active" === e.status && (r = "请输入停用原因", a.optApiReason(e.id, t, r));
                case 2:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        optApi: function (e, t, a) {
          var n = this;
          this.$confirm(a, "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(o["e"])({
                    id: e,
                    status: t
                  });
                case 2:
                  r = a.sent, s = r.data, 200 !== s.status ? n.$message.error(s.msg) : (n.$message.success(s.msg), n.getData());
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        optApiReason: function (e, t, a) {
          var n = this;
          this.$prompt(a, "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            inputPattern: /^[\s\S]*.*[^\s][\s\S]*$/,
            inputErrorMessage: "请输入原因"
          }).then(function () {
            var a = Object(s["a"])(regeneratorRuntime.mark(function a(r) {
              var s, l, u;
              return regeneratorRuntime.wrap(function (a) {
                while (1) switch (a.prev = a.next) {
                  case 0:
                    return s = {
                      id: e,
                      status: t
                    }, "Cancelled" === t ? s.cancelled_reason = r.value : s.suspended_reason = r.value, a.next = 4, Object(o["e"])(s);
                  case 4:
                    l = a.sent, u = l.data, 200 !== u.status ? n.$message.error(u.msg) : (n.$message.success(u.msg), n.getData());
                  case 7:
                  case "end":
                    return a.stop();
                }
              }, a);
            }));
            return function (e) {
              return a.apply(this, arguments);
            };
          }()).catch(function () {
            n.$message.info("取消输入");
          });
        }
      },
      created: function () {
        this.getData();
      }
    },
    u = l,
    c = (a("ddaa"), a("2877")),
    i = Object(c["a"])(u, n, r, !1, null, "0928b04a", null);
  t["default"] = i.exports;
}
</script>

<style scoped data-scope="data-v-0928b04a">
@media screen and (max-width:768px) {
  .search-mobile {
    margin-top: 10px;
    display: inline-block;
  }
}
</style>
