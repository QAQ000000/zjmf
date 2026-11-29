<template>
<div>
  <div class="databasemsg_header">
    <el-row>
      <el-col :span="24">
        <el-button size="small" type="primary" icon="el-icon-refresh" :loading="optLoading" @click="optimize">{{ $lang.optimization_data_table }}&#32;</el-button>
        <el-button size="small" type="primary" icon="el-icon-download" :loading="downloading" @click="download">&#32;{{ $lang.download_database_backup }}</el-button>
      </el-col>
    </el-row>
  </div>
  <div class="databasemsg_footer">
    <el-row>
      <el-col :span="24">
        <span>&#32;{{ $lang.total_number_tables }}：{{ total_count }}&#32;</span>
        <span>&#32;{{ $lang.total_number_rows }}：{{ total_rows }}&#32;</span>
        <span>&#32;{{ $lang.total_dimensions }}：{{ total_size }}&#32;</span>
      </el-col>
    </el-row>
  </div>
  <div class="databasemsg_table">
    <el-table style="width: 100%" :data="tableData" border="">
      <div slot="empty">
        <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column prop="name" :label="$lang.table_name"></el-table-column>
      <el-table-column prop="rows" :label="$lang.table_rows"></el-table-column>
      <el-table-column prop="size" :label="$lang.table_dimensions"></el-table-column>
    </el-table>
  </div>
</div>
</template>

<script>
// Baseline module cf86 in js/DatabaseMessage~f71cff67.8d4979ce.js:1:2029
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    o = (n("d3b7"), n("3ca3"), n("ddb0"), n("2b3d"), n("96cf"), n("1da1")),
    u = n("51bf"),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.database_status
      },
      data: function () {
        return {
          tableLoading: !1,
          tableData: [],
          total_count: void 0,
          total_rows: void 0,
          total_size: void 0,
          optLoading: !1,
          downloading: !1
        };
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(u["f"])();
                case 3:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 7:
                  t.tableData = a.data.report_array, t.total_count = a.data.total_count, t.total_rows = a.data.total_rows, t.total_size = a.data.total_size, t.tableLoading = !1;
                case 12:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        optimize: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.optLoading = !0, e.next = 3, Object(u["i"])();
                case 3:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 7:
                  t.getData(), t.$message({
                    message: "优化成功!",
                    type: "success"
                  }), t.optLoading = !1;
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        download: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.downloading = !0, e.next = 3, Object(u["d"])();
                case 3:
                  n = e.sent, t.downloadBinary(n.data, n.headers), t.downloading = !1;
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        downloadBinary: function (t, e) {
          return Object(o["a"])(regeneratorRuntime.mark(function n() {
            var a, r, o;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  a = new Blob([t], {
                    type: "".concat(t.type, ";charset=utf-8")
                  }), r = document.createElement("a"), o = window.URL.createObjectURL(a), r.href = o, r.download = e.file_name, document.body.appendChild(r), r.click(), document.body.removeChild(r);
                case 8:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        }
      },
      created: function () {
        this.getData();
      }
    },
    c = s,
    i = (n("c67e"), n("2877")),
    l = Object(i["a"])(c, a, r, !1, null, "bf6b2060", null);
  e["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-bf6b2060">
.databasemsg_header {
  margin-bottom: 10px;
}
.databasemsg_table {
  margin: 10px 0;
}
.databasemsg_footer {
  font-size: 14px;
}
@media screen and (max-width:600px) {
  .databasemsg_header::v-deep .el-button {
    padding: 12px 15px;
  }
}
</style>
