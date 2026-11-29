<template>
<div>
  <div class="selectDiv">
    <el-form ref="searchFrom" :inline="true" label-width="auto" :model="search" size="small">
      <el-row :gutter="15">
        <el-form-item :label="$lang.time" prop="search_time">
          <el-date-picker :style='{   width: "160px" }' value-format="timestamp" type="date" :placeholder="$lang.option_date" clearable="" v-model="search.search_time"></el-date-picker>
        </el-form-item>
        <el-form-item :label="$lang.user_name" prop="search_name">
          <el-select v-if='"web" === apiType' :style='{   width: "160px" }' :placeholder="$lang.please_choose" clearable="" filterable="" v-model="search.search_name">
            <el-option v-for="(e, t) in userArray" :key="t" :label="e" :value="e"></el-option>
          </el-select>
          <el-select v-if='"api" === apiType' :style='{   width: "160px" }' :placeholder="$lang.please_choose" clearable="" filterable="" v-model="search.search_name">
            <el-option v-for="(e, t) in userArray" :key="t" :label="e.username" :value="e.uid"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.describe" prop="search_desc">
          <el-input :style='{   width: "160px" }' clearable="" autocomplete="off" @keyup.enter.native="getData" v-model="search.search_desc"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.ip_address" prop="search_ip">
          <el-input :style='{   width: "160px" }' clearable="" autocomplete="off" @keyup.enter.native="getData" v-model="search.search_ip"></el-input>
        </el-form-item>
        <el-form-item>
          <el-button size="mini" type="primary" :loading="btnLoading" @click='getData("loading")'>{{ $lang.search }}</el-button>
          <el-button size="mini" @click="resetForm">{{ $lang.empty }}</el-button>
        </el-form-item>
      </el-row>
    </el-form>
    <div>
      <span class="fz-12" style="margin-right: 12px">{{ $lang.source }}</span>
      <el-select :placeholder="$lang.please_choose" size="small" @change="changeApiType" v-model="apiType">
        <el-option label="WEB" value="web"></el-option>
        <el-option label="API" value="api"></el-option>
      </el-select>
    </div>
  </div>
  <el-row>
    <el-col :span="24">
      <el-table class="mt-10" stripe="" :data="tableData" border="" @sort-change="sortChange">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" sortable="" width="80" align="center"></el-table-column>
        <el-table-column :label="$lang.time" sortable="" width="135" align="center">
          <template slot-scope="t">&#32;{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
        </el-table-column>
        <el-table-column prop="new_desc" :label="$lang.describe">
          <template slot-scope="{ row: a }">
            <log-description :parts="a.description_parts" :text="a.new_desc || a.description"></log-description>
          </template>
        </el-table-column>
        <el-table-column prop="user" :label="$lang.source" width="100">
          <template>&#32;{{ "api" === apiType ? "API" : "WEB" }}&#32;</template>
        </el-table-column>
        <el-table-column prop="user" :label="$lang.user_name" width="120">
          <template slot-scope="{ row: r }">&#32;{{ r.user || r.username }}&#32;</template>
        </el-table-column>
        <el-table-column :label="$lang.ip_address" prop="ipaddr" width="120">
          <template slot-scope="{ row: r }">&#32;{{ r.ipaddr || r.ip }}&#32;</template>
        </el-table-column>
      </el-table>
    </el-col>
  </el-row>
  <el-row class="mt-10">
    <el-col :span="24">
      <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
    </el-col>
  </el-row>
</div>
</template>

<script>
// Baseline module 6001 in js/SystemLog~31ecd969.77fd71ec.js:1:187
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    c = (r("a9e3"), r("ac1f"), r("841c"), r("1276"), r("96cf"), r("1da1")),
    s = r("90ba"),
    i = r("f6b0"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.system_log
      },
      data: function () {
        return {
          tableLoading: !1,
          total: 0,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            search_time: void 0,
            search_name: void 0,
            search_desc: void 0,
            search_ip: void 0,
            orderby: "id",
            sorting: "desc"
          },
          userArray: [],
          tableData: [],
          btnLoading: !1,
          apiType: "web"
        };
      },
      methods: {
        changeApiType: function () {
          this.search = {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            search_time: void 0,
            search_name: void 0,
            search_desc: void 0,
            search_ip: void 0,
            orderby: "id",
            sorting: "desc"
          }, this.getData();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        handleCurrentChange: function (e) {
          this.getData();
        },
        getData: function (e) {
          var t = this;
          return Object(c["a"])(regeneratorRuntime.mark(function r() {
            var a, n, c, o;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  if ("loading" === e && (t.btnLoading = !0), t.tableLoading = !0, t.search.search_time = t.search.search_time ? t.search.search_time : void 0, t.$urlUpdate(t.search, location.href, t.$route.query), "api" !== t.apiType) {
                    r.next = 17;
                    break;
                  }
                  return t.search.order = t.search.orderby, t.search.sort = t.search.sorting, t.search.uid = t.search.search_name, delete t.search.orderby, delete t.search.sorting, r.next = 12, Object(i["d"])(t.search);
                case 12:
                  a = r.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.userArray = n.data.user_list, t.tableData = n.data.logs, t.total = n.data.count), r.next = 22;
                  break;
                case 17:
                  return r.next = 19, Object(s["k"])(t.search);
                case 19:
                  c = r.sent, o = c.data, 200 !== o.status ? t.$message.error(o.msg) : (t.userArray = o.data.user_list, t.tableData = o.data.log_list, t.total = o.data.count);
                case 22:
                  t.search.search_time = t.search.search_time ? t.search.search_time : void 0, t.btnLoading = !1, t.tableLoading = !1;
                case 25:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        resetForm: function () {
          this.search.search_time = "", this.search.search_name = "", this.search.search_desc = "", this.search.search_ip = "";
        },
        sortChange: function (e, t, r) {
          this.search.orderby = e.prop, "ascending" === e.order ? this.search.sorting = "asc" : this.search.sorting = "desc", this.getData();
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getData();
      },
      mounted: function () {}
    },
    u = o,
    l = (r("d1ec"), r("2877")),
    d = Object(l["a"])(u, a, n, !1, null, "174825b5", null);
  t["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-174825b5">
@media screen and (max-width:600px) {
  .el-link.el-link--primary {
    margin-bottom: 45px;
  }
  .tac {
    text-align: right;
  }
}
.selectDiv {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
@media screen and (max-width:768px) {
  .selectDiv {
    display: block;
  }
}
</style>
