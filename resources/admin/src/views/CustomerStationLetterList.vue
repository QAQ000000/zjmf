<template>
<div class="box">
  <el-form ref="searchFrom" inline="" label-width="auto" :model="search" size="small">
    <el-form-item :label="$lang.time" prop="search_timeShow">
      <el-date-picker :style='{   width: "100%" }' type="datetimerange" :range-separator="$lang.go" value-format="timestamp" :placeholder="$lang.option_date" clearable="" v-model="search.search_timeShow"></el-date-picker>
    </el-form-item>
    <el-form-item :label="$lang.theme" prop="keywords">
      <el-input :style='{   width: "160px" }' clearable="" autocomplete="off" @keyup.enter.native="getSystemlog" v-model="search.keywords"></el-input>
    </el-form-item>
    <el-form-item>
      <el-button size="mini" type="primary" :loading="btnLoading" @click='getSystemlog("loading")'>{{ $lang.search }}</el-button>
    </el-form-item>
  </el-form>
  <el-row>
    <el-col :span="24">
      <el-table class="mt-10" border="" stripe="" :data="tableData" :height="$height - 370" @sort-change="sortChange">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column type="expand">
          <template slot-scope="{ row: n }">
            <div v-html="$safeHtml(n.content)"></div>
            <div v-if="n.attachment &amp;&amp; n.attachment.length" class="annex">
              <el-form ref="elForm" label-width="150px">
                <el-form-item :label="$lang.download_attachment" prop="selectOpeartion">
                  <el-row>
                    <el-col v-for="(t, n) in n.attachment" :key="n">
                      <el-link icon="el-icon-paperclip" :underline="false" @click="downloadAnnex(t)">{{ t.name }}&#32;</el-link>
                    </el-col>
                  </el-row>
                </el-form-item>
              </el-form>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="create_time" :label="$lang.send_time"></el-table-column>
        <el-table-column prop="title" :label="$lang.title"></el-table-column>
        <el-table-column prop="username" :label="$lang.user_name"></el-table-column>
        <el-table-column prop="read_time" :label="$lang.state">
          <template slot-scope="{ row: n }">
            <div>
              <span v-if="0 === n.read_time">{{ $lang.unread }}</span>
              <span v-else>{{ $lang.readed }}</span>
            </div>
          </template>
        </el-table-column>
      </el-table>
    </el-col>
  </el-row>
  <el-row class="mt-10">
    <el-col :span="24">
      <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="totalCount" @size-change="handleSizeChange" @current-change="getSystemlog" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
    </el-col>
  </el-row>
</div>
</template>

<script>
// Baseline module 8b1d in js/CustomerStationLetterList~31ecd969.f29310f4.js:1:739
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("4160"), a("a9e3"), a("ac1f"), a("841c"), a("159b"), a("96cf"), a("1da1")),
    o = a("f4bb"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.intra_station_log
      },
      data: function () {
        return {
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 992 ? "120px" : "50px",
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            search_timeShow: [],
            search_time: [],
            orderby: "id",
            sorting: "desc",
            uid: Number(this.$route.query.id),
            read_type: -1,
            keywords: ""
          },
          totalCount: 0,
          tableData: [],
          btnLoading: !1
        };
      },
      methods: {
        getSystemlog: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return "loading" === e && (t.btnLoading = !0), t.tableLoading = !0, n = [], t.search.search_timeShow && t.search.search_timeShow.forEach(function (e) {
                    n.push(Number(t.$moment(e).format("X")));
                  }), t.search.search_time = n, a.next = 7, Object(o["a"])(t.search);
                case 7:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 12;
                    break;
                  }
                  return t.$message.error(s.msg), a.abrupt("return");
                case 12:
                  t.totalCount = s.data.count, t.tableData = s.data.list, t.tableLoading = !1, t.btnLoading = !1;
                case 16:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getSystemlog();
        },
        sortChange: function (e, t, a) {
          this.search.orderby = e.prop, "ascending" === e.order ? this.search.sorting = "asc" : this.search.sorting = "desc", this.getSystemlog();
        }
      },
      created: function () {
        this.getSystemlog();
      },
      mounted: function () {}
    },
    i = l,
    c = (a("0cfc"), a("2877")),
    u = Object(c["a"])(i, n, r, !1, null, "15a474cc", null);
  t["default"] = u.exports;
}
</script>
