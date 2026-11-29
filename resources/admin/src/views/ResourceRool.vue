<template>
<div>
  <el-tabs class="custom-tabs" v-model="activeName">
    <el-tab-pane :label="$lang.resource_user" name="resource">
      <tableResource></tableResource>
    </el-tab-pane>
    <el-tab-pane lazy="" :label="$lang.agent" name="second">
      <tableAgent></tableAgent>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<legacy-template index="1">
<div>
  <template>
    <el-select class="mr-10" :style='{   width: "160px" }' size="small" :placeholder="$lang.please_select_query_criteria" clearable="" v-model="searchType">
      <el-option v-for="(e, t) in searchOptions" :key="t" :label="e.label" :value="e.value"></el-option>
    </el-select>
    <el-select v-if='"status" === searchType' class="mr-10" :style='{   width: "160px" }' size="small" multiple="" collapse-tags="" :placeholder="$lang.select_state" v-model="search.resource_party_status">
      <el-option v-for="(e, t) in statusOptions" :key="t" :label="e.label" :value="e.value"></el-option>
    </el-select>
    <el-input v-else class="mr-10" :style='{   width: "160px" }' size="small" :placeholder="$lang.please_enter" v-model="search.keywords"></el-input>
    <el-button size="small" type="primary" :loading="searchLoading" @click="btnSearch">{{ $lang.search }}</el-button>
    <el-button size="small" :loading="resetLoading" @click="resetSearch">{{ $lang.reset }}</el-button>
  </template>
  <el-table class="mt-10" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="" width="70" align="center"></el-table-column>
    <el-table-column prop="username" :label="$lang.client" sortable="">
      <template slot-scope="{ row: n }">
        <el-link @click="goUser(n.uid)">{{ n.username }}</el-link>
      </template>
    </el-table-column>
    <el-table-column prop="name" :label="$lang.name" sortable=""></el-table-column>
    <el-table-column prop="company" :label="$lang.company_introduction" sortable="">
      <template slot-scope="{ row: n }">
        <el-popover placement="top" width="200" trigger="hover" :content="n.desc">
          <span slot="reference">{{ n.company }}</span>
        </el-popover>
      </template>
    </el-table-column>
    <el-table-column prop="brand" :label="$lang.brand" sortable=""></el-table-column>
    <el-table-column prop="website" :label="$lang.website" sortable="">
      <template slot-scope="{ row: n }">
        <el-link @click="openUrl(n.website)">{{ n.website }}</el-link>
      </template>
    </el-table-column>
    <el-table-column prop="phone" :label="$lang.phone_qq" sortable="" width="120">
      <template slot-scope="{ row: n }">
        <div>{{ n.phone }}</div>
        <div class="second-row">{{ n.qq }}</div>
      </template>
    </el-table-column>
    <el-table-column prop="scope" :label="$lang.main_products_and_advantages" sortable="">
      <template slot-scope="{ row: n }">
        <span v-if="n.scope.length &gt;= 20">
          <el-popover placement="top-start" width="200" trigger="hover" :content="n.scope">
            <span slot="reference">{{ n.scope.substring(0, 20) }}...</span>
          </el-popover>
        </span>
        <span v-else>
          <span>{{ n.scope }}...</span>
        </span>
      </template>
    </el-table-column>
    <el-table-column prop="create_time" :label="$lang.apply_time" sortable="" width="135" align="center">
      <template slot-scope="{ row: a }">&#32;{{ $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm") }}&#32;</template>
    </el-table-column>
    <el-table-column prop="status_zh" :label="$lang.state" sortable="" width="80" align="center"></el-table-column>
    <el-table-column :label="$lang.operation" width="135">
      <template slot-scope="{ row: n }">
        <template v-if='"Pending" === n.status'>
          <el-button class="span-success" type="text" size="small" icon="el-icon-circle-check" @click='auditResource(n.id, "Active")'>{{ $lang.pass }}</el-button>
          <el-button class="span-danger" type="text" size="small" icon="el-icon-circle-close" @click='auditResource(n.id, "Cancelled")'>{{ $lang.reject }}</el-button>
        </template>
        <el-button v-if='"Active" === n.status' class="span-danger" type="text" size="small" icon="el-icon-circle-close" @click='auditResource(n.id, "Suspended")'>{{ $lang.disable }}</el-button>
        <el-button v-if='"Suspended" === n.status' class="span-success" type="text" size="small" icon="el-icon-circle-check" @click='auditResource(n.id, "Active")'>{{ $lang.start_using }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</legacy-template>

<legacy-template index="2">
<div>
  <template>
    <el-select class="mr-10" :style='{   width: "160px" }' size="small" :placeholder="$lang.please_select_query_criteria" clearable="" v-model="searchType">
      <el-option v-for="(e, t) in searchOptions" :key="t" :label="e.label" :value="e.value"></el-option>
    </el-select>
    <el-select v-if='"status" === searchType' class="mr-10" :style='{   width: "160px" }' size="small" multiple="" collapse-tags="" :placeholder="$lang.select_state" v-model="search.agent_status">
      <el-option v-for="(e, t) in statusOptions" :key="t" :label="e.label" :value="e.value"></el-option>
    </el-select>
    <el-input v-else class="mr-10" :style='{   width: "160px" }' size="small" :placeholder="$lang.please_enter" v-model="search.keywords"></el-input>
    <el-button size="small" type="primary" :loading="searchLoading" @click="btnSearch">{{ $lang.search }}</el-button>
    <el-button size="small" :loading="resetLoading" @click="resetSearch">{{ $lang.reset }}</el-button>
  </template>
  <el-table class="mt-10" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="" width="70" align="center"></el-table-column>
    <el-table-column prop="username" :label="$lang.client" sortable="">
      <template slot-scope="{ row: n }">
        <el-link @click="goUser(n.uid)">{{ n.username }}</el-link>
      </template>
    </el-table-column>
    <el-table-column prop="name" :label="$lang.name" sortable=""></el-table-column>
    <el-table-column prop="company" :label="$lang.company_introduction" sortable="">
      <template slot-scope="{ row: n }">
        <el-popover placement="top" width="200" trigger="hover" :content="n.desc">
          <span slot="reference">{{ n.company }}</span>
        </el-popover>
      </template>
    </el-table-column>
    <el-table-column prop="brand" :label="$lang.brand" sortable=""></el-table-column>
    <el-table-column prop="website" :label="$lang.website" sortable="">
      <template slot-scope="{ row: n }">
        <el-link @click="openUrl(n.website)">{{ n.website }}</el-link>
      </template>
    </el-table-column>
    <el-table-column prop="phone" :label="$lang.phone_qq" sortable="" width="120">
      <template slot-scope="{ row: n }">
        <div>{{ n.phone }}</div>
        <div class="second-row">{{ n.qq }}</div>
      </template>
    </el-table-column>
    <el-table-column prop="demand_products" :label="$lang.main_demand_products" sortable="">
      <template slot-scope="{ row: n }">
        <span v-if="n.demand_products.length &gt;= 20">
          <el-popover placement="top-start" width="200" trigger="hover" :content="n.demand_products">
            <span slot="reference">{{ n.demand_products.substring(0, 20) }}...</span>
          </el-popover>
        </span>
        <span v-else>
          <span>{{ n.demand_products }}...</span>
        </span>
      </template>
    </el-table-column>
    <el-table-column prop="achievement" :label="$lang.monthly_performance_capability" sortable="" width="120">
      <template slot-scope="{ row: n }">
        <span v-if="0 === n.achievement">1万以内</span>
        <span v-else-if="1 === n.achievement">1万 ~ 5万</span>
        <span v-else-if="2 === n.achievement">5万 ~ 20万</span>
        <span v-else-if="3 === n.achievement">20万以上</span>
        <span v-else>-</span>
      </template>
    </el-table-column>
    <el-table-column prop="create_time" :label="$lang.apply_time" sortable="" width="135" align="center">
      <template slot-scope="{ row: a }">&#32;{{ $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm") }}&#32;</template>
    </el-table-column>
    <el-table-column prop="status_zh" :label="$lang.state" sortable="" width="80" align="center"></el-table-column>
    <el-table-column :label="$lang.operation" width="135">
      <template slot-scope="{ row: n }">
        <template v-if='"Pending" === n.status'>
          <el-button class="span-success" type="text" size="small" icon="el-icon-circle-check" @click='auditAgent(n.id, "Active")'>{{ $lang.pass }}</el-button>
          <el-button class="span-danger" type="text" size="small" icon="el-icon-circle-close" @click='auditAgent(n.id, "Cancelled")'>{{ $lang.reject }}</el-button>
        </template>
        <el-button v-if='"Active" === n.status' class="span-danger" type="text" size="small" icon="el-icon-circle-close" @click='auditAgent(n.id, "Suspended")'>{{ $lang.disable }}</el-button>
        <el-button v-if='"Suspended" === n.status' class="span-success" type="text" size="small" icon="el-icon-circle-check" @click='auditAgent(n.id, "Active")'>{{ $lang.start_using }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</legacy-template>

<script>
// Baseline module 9aff in js/ResourceRool~31ecd969.2b01a3b4.js:1:24139
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    o = __adminRender1,
    s = __adminStaticRenderFns1,
    i = (a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    l = a("26476"),
    c = {
      data: function () {
        return {
          resetLoading: !1,
          searchLoading: !1,
          tableLoading: !1,
          tableData: [],
          search: {
            resource_party_status: ["Active", "Suspended", "Pending", "Cancelled"],
            keywords: "",
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc"
          },
          total: 0,
          searchType: "",
          searchOptions: [{
            label: this.$lang.state,
            value: "status"
          }, {
            label: this.$lang.keywords,
            value: "keywords"
          }],
          statusOptions: [{
            label: this.$lang.auditing,
            value: "Pending"
          }, {
            label: this.$lang.rejected,
            value: "Cancelled"
          }, {
            label: this.$lang.start_using,
            value: "Active"
          }, {
            label: this.$lang.disable,
            value: "Suspended"
          }]
        };
      },
      created: function () {
        this.getData();
      },
      mounted: function () {},
      methods: {
        resetSearch: function () {
          this.resetLoading = !0, Object.assign(this.search, this.$options.data().search), this.searchType = "status", this.getData();
        },
        btnSearch: function () {
          this.searchType ? (this.searchLoading = !0, this.getData()) : this.$message.error(this.$lang.please_improve_search_criteria);
        },
        recSearchType: function () {
          this.search.resource_party_status = this.$options.data().resource_party_status, this.getData();
        },
        goUser: function (e) {
          this.$router.push({
            name: "abstract",
            query: {
              id: e
            }
          });
        },
        openUrl: function (e) {
          open(e);
        },
        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(l["l"])(e.search);
                case 3:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    t.next = 11;
                    break;
                  }
                  return e.$message.error(n.msg), e.tableLoading = !1, e.searchLoading = !1, e.resetLoading = !1, t.abrupt("return");
                case 11:
                  e.tableLoading = !1, e.searchLoading = !1, e.resetLoading = !1, e.tableData = n.data.resource_party, e.total = n.data.count;
                case 16:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        auditResource: function (e, t) {
          var a = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  r = {
                    id: e,
                    status: t
                  }, "Cancelled" === t || "Suspended" === t ? a.$prompt("请输入".concat("Cancelled" === t ? "驳回" : "停用", "原因"), "提示", {
                    confirmButtonText: "确定",
                    cancelButtonText: "取消",
                    inputPattern: /^.*[^\s]+.*$/,
                    inputErrorMessage: "请填写驳回原因"
                  }).then(function (e) {
                    var n = e.value;
                    "Cancelled" === t ? r.cancelled_reason = n || "手工驳回" : "Suspended" === t && (r.suspended_reason = n || "手工驳回"), a.auditResourceSend(r);
                  }) : "Active" !== t && "Suspended" !== t || a.$confirm("将修改该用户的状态, 是否继续?", "提示", {
                    confirmButtonText: "确定",
                    cancelButtonText: "取消",
                    type: "warning"
                  }).then(function () {
                    a.auditResourceSend(r);
                  });
                case 2:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        auditResourceSend: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(l["b"])(e);
                case 2:
                  if (n = a.sent, r = n.data, 200 === r.status) {
                    a.next = 7;
                    break;
                  }
                  return t.$message.error(r.msg), a.abrupt("return");
                case 7:
                  t.$message.success(r.msg), t.getData();
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        sortChange: function (e, t, a) {
          this.search.orderby = e.prop, this.search.sort = "ascending" === e.order ? "asc" : "desc", this.getData();
        }
      },
      computed: {},
      watch: {}
    },
    u = c,
    p = a("2877"),
    f = Object(p["a"])(u, o, s, !1, null, "641d926e", null),
    d = f.exports,
    m = __adminRender2,
    _ = __adminStaticRenderFns2,
    g = {
      data: function () {
        return {
          resetLoading: !1,
          searchLoading: !1,
          tableLoading: !1,
          tableData: [],
          search: {
            agent_status: ["Active", "Suspended", "Pending", "Cancelled"],
            keywords: "",
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc"
          },
          total: 0,
          searchType: "",
          searchOptions: [{
            label: this.$lang.state,
            value: "status"
          }, {
            label: this.$lang.keyword,
            value: "keywords"
          }],
          statusOptions: [{
            label: this.$lang.auditing,
            value: "Pending"
          }, {
            label: this.$lang.rejected,
            value: "Cancelled"
          }, {
            label: this.$lang.start_using,
            value: "Active"
          }, {
            label: this.$lang.disable,
            value: "Suspended"
          }]
        };
      },
      created: function () {
        this.getData();
      },
      mounted: function () {},
      methods: {
        openUrl: function (e) {
          open(e);
        },
        goUser: function (e) {
          this.$router.push({
            name: "abstract",
            query: {
              id: e
            }
          });
        },
        btnSearch: function () {
          this.searchType ? (this.searchLoading = !0, this.getData()) : this.$message.error(this.$lang.please_improve_search_criteria);
        },
        resetSearch: function () {
          this.resetLoading = !0, Object.assign(this.search, this.$options.data().search), this.searchType = "status", this.getData();
        },
        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(l["d"])(e.search);
                case 3:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    t.next = 11;
                    break;
                  }
                  return e.$message.error(n.msg), e.tableLoading = !1, e.searchLoading = !1, e.resetLoading = !1, t.abrupt("return");
                case 11:
                  e.tableLoading = !1, e.searchLoading = !1, e.resetLoading = !1, e.tableData = n.data.agent, e.total = n.data.count;
                case 16:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        auditAgent: function (e, t) {
          var a = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  r = {
                    id: e,
                    status: t
                  }, "Cancelled" === t || "Suspended" === t ? a.$prompt("请输入".concat("Cancelled" === t ? "驳回" : "停用", "原因"), "提示", {
                    confirmButtonText: "确定",
                    cancelButtonText: "取消",
                    inputPattern: /^.*[^\s]+.*$/,
                    inputErrorMessage: "请填写驳回原因"
                  }).then(function (e) {
                    var n = e.value;
                    "Cancelled" === t ? r.cancelled_reason = n || "手工驳回" : "Suspended" === t && (r.suspended_reason = n || "手工驳回"), a.auditAgentSend(r);
                  }) : "Active" !== t && "Suspended" !== t || a.$confirm("将修改该用户的状态, 是否继续?", "提示", {
                    confirmButtonText: "确定",
                    cancelButtonText: "取消",
                    type: "warning"
                  }).then(function () {
                    a.auditAgentSend(r);
                  });
                case 2:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        auditAgentSend: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(l["a"])(e);
                case 2:
                  if (n = a.sent, r = n.data, 200 === r.status) {
                    a.next = 7;
                    break;
                  }
                  return t.$message.error(r.msg), a.abrupt("return");
                case 7:
                  t.$message.success(r.msg), t.getData();
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        sortChange: function (e, t, a) {
          this.search.orderby = e.prop, this.search.sort = "ascending" === e.order ? "asc" : "desc", this.getData();
        }
      },
      computed: {},
      watch: {}
    },
    b = g,
    v = Object(p["a"])(b, m, _, !1, null, "8d65f132", null),
    h = v.exports,
    w = {
      components: {
        tableResource: d,
        tableAgent: h
      },
      data: function () {
        return {
          activeName: "resource"
        };
      },
      created: function () {},
      mounted: function () {},
      methods: {},
      computed: {},
      watch: {}
    },
    y = w,
    x = Object(p["a"])(y, n, r, !1, null, "28acb4f9", null);
  t["default"] = x.exports;
}
</script>
