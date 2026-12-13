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
  n("d3b7"), n("3ca3"), n("ddb0"), n("2b3d");
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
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
        async getData() {
          this.tableLoading = true;
          const { data } = await Object(u["f"])();
          if (data.status !== 200) return false;
          this.tableData = data.data.report_array;
          this.total_count = data.data.total_count;
          this.total_rows = data.data.total_rows;
          this.total_size = data.data.total_size;
          this.tableLoading = false;
        },
        async optimize() {
          this.optLoading = true;
          const { data } = await Object(u["i"])();
          if (data.status !== 200) return false;
          this.getData();
          this.$message({ message: "优化成功!", type: "success" });
          this.optLoading = false;
        },
        async download() {
          this.downloading = true;
          const { data, headers } = await Object(u["d"])();
          this.downloadBinary(data, headers);
          this.downloading = false;
        },
        async downloadBinary(data, headers) {
          const blob = new Blob([data], { type: "".concat(data.type, ";charset=utf-8") });
          const link = document.createElement("a");
          link.href = window.URL.createObjectURL(blob);
          link.download = headers.file_name;
          document.body.appendChild(link);
          link.click();
          document.body.removeChild(link);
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
