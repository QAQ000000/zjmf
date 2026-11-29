<template>
<div>
  <h2>工单列表</h2>
  <el-button size="small" type="success" icon="el-icon-plus" @click="newTicketHandleClick">{{ $lang.new_work_order }}</el-button>
  <el-button class="ml-10" size="small" @click="searchWarpper = !searchWarpper">{{ searchWarpper ? $lang.pack_up_the_search : $lang.advanced_search }}</el-button>
  <transition name="el-zoom-in-top">
    <template v-if="searchWarpper">
      <el-form ref="elForm" class="unfold-search mt-10 mb-20" inline="" :model="search" label-width="90px">
        <el-form-item prop="uid" :label="$lang.client">
          <el-autocomplete :style='{   width: "160px" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="search.username">
            <template slot-scope="{ item: r }">
              <el-row>
                <el-col :span="24">
                  <span style="font-size: 14px">{{ r.username }}</span>
                  <span>{{ r.companyname ? " (" + r.companyname + ")" : "" }}</span>
                  <span>{{ r.id ? " - #" + r.id : "" }}</span>
                </el-col>
                <el-col style="margin-top: -10px" :span="24">
                  <span style="font-size: 12px; color: #999">{{ r.email }}</span>
                </el-col>
              </el-row>
            </template>
          </el-autocomplete>
        </el-form-item>
        <el-form-item prop="dptid" :label="$lang.department">
          <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.unlimited" clearable="" v-model="search.dptid">
            <el-option v-for="(t, e) in deptOptions" :key="t.id + e" :label="t.name" :value="t.id"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item prop="status" :label="$lang.state">
          <el-select :style='{   width: "160px" }' size="small" clearable="" :placeholder="$lang.select_state" v-model="search.status">
            <el-option v-for="(t, e) in statusOptions" :key="t.id + e" :style="{   color: t.color }" :label="t.title" :value="t.id"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item prop="priority" :label="$lang.priority">
          <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.unlimited" clearable="" v-model="search.priority">
            <el-option v-for="(t, e) in priorityLevelOptions" :key="t.id + e" :label="t.name" :value="t.id"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item prop="content" :label="$lang.work_order_title_content">
          <el-input :style='{   width: "160px" }' size="small" @keyup.enter.native="searchHandleClick" v-model="search.content"></el-input>
        </el-form-item>
        <el-form-item prop="tid" :label="$lang.work_order_num">
          <el-input :style='{   width: "160px" }' size="small" @keyup.enter.native="searchHandleClick" v-model="search.tid"></el-input>
        </el-form-item>
        <el-form-item label=" ">
          <el-button size="mini" type="primary" @click="searchHandleClick">{{ $lang.demand }}</el-button>
          <el-button size="mini" @click="resetHandleClick">{{ $lang.empty }}</el-button>
        </el-form-item>
      </el-form>
    </template>
  </transition>
  <el-table class="mt-10" :data="tableList" border="">
    <div slot="empty">
      <span v-if="!tableList.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableList.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="id" align="center" width="100">
      <template slot-scope="e">
        <router-link :to='{   path: "/support-ticket-detail",   query: {     id: e.row.id,     tid: e.row.tid   } }'>
          <el-link @click="toDetail(e.row.id, e.row.tid)">{{ e.row.tid }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="title" label="主题"></el-table-column>
    <el-table-column prop="active_type" label="提交人">
      <template slot-scope="e">
        <span v-if="0 === e.row.uid">{{ e.row.user_name }}</span>
        <router-link v-else :to='{   path: "/customer-view/abstract",   query: {     id: e.row.uid   } }'>
          <el-link @click="goToView(e.row.uid)">{{ e.row.user_name }}</el-link>
        </router-link>
        <el-tag v-if="1 === e.row.is_receive" class="ml-10" type="mini">{{ $lang.downstream_api_sub }}</el-tag>
        <el-tag v-if="1 === e.row.is_deliver" class="ml-10" type="mini">{{ $lang.api_upstream }}</el-tag>
      </template>
    </el-table-column>
    <el-table-column prop="active_type" label="处理人" align="center" width="150">
      <template slot-scope="{ row: n }">&#32;{{ n.handle_name || "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="active_type" label="状态" align="center" width="150">
      <template slot-scope="e">
        <div :style='"color:" + e.row.statusColor'>{{ e.row.status_title }}</div>
      </template>
    </el-table-column>
    <el-table-column prop="create_time" label="提交时间" align="center" width="150">
      <template slot-scope="e">&#32;{{ e.row.create_time ? $moment(1e3 * e.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="last_reply_time" label="上次回复" align="center" width="120">
      <template slot-scope="e">&#32;{{ $timeDiff(1e3 * e.row.last_reply_time) }}&#32;</template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getList" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 422c in js/resourcePoolWorkOrder~31ecd969.6d3ad882.js:1:201
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    u = (n("a9e3"), n("ac1f"), n("841c"), n("96cf"), n("1da1")),
    i = n("db75"),
    o = n("af9c"),
    c = n("a200"),
    s = {
      data: function () {
        return {
          searchWarpper: !1,
          tableList: [],
          tableLoading: !1,
          search: {
            tid: void 0,
            email: void 0,
            content: void 0,
            priority: void 0,
            dptid: void 0,
            uid: void 0,
            status: void 0,
            limit: Number(localStorage.getItem("limit")) || 50,
            page: 1
          },
          total: 0,
          deptOptions: [],
          statusOptions: [],
          priorityLevelOptions: [{
            id: "high",
            name: this.$lang.high
          }, {
            id: "medium",
            name: this.$lang.centre
          }, {
            id: "low",
            name: this.$lang.low
          }]
        };
      },
      mounted: function () {
        this.getList(1), this.getDepartmentData();
      },
      methods: {
        toDetail: function (t, e) {
          this.$router.push({
            path: "/support-ticket-detail",
            query: {
              id: t,
              tid: e
            }
          });
        },
        newTicketHandleClick: function () {
          this.$router.push("/add-support-ticket");
        },
        getList: function (t) {
          var e = this;
          return Object(u["a"])(regeneratorRuntime.mark(function n() {
            var r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return e.tableLoading = !0, n.next = 3, Object(i["w"])(e.search);
                case 3:
                  if (r = n.sent, e.tableLoading = !1, 200 === r.data.status) {
                    n.next = 7;
                    break;
                  }
                  return n.abrupt("return", e.$message.error(r.data.msg));
                case 7:
                  1 == t && (e.statusOptions = r.data.data.ticket_status), e.tableList = r.data.data.list, e.total = r.data.data.sum;
                case 10:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        getDepartmentData: function () {
          var t = this;
          return Object(u["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(c["l"])();
                case 2:
                  if (n = e.sent, r = n.data, 200 === r.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.deptOptions = r.data;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getList();
        },
        goToView: function (t) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: t
            }
          });
        },
        searchHandleClick: function () {
          this.adPageFlag = !1, this.OriginalSearch = !0, this.activeName = "", this.search.page = 1, this.getList();
        },
        resetHandleClick: function () {
          this.activeName = "", this.search.username = void 0, this.$refs.elForm.resetFields();
        },
        querySearchAsync: function (t, e) {
          var n = this;
          return Object(u["a"])(regeneratorRuntime.mark(function r() {
            var a, u, i;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(o["f"])(t);
                case 2:
                  if (a = r.sent, u = a.data, 200 === u.status) {
                    r.next = 7;
                    break;
                  }
                  return n.$message.error(u.msg), r.abrupt("return");
                case 7:
                  u.data.length ? e(u.data) : (i = [{
                    username: n.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], e(i));
                case 8:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        clearUid: function () {
          this.search.uid = "";
        },
        handleSelect: function (t) {
          "notFound" !== t.type && (this.search.username = t.username, this.search.uid = t.id);
        }
      }
    },
    l = s,
    d = n("2877"),
    p = Object(d["a"])(l, r, a, !1, null, null, null);
  e["default"] = p.exports;
}
</script>
