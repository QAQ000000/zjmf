<template>
<div>
  <el-form ref="searchFrom" inline="" label-width="auto" :model="search" size="small">
    <el-form-item :label="$lang.time" prop="search_time">
      <el-date-picker :style='{   width: "160px" }' value-format="timestamp" type="date" :placeholder="$lang.option_date" clearable="" v-model="search.search_time"></el-date-picker>
    </el-form-item>
    <el-form-item :label="$lang.cellphone" prop="phone">
      <el-input :style='{   width: "160px" }' clearable="" autocomplete="off" @keyup.enter.native="getData" v-model="search.phone"></el-input>
    </el-form-item>
    <el-form-item>
      <el-button size="mini" type="primary" :loading="btnLoading" @click='getData("loading")'>{{ $lang.search }}</el-button>
      <el-button size="mini" @click="resetForm">{{ $lang.reset }}</el-button>
    </el-form-item>
  </el-form>
  <el-row>
    <el-col :span="24">
      <el-table class="mt-10" border="" stripe="" :data="tableData" :height="$height - 370" @sort-change="sortChange">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" sortable="" width="80" align="center"></el-table-column>
        <el-table-column :label="$lang.time" sortable="" width="135" align="center">
          <template slot-scope="t">&#32;{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
        </el-table-column>
        <el-table-column prop="new_desc" :label="$lang.message_content">
          <template slot-scope="{ row: r }">
            <span style="white-space: pre-wrap">{{ r.content }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="username" :label="$lang.user_name" sortable="" width="120"></el-table-column>
        <el-table-column prop="phone" :label="$lang.cellphone" sortable="" width="130"></el-table-column>
        <el-table-column prop="status" :label="$lang.is_success" sortable="" width="110" align="center">
          <template slot-scope="t">
            <i v-if="1 === t.row.status" class="el-icon-circle-check yes-icon"></i>
            <i v-if="0 === t.row.status" class="el-icon-circle-close no-icon"></i>
          </template>
        </el-table-column>
        <el-table-column prop="fail_reason" :label="$lang.fail_reason" sortable="" width="200"></el-table-column>
        <el-table-column prop="ip" label="IP" sortable="" width="120"></el-table-column>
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
// Baseline module a951 in js/CustomerNoticelog~31ecd969.f5cf6df3.js:1:12658
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("4de4"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    o = a("90ba"),
    l = {
      data: function () {
        return {
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 992 ? "120px" : "50px",
          uid: Number(this.$route.query.id),
          total: 0,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            orderby: "id",
            sorting: "desc",
            search_time: void 0,
            phone: void 0,
            username: void 0,
            type: void 0,
            uid: Number(this.$route.query.id)
          },
          userArray: [],
          tableData: [],
          btnLoading: !1
        };
      },
      methods: {
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        handleCurrentChange: function (e) {
          this.getData();
        },
        getData: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var r, n, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.$urlUpdate(t.search, location.href, t.$route.query), t.tableLoading = !0, "loading" === e && (t.btnLoading = !0), t.search.search_time = t.search.search_time ? t.search.search_time : void 0, a.next = 6, Object(o["j"])(t.search);
                case 6:
                  r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : (s = n.user_list.filter(function (e) {
                    return e.id === t.uid;
                  }), t.search.username = s.length ? s[0].username : "", t.userArray = n.user_list, t.tableData = n.data, t.total = n.count), t.search.search_time = t.search.search_time ? t.search.search_time : void 0, t.btnLoading = !1, t.tableLoading = !1;
                case 12:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        resetForm: function () {
          this.$refs.searchFrom.resetFields(), this.search.search_time = void 0, this.search.page = 1, this.getData();
        },
        sortChange: function (e, t, a) {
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
    i = l,
    c = a("2877"),
    u = Object(c["a"])(i, r, n, !1, null, "2fdf4dd8", null);
  t["default"] = u.exports;
}
</script>
