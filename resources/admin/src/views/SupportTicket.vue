<template>
<div class="workOrder">
  <h5 class="mt-0">{{ $lang.work_order_list_hint }}</h5>
  <el-alert v-if="haveNew" style="margin-bottom: 10px" :title="$lang.attention_new_work_order" type="warning" :closable="false"></el-alert>
  <audio preload="auto" id="audio" src="media/ticket_music.3882b501.mp3"></audio>
  <div class="autorefresh">
    <span style="font-size: 12px; color: #798494; margin-right: 10px">{{ $lang.automatically_refresh }}</span>
    <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.please_choose" @change="autoRefreshHandleClick" v-model="autoRefreshTime">
      <el-option :label="$lang.no_refresh" value="never"></el-option>
      <el-option :label="$lang.thirty_second" value="0.5"></el-option>
      <el-option :label="$lang.one_minute" value="1"></el-option>
      <el-option :label="$lang.two_minute" value="2"></el-option>
      <el-option :label="$lang.three_minute" value="3"></el-option>
      <el-option :label="$lang.ten_minute" value="10"></el-option>
      <el-option :label="$lang.fifteen_minute" value="15"></el-option>
      <el-option :label="$lang.thrty_minute" value="30"></el-option>
    </el-select>
  </div>
  <el-tabs type="card" @tab-click="handleClick" v-model="activeName">
    <el-tab-pane v-for="(e, t) in statusCustomOptions" :key="t" :label="e.title" :name="e.id"></el-tab-pane>
  </el-tabs>
  <div class="search_warpper"></div>
  <el-row class="mt-10 mb-10">
    <el-col :md="24">
      <el-button size="small" type="success" icon="el-icon-plus" @click="newTicketHandleClick">&#32;{{ $lang.new_work_order }}</el-button>
      <el-button class="ml-10" size="small" @click="changeSearchWarpper">&#32;{{ searchWarpper ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
    </el-col>
  </el-row>
  <transition name="el-zoom-in-top">
    <template v-if="searchWarpper">
      <el-form ref="elForm" class="unfold-search mt-10 mb-20" inline="" :model="search" label-width="90px">
        <el-form-item prop="uid" :label="$lang.client">
          <el-autocomplete :style='{   width: "160px" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="search.username">
            <template slot-scope="{ item: a }">
              <el-row>
                <el-col :span="24">
                  <span style="font-size: 14px">{{ a.username }}</span>
                  <span>{{ a.companyname ? " (" + a.companyname + ")" : "" }}</span>
                  <span>{{ a.id ? " - #" + a.id : "" }}</span>
                </el-col>
                <el-col style="margin-top: -10px" :span="24">
                  <span style="font-size: 12px; color: #999">{{ a.email }}</span>
                </el-col>
              </el-row>
            </template>
          </el-autocomplete>
        </el-form-item>
        <el-form-item prop="dptid" :label="$lang.department">
          <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.unlimited" clearable="" v-model="search.dptid">
            <el-option v-for="(e, t) in deptOptions" :key="e.id + t" :label="e.name" :value="e.id"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item prop="status" :label="$lang.state">
          <el-select :style='{   width: "160px" }' size="small" clearable="" :placeholder="$lang.select_state" v-model="search.status">
            <el-option v-for="(e, t) in statusOptions" :key="e.id + t" :style="{   color: e.color }" :label="e.title" :value="e.id"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item prop="priority" :label="$lang.priority">
          <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.unlimited" clearable="" v-model="search.priority">
            <el-option v-for="(e, t) in priorityLevelOptions" :key="e.id + t" :label="e.name" :value="e.id"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item prop="content" :label="$lang.work_order_title_content" :label-width='"US" === $lang.display_flag ? "120px" : "90px"'>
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
  <el-table class="mt-10" style="width: 100%" :data="ticketTableData" border="" @sort-change="sortChange" @selection-change="handleSelectionChange">
    <div slot="empty">
      <span v-if="!ticketTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(ticketTableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column type="selection" width="45"></el-table-column>
    <el-table-column prop="id" label="ID" sortable="" width="80">
      <template slot-scope="t">
        <router-link :to='{   path: "/support-ticket-detail",   query: {     id: t.row.id,     tid: t.row.tid   } }'>
          <el-link @click="toDetail(t.row.id, t.row.tid)">{{ t.row.tid }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="title" :label="$lang.work_order_title">
      <template slot-scope="t">
        <router-link :to='{   path: "/support-ticket-detail",   query: {     id: t.row.id,     tid: t.row.tid   } }'>
          <el-link :style='{   "font-weight": t.row.admin_unread ? "600" : "400" }' @click="toDetail(t.row.id, t.row.tid)">{{ t.row.title }}</el-link>
        </router-link>
        <span v-if="t.row.admin_unread" class="newIcon">
          <i class="iconfont icon-new"></i>
        </span>
      </template>
    </el-table-column>
    <el-table-column prop="user_name" :label="$lang.submitter">
      <template slot-scope="t">
        <span v-if="0 === t.row.uid">{{ t.row.user_name }}</span>
        <router-link v-else :to='{   path: "/customer-view/abstract",   query: {     id: t.row.uid   } }'>
          <el-link @click="goToView(t.row.uid)">{{ t.row.user_name }}</el-link>
        </router-link>
        <el-tag v-if="1 === t.row.is_receive" class="ml-10" type="mini">{{ $lang.downstream_api_sub }}</el-tag>
        <el-tag v-if="1 === t.row.is_deliver" class="ml-10" type="mini">{{ $lang.api_upstream }}</el-tag>
      </template>
    </el-table-column>
    <el-table-column prop="status_title" :label="$lang.state" sortable="" width="90">
      <template slot-scope="t">
        <span v-if="1 === t.row.deliver_status || 2 === t.row.deliver_status" :style="{   color: t.row.statusColor }">&#32;{{ t.row.deliver_status_title }}&#32;</span>
        <span v-else :style="{   color: t.row.statusColor }">{{ t.row.status_title }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="handle_name" :label="$lang.handler" width="90">
      <template slot-scope="{ row: a }">&#32;{{ a.handle_name || "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="department_name" :label="$lang.department" width="120"></el-table-column>
    <el-table-column prop="create_time" :label="$lang.submit_time" sortable="" width="135" align="center">
      <template slot-scope="t">&#32;{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="last_reply_time" :label="$lang.last_reply" width="120">
      <template slot-scope="t">&#32;{{ $timeDiff(1e3 * t.row.last_reply_time) }}&#32;</template>
    </el-table-column>
  </el-table>
  <el-row class="mt-10">
    <el-col :md="24">&#32;{{ $lang.selected_item }}: <el-button size="small" :loading="closeLoading" @click="closeTicketHandleClick">{{ $lang.shut_down }}</el-button><el-button size="small" type="danger" :loading="deleteLoading" @click="deleteTicketHandleClick">{{ $lang.delete }}&#32;</el-button></el-col>
  </el-row>
  <el-pagination v-if="adPageFlag &amp;&amp; !OriginalSearch" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, prev, pager, next, jumper" :total="vuexTotal" @current-change="adSizeChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-pagination v-else class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 8a83 in js/SupportTicket~31ecd969.f697f0e6.js:1:638
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    i = (a("4160"), a("b0c0"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    s = a("dd77"),
    o = a("af9c"),
    c = a("a200"),
    l = a("7ce2"),
    u = a.n(l),
    d = {
      metaInfo: {
        title: window.zjmf_cw_lang.work_order_list
      },
      inject: ["reload"],
      data: function () {
        return {
          haveNew: !1,
          musicTimer: void 0,
          timer: void 0,
          searchWarpper: !1,
          tableLoading: !1,
          adPageFlag: !1,
          OriginalSearch: void 0,
          first: !0,
          vuexTotal: this.$store.state.searchObj.total,
          mergeLoading: !1,
          closeLoading: !1,
          deleteLoading: !1,
          timeWidth: window.document.body.clientWidth > 768 ? "200px" : "100px",
          activeName: "pending",
          search: {
            tid: void 0,
            email: void 0,
            content: void 0,
            priority: void 0,
            dptid: void 0,
            uid: void 0,
            status: void 0,
            orderby: "last_reply_time",
            sorting: "desc",
            limit: Number(localStorage.getItem("limit")) || 50,
            page: 1
          },
          total: 0,
          deptOptions: [],
          customerOptions: [],
          statusOptions: [],
          statusCustomOptions: [{
            title: this.$lang.pending,
            id: "1"
          }, {
            title: this.$lang.replied_tags,
            id: "2"
          }, {
            title: this.$lang.waiting,
            id: "5"
          }, {
            title: this.$lang.shut_down,
            id: "4"
          }, {
            title: this.$lang.all,
            id: "0"
          }],
          priorityLevelOptions: [{
            id: "high",
            name: this.$lang.high
          }, {
            id: "medium",
            name: this.$lang.centre
          }, {
            id: "low",
            name: this.$lang.low
          }],
          autoRefreshTime: "never",
          ticketTableData: [],
          selectedTableData: [],
          selectedTableDataIds: [],
          btnLoading: !1
        };
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getData(), this.getDepartmentData(), this.userTastes();
      },
      methods: {
        userTastes: function () {
          var e = this;
          clearInterval(this.timer);
          var t = localStorage.getItem("userTastes");
          if (t) {
            var a = t;
            if (this.autoRefreshTime = a, "never" === a) return void clearInterval(this.timer);
            "never" !== a || "custom" !== a ? this.timer = setInterval(function () {
              e.getData();
            }, 60 * parseFloat(a) * 1e3) : clearInterval(this.timer);
          }
        },
        handleClick: function (e) {
          window.cancel(), this.search.status = "0" == e.name ? "" : parseFloat(e.name), this.getData();
        },
        changeSearchWarpper: function () {
          this.searchWarpper = !this.searchWarpper;
        },
        adSearch: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            var r, n, i, o;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return r = {}, Object.assign(r, t.$route.query), r.page = e, r.table = t.$route.query.type, r.limit = Number(localStorage.getItem("limit")) || 50, a.next = 7, Object(s["a"])(r);
                case 7:
                  n = a.sent, i = n.data, t.ticketTableData = i.data, t.vuexTotal = i.sum, t.btnLoading = !1, o = JSON.parse(JSON.stringify(t.$route.query)), o.page = e, delete o.request_time, t.$router.push({
                    query: u()({}, o)
                  });
                case 16:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        adSizeChange: function (e) {
          this.adSearch(e);
        },
        clearUid: function () {
          this.search.uid = "";
        },
        handleSelect: function (e) {
          "notFound" !== e.type && (this.search.username = e.username, this.search.uid = e.id);
        },
        querySearchAsync: function (e, t) {
          var a = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var n, i, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(o["f"])(e);
                case 2:
                  if (n = r.sent, i = n.data, 200 === i.status) {
                    r.next = 7;
                    break;
                  }
                  return a.$message.error(i.msg), r.abrupt("return");
                case 7:
                  i.data.length ? t(i.data) : (s = [{
                    username: a.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], t(s));
                case 8:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        sortChange: function (e, t, a) {
          this.search.orderby = e.prop, "ascending" === e.order ? this.search.sorting = "asc" : this.search.sorting = "desc", this.getData();
        },
        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r, n, i, o, l, u;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (e.$urlUpdate(e.search, location.href, e.$route.query), !e.$route.query.type || e.OriginalSearch) {
                    t.next = 21;
                    break;
                  }
                  return e.tableLoading = !0, e.adPageFlag = !0, a = {}, Object.assign(a, e.$route.query), a.table = e.$route.query.type, a.limit = Number(localStorage.getItem("limit")) || 50, e.search.page = e.$route.query.page || 1, delete a.type, t.next = 12, Object(s["a"])(a);
                case 12:
                  r = t.sent, n = r.data, e.ticketTableData = n.data, e.statusOptions = n.ticket_status, e.statusOptions.unshift({
                    color: "#000000",
                    id: 0,
                    title: e.$lang.free_position
                  }), e.vuexTotal = n.sum, e.tableLoading = !1, t.next = 57;
                  break;
                case 21:
                  if (!e.$store.state.adFlag || !e.first) {
                    t.next = 31;
                    break;
                  }
                  e.adPageFlag = e.$store.state.adFlag, e.ticketTableData = e.$store.state.searchObj.data, e.statusOptions = e.$store.state.searchObj.ticket_status, e.statusOptions.unshift({
                    color: "#000000",
                    id: 0,
                    title: e.$lang.free_position
                  }), e.vuexTotal = e.$store.state.searchObj.sum, e.first = !1, e.$store.commit("setAdFlag", !1), t.next = 57;
                  break;
                case 31:
                  return e.ticketTableData = [], e.tableLoading = !0, t.next = 35, Object(c["n"])(e.search);
                case 35:
                  if (i = t.sent, o = i.data, e.total = o.data.sum, 200 === o.status) {
                    t.next = 41;
                    break;
                  }
                  return e.$message.error(o.msg), t.abrupt("return", !1);
                case 41:
                  e.ticketTableData = o.data.list, e.haveNew = !1, e.statusOptions = o.data.ticket_status, e.statusOptions.unshift({
                    color: "#000000",
                    id: 0,
                    title: e.$lang.free_position
                  }), e.total = o.data.sum, e.tableLoading = !1, l = 0;
                case 48:
                  if (!(l < o.data.list.length)) {
                    t.next = 57;
                    break;
                  }
                  if (u = o.data.list[l], !u.admin_unread || 4 === u.status) {
                    t.next = 54;
                    break;
                  }
                  return e.haveNew = !0, e.playMusic(), t.abrupt("return");
                case 54:
                  l++, t.next = 48;
                  break;
                case 57:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        playMusic: function () {
          var e = document.querySelector("#audio"),
            t = 1;
          e.addEventListener("ended", function () {
            this.musicTimer = setTimeout(function () {
              if (t < 2) {
                try {
                  e.play();
                } catch (a) {}
                t++;
              }
            }, 0);
          }, !1);
          try {
            e.play();
          } catch (a) {}
        },
        getUserData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(c["k"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.customerOptions = r.data;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getDepartmentData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(c["l"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.deptOptions = r.data;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        handleSizeChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.search.page = 1, t.getData();
                case 2:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleCurrentChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.getData();
                case 1:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        searchHandleClick: function () {
          this.adPageFlag = !1, this.OriginalSearch = !0, this.activeName = "", this.search.page = 1, this.getData();
        },
        resetHandleClick: function () {
          this.activeName = "", this.search.username = void 0, this.$refs.elForm.resetFields();
        },
        autoRefreshHandleClick: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(c["r"])({
                    ticket_refresh: e.autoRefreshTime
                  });
                case 2:
                  a = t.sent, r = a.data, 200 === r.status ? (e.$message.success(e.$lang.set_succeed), localStorage.setItem("userTastes", r.data.ticket_refresh), e.userTastes()) : e.$message.warning(r.msg);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        showAllHandleClick: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.search.status = 0, e.btnLoading = !0, t.next = 4, e.getData();
                case 4:
                  e.btnLoading = !1, e.$message.success(e.$lang.request_succeed);
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        newTicketHandleClick: function () {
          this.$router.push("/add-support-ticket");
        },
        handleSelectionChange: function (e) {
          var t = this;
          this.selectedTableData = e, (this.selectedTableData || []).forEach(function (e) {
            t.selectedTableDataIds.push(e.id);
          });
        },
        mergeTicketHandleClick: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (0 !== e.selectedTableData.length) {
                    t.next = 4;
                    break;
                  }
                  e.$message.warning(e.$lang.select_operate_data), t.next = 11;
                  break;
                case 4:
                  return e.mergeLoading = !0, t.next = 7, Object(c["p"])({
                    id: e.selectedTableDataIds
                  });
                case 7:
                  a = t.sent, r = a.data, 200 === r.status ? e.getData() : e.$message.warning(r.msg), e.mergeLoading = !1;
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        closeTicketHandleClick: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (0 !== e.selectedTableData.length) {
                    t.next = 4;
                    break;
                  }
                  e.$message.warning(e.$lang.select_operate_data), t.next = 11;
                  break;
                case 4:
                  return e.closeLoading = !0, t.next = 7, Object(c["c"])({
                    id: e.selectedTableDataIds
                  });
                case 7:
                  a = t.sent, r = a.data, 200 === r.status ? e.getData() : e.$message.warning(r.msg), e.closeLoading = !1;
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        deleteTicketHandleClick: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  0 === e.selectedTableData.length ? e.$message.warning(e.$lang.select_operate_data) : e.$confirm(e.$lang.will_delete_data, e.$lang.hint, {
                    confirmButtonText: e.$lang.confirm,
                    cancelButtonText: e.$lang.cancel,
                    type: "warning"
                  }).then(Object(i["a"])(regeneratorRuntime.mark(function t() {
                    var a, r;
                    return regeneratorRuntime.wrap(function (t) {
                      while (1) switch (t.prev = t.next) {
                        case 0:
                          return e.deleteLoading = !0, t.next = 3, Object(c["f"])({
                            id: e.selectedTableDataIds
                          });
                        case 3:
                          a = t.sent, r = a.data, 200 === r.status ? e.getData() : e.$message.warning(r.msg), e.deleteLoading = !1;
                        case 7:
                        case "end":
                          return t.stop();
                      }
                    }, t);
                  }))).catch(function () {});
                case 1:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        toDetail: function (e, t) {
          this.$router.push({
            path: "/support-ticket-detail",
            query: {
              id: e,
              tid: t
            }
          });
        }
      },
      beforeDestroy: function () {
        this.$store.commit("searchQuery", {}), this.$store.commit("setAdFlag", !1), clearInterval(this.timer), clearInterval(this.musicTimer);
      },
      watch: {
        vuexData: function (e) {
          this.adPageFlag = !0, this.ticketTableData = e.data, this.statusOptions = e.ticket_status, this.statusOptions.unshift({
            color: "#000000",
            id: 0,
            title: this.$lang.free_position
          }), this.vuexTotal = e.sum, this.OriginalSearch = !1, this.$store.commit("setAdFlag", !1), this.first = !1;
        }
      },
      computed: {
        vuexData: function () {
          return this.$store.state.searchObj;
        }
      },
      mounted: function () {}
    },
    p = d,
    h = (a("9d7ee"), a("2877")),
    m = Object(h["a"])(p, r, n, !1, null, "754dded1", null);
  t["default"] = m.exports;
}
</script>

<style scoped data-scope="data-v-754dded1">
.search_warpper {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: end;
  -ms-flex-pack: end;
  justify-content: flex-end;
}
.newIcon {
  height: 100%;
  margin-left: 8px;
}
.newIcon .iconfont {
  color: #e84c1b;
  vertical-align: bottom;
  font-size: 25px;
}
.workOrder {
  position: relative;
}
.autorefresh {
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  position: absolute;
  right: 0;
  z-index: 1;
}
@media screen and (max-width:900px) {
  .autorefresh {
    position: static;
    margin-bottom: 10px;
  }
}
</style>
