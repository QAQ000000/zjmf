<template>
<div>
  <div class="selectDiv">
    <el-form ref="searchFrom" inline="" label-width="auto" :model="search" size="small">
      <el-form-item :label="$lang.time" prop="search_time">
        <el-date-picker :style='{   width: "160px" }' value-format="timestamp" type="date" :placeholder="$lang.option_date" clearable="" v-model="search.search_time"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.describe" prop="search_desc">
        <el-input :style='{   width: "160px" }' clearable="" autocomplete="off" @keyup.enter.native="getData" v-model="search.search_desc"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.ip_address" prop="search_ip">
        <el-input :style='{   width: "160px" }' clearable="" autocomplete="off" @keyup.enter.native="getData" v-model="search.search_ip"></el-input>
      </el-form-item>
      <el-form-item>
        <el-button size="mini" type="primary" :loading="btnLoading" @click='getData("loading")'>{{ $lang.search }}</el-button>
        <el-button size="mini" @click="resetForm">{{ $lang.reset }}</el-button>
      </el-form-item>
    </el-form>
    <div>
      <span class="fz-12" style="margin-right: 12px">{{ $lang.source }}</span>
      <el-select :style='{   width: "160px" }' :placeholder="$lang.please_choose" size="small" @change="changeApiType" v-model="apiType">
        <el-option label="WEB" value="web"></el-option>
        <el-option label="API" value="api"></el-option>
      </el-select>
    </div>
  </div>
  <el-row>
    <el-col :span="24">
      <el-table class="mt-10" border="" stripe="" :data="tableData" @sort-change="sortChange">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" sortable="" width="100" align="center"></el-table-column>
        <el-table-column prop="create_time" :label="$lang.time" sortable="" width="200">
          <template slot-scope="{ row: r }">&#32;{{ 0 === r.create_time ? "-" : $moment(1e3 * r.create_time).format("YYYY-MM-DD HH:mm") }}&#32;</template>
        </el-table-column>
        <el-table-column prop="description" :label="$lang.describe" min-width="200px">
          <template slot-scope="{ row: a }">
            <log-description :parts="a.description_parts" :text="a.description"></log-description>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.source" width="100">
          <template>&#32;{{ "api" === apiType ? "API" : "WEB" }}&#32;</template>
        </el-table-column>
        <el-table-column prop="user" :label="$lang.user_name" sortable="" width="150">
          <template slot-scope="{ row: r }">&#32;{{ r.user || r.username }}&#32;</template>
        </el-table-column>
        <el-table-column :label="$lang.ip_address" prop="ipaddr" sortable="" width="120">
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
// Baseline module b8ce in js/CustomerLog~31ecd969.c8516017.js:1:700
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    c = (r("a9e3"), r("ac1f"), r("841c"), r("1276"), r("96cf"), r("1da1")),
    i = r("f6b0"),
    s = {
      data: function () {
        return {
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 992 ? "120px" : "60px",
          total: 0,
          search: {
            uid: this.$route.query.id,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            search_time: void 0,
            search_desc: void 0,
            search_ip: void 0,
            orderby: "id",
            sorting: "desc",
            type: void 0
          },
          tableData: [],
          btnLoading: !1,
          apiType: "web"
        };
      },
      methods: {
        changeApiType: function () {
          this.search.page = 1, this.getData();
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
            var a, n, c, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  if (t.$urlUpdate(t.search, location.href, t.$route.query), "loading" === e && (t.btnLoading = !0), t.tableLoading = !0, t.search.search_time = t.search.search_time ? t.search.search_time : void 0, "api" !== t.apiType) {
                    r.next = 16;
                    break;
                  }
                  return t.search.order = t.search.orderby, t.search.sort = t.search.sorting, delete t.search.orderby, delete t.search.sorting, r.next = 11, Object(i["d"])(t.search);
                case 11:
                  a = r.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.tableData = n.data.logs, t.total = n.data.count), r.next = 21;
                  break;
                case 16:
                  return r.next = 18, Object(i["f"])(t.search);
                case 18:
                  c = r.sent, s = c.data, 200 !== s.status ? t.$message.error(s.msg) : (t.tableData = s.data.log_list, t.total = s.data.count);
                case 21:
                  t.search.search_time = t.search.search_time ? t.search.search_time : void 0, t.btnLoading = !1, t.tableLoading = !1;
                case 24:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        resetForm: function () {
          this.$refs.searchFrom.resetFields(), this.search.search_time = void 0, this.search.page = 1, this.getData();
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
    o = s,
    u = (r("14da"), r("2877")),
    l = Object(u["a"])(o, a, n, !1, null, "ef9c45f2", null);
  t["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-ef9c45f2">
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
