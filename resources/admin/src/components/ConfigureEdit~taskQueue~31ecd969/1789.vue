<template>
<div>
  <h5 class="mt-0">{{ $lang.you_can_view_all_the_automatic_task_actions_and_sources_here }}</h5>
  <div class="mb-20 customerlist_header">
    <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.please_select_a_condition" @change="clearSearch" v-model="searchSelect">
      <el-option v-for="(e, t) in searchOptions" :key="t" :label="e.label" :value="e.value"></el-option>
    </el-select>
    <el-select v-if='"" != StatusOptions.length &amp;&amp; searchSelect' :style='{   width: "200px" }' size="small" clearable="" :placeholder="$lang.please_choose" v-model="searchStr">
      <el-option v-for="e in StatusOptions" :key="e.value" :label="e.label" :value="e.value"></el-option>
    </el-select>
    <el-input v-if='"" == StatusOptions.length &amp;&amp; searchSelect' :style='{   width: "150px" }' size="small" :placeholder="$lang.please_enter_a_user_name" name="" clearable="" v-model="searchStr"></el-input>
    <el-input :style='{   width: "150px" }' size="small" :placeholder="$lang.input_key_words" clearable="" v-model="searchInput"></el-input>
    <el-button size="small" type="primary" icon="el-icon-search" :loading="btnLoading" @click="searchClick">{{ $lang.search }}</el-button>
  </div>
  <el-table :data="tableList" border="">
    <div slot="empty">
      <span v-if="!tableList.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableList.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="user" :label="$lang.client" width="180">
      <template slot-scope="t">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: t.row.user_id   } }'>
          <el-link @click="goToView(t.row.user_id)">{{ t.row.user }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="domain" :label="$lang.product">
      <template slot-scope="{ row: r }">
        <router-link :to='{   name: "productInnerpage",   query: {     id: r.user_id,     hid: r.host_id   } }'>
          <el-link @click="goToProduct(r.user_id, r.host_id)">{{ r.name }}{{ r.dedicatedip ? "(" + r.dedicatedip + ")" : "" }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="active_type" :label="$lang.motion" width="70"></el-table-column>
    <el-table-column prop="description" :label="$lang.describe"></el-table-column>
    <el-table-column prop="from_type" :label="$lang.source" width="70"></el-table-column>
    <el-table-column prop="credit" :label="$lang.state" width="60">
      <template slot-scope="{ row: r }">
        <span v-if="!r.loading" class="Dot" :style='0 == r.status ? "background: #FD365B;" : "background: #15C6B2;"'></span>
        <span>{{ r.loading || 1 !== r.status ? r.loading || 0 !== r.status ? "" : $lang.fail : $lang.succeed }}</span>
        <i v-if="r.loading" class="el-icon-loading"></i>
      </template>
    </el-table-column>
    <el-table-column prop="last_execute_time" :label="$lang.last_operating_time" width="120"></el-table-column>
    <el-table-column prop="credit" :label="$lang.operation" width="120" center="">
      <template slot-scope="t">
        <el-button v-if="0 === t.row.status" type="primary" size="mini" @click="handleClick(t.row)">{{ $lang.tautology }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 1789 in js/ConfigureEdit~taskQueue~31ecd969.38a02e6f.js:1:1708
export default function (e, t, a) {
  "use strict";

  var r,
    n = __adminRender0,
    s = __adminStaticRenderFns0,
    i = (a("d81d"), a("a9e3"), a("b64b"), a("ac1f"), a("841c"), a("1276"), a("ade3")),
    o = (a("96cf"), a("1da1")),
    l = a("4e25"),
    c = {
      data: function () {
        return {
          searchOptions: [{
            label: this.$lang.client,
            value: "user"
          }, {
            label: this.$lang.motion,
            value: "active_type"
          }, {
            label: this.$lang.state,
            value: "status"
          }],
          StatusOptions: [],
          searchInput: "",
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50
          },
          total: 0,
          searchSelect: "",
          searchStr: "",
          btnLoading: !1,
          tableList: [],
          tableLoading: !1,
          id: this.$route.query.id
        };
      },
      mounted: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        e && (this.searchSelect = JSON.parse(e).searchSelect, this.searchStr = JSON.parse(e).searchStr, this.searchInput = JSON.parse(e).searchInput), this.getData();
      },
      methods: (r = {
        goToProduct: function (e, t) {
          this.$router.push({
            name: "productInnerpage",
            query: {
              id: e,
              hid: t
            }
          });
        }
      }, Object(i["a"])(r, "goToProduct", function (e, t) {
        this.$router.push({
          name: "productInnerpage",
          query: {
            id: e,
            hid: t
          }
        });
      }), Object(i["a"])(r, "goToView", function (e) {
        this.$router.push({
          path: "/customer-view/abstract",
          query: {
            id: e
          }
        });
      }), Object(i["a"])(r, "clearSearch", function () {
        var e = [{
            label: this.$lang.opening,
            value: 1
          }, {
            label: this.$lang.pause,
            value: 2
          }, {
            label: this.$lang.remove_suspended,
            value: 3
          }, {
            label: this.$lang.delete,
            value: 4
          }, {
            label: this.$lang.renew,
            value: 5
          }, {
            label: this.$lang.demotioneing_run,
            value: 6
          }, {
            label: this.$lang.dcim_traffic_to_reset,
            value: 7
          }, {
            label: this.$lang.rubiks_cube_cloud_traffic_to_reset,
            value: 8
          }],
          t = [{
            label: this.$lang.succeed,
            value: 1
          }, {
            label: this.$lang.fail,
            value: 0
          }],
          a = [{
            label: this.$lang.timed_task,
            value: 100
          }, {
            label: this.$lang.manual_tasks,
            value: 200
          }, {
            label: this.$lang.order_form,
            value: 300
          }, {
            label: this.$lang.docking_upstream,
            value: 400
          }, {
            label: this.$lang.a_downstream,
            value: 500
          }];
        this.searchStr = "", "active_type" == this.searchSelect ? this.StatusOptions = e : "from_type" == this.searchSelect ? this.StatusOptions = a : "status" == this.searchSelect ? this.StatusOptions = t : this.StatusOptions = [];
      }), Object(i["a"])(r, "searchClick", function () {
        this.search.page = 1, this.getData();
      }), Object(i["a"])(r, "handleClick", function (e) {
        var t = this;
        return Object(o["a"])(regeneratorRuntime.mark(function a() {
          var r;
          return regeneratorRuntime.wrap(function (a) {
            while (1) switch (a.prev = a.next) {
              case 0:
                return e.loading = !0, a.next = 3, Object(l["t"])({
                  rm_id: e.id
                });
              case 3:
                r = a.sent, 200 == r.data.status ? (t.$message({
                  message: r.data.msg,
                  type: "success"
                }), e.loading = !1, e.status = 1) : (e.loading = !1, t.$message.error(r.data.msg));
              case 5:
              case "end":
                return a.stop();
            }
          }, a);
        }))();
      }), Object(i["a"])(r, "handleSizeChange", function () {
        this.search.page = 1, this.getData();
      }), Object(i["a"])(r, "getData", function () {
        var e = this;
        return Object(o["a"])(regeneratorRuntime.mark(function t() {
          var a, r, n;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.$urlUpdate({
                  searchSelect: e.searchSelect,
                  searchStr: e.searchStr,
                  searchInput: e.searchInput
                }, location.href, e.$route.query), e.tableLoading = !0, a = {}, "" != e.searchSelect && (a = "active_type" == e.searchSelect ? {
                  active_type: e.searchStr
                } : "from_type" == e.searchSelect ? {
                  from_type: e.searchStr
                } : "status" == e.searchSelect ? {
                  status: e.searchStr
                } : "user" == e.searchSelect ? {
                  user: e.searchStr
                } : {
                  description: e.searchStr
                }), r = {
                  page: e.search.page,
                  limit: e.search.limit,
                  keywords: e.searchInput,
                  "query[from_type]": 400
                }, e.id && (r.supplier_id = e.id), t.next = 8, Object(l["u"])(r, Object.keys(a)[0], a[Object.keys(a)[0]]);
              case 8:
                n = t.sent, e.tableLoading = !1, 200 == n.data.status ? (e.total = n.data.data.count, e.tableList = n.data.data.list.map(function (t) {
                  return t.from_type = e.formType(t.from_type), t.active_type = e.activeType(t.active_type), t.loading = !1, t;
                })) : e.$message.error(n.data.msg);
              case 11:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      }), Object(i["a"])(r, "formType", function (e) {
        var t = "";
        return t = 100 == e ? this.$lang.timed_task : 200 == e ? this.$lang.manual_tasks : 400 == e ? this.$lang.docking_upstream : 300 == e ? this.$lang.order_form : this.$lang.a_downstream, t;
      }), Object(i["a"])(r, "activeType", function (e) {
        var t = "";
        return 1 == e ? t = this.$lang.opening : 2 == e ? t = this.$lang.pause : 3 == e ? t = this.$lang.remove_suspended : 4 == e ? t = this.$lang.delete : 5 == e ? t = this.$lang.renew : 6 == e ? t = this.$lang.demotioneing_run : 7 == e ? t = this.$lang.dcim_traffic_to_reset : 8 == e && (t = this.$lang.rubiks_cube_cloud_traffic_to_reset), t;
      }), r)
    },
    u = c,
    d = (a("f19e"), a("2877")),
    h = Object(d["a"])(u, n, s, !1, null, "475eb812", null);
  t["a"] = h.exports;
}
</script>
