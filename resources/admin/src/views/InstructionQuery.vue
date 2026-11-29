<template>
<div>
  <h2>指令查询</h2>
  <br>
  <el-row type="flex" justify="space-between">
    <el-col><el-input style="width: 200px" size="small" v-model="pageInfo.keywords"></el-input>&#32;<el-button type="primary" icon="el-icon-search" size="small" @click="getTableData">搜索</el-button></el-col>
  </el-row>
  <br>
  <el-table style="width: 100%" :data="tableData">
    <el-table-column prop="id" label="ID"></el-table-column>
    <el-table-column prop="execute_message" label="操作"></el-table-column>
    <el-table-column prop="create_time" label="时间">
      <template slot-scope="{ row: n }">
        <div>&#32;{{ $moment(1e3 * n.create_time).format("lll") }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="device" label="接口">
      <template slot-scope="{ row: n }">
        <div>
          <div>{{ n.device }}</div>
          <div>{{ n.account_bot }}</div>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="status" label="状态"></el-table-column>
    <el-table-column prop="status" label="详情">
      <template slot-scope="{ row: n }">
        <div v-if="n.message_log.length">&#32;{{ n.message_log[0].message }}&#32;<a href="javascript:void(0);" @click="openDialog(n.message_log)">查看详情</a></div>
      </template>
    </el-table-column>
  </el-table>
  <el-dialog title="详情" :visible="dialogVisible" width="500px" @update:visible="dialogVisible = $event">
    <div class="inner">
      <div v-for="t in rowInfo" :key="t.id" style="margin-bottom: 10px">
        <el-row style="margin-bottom: 6px" type="flex">
          <h4 style="margin: 0; margin-right: 10px">{{ t.sender }}</h4>
          <span>&#32;{{ $moment(1e3 * t.create_time).format("lll") }}</span>
        </el-row>
        <el-row>&#32;{{ t.message }}&#32;</el-row>
      </div>
    </div>
    <span class="dialog-footer" slot="footer">
      <el-button @click="dialogVisible = false">取 消</el-button>
      <el-button type="primary" @click="dialogVisible = false">确 定</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 3937 in js/ResourceRool~31ecd969.2b01a3b4.js:1:6920
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    o = a("5530"),
    s = (a("96cf"), a("1da1")),
    i = a("26476"),
    l = {
      data: function () {
        return {
          tableData: [],
          dialogVisible: !1,
          rowInfo: [],
          status: "",
          pageInfo: {
            page: 1,
            limit: 20,
            total: 0,
            keywords: ""
          }
        };
      },
      created: function () {
        this.$route.query.id ? this.getTableData(this.$route.query.id) : this.getTableData();
      },
      mounted: function () {},
      methods: {
        openDialog: function (e) {
          this.rowInfo = e, this.dialogVisible = !0;
        },
        getTableData: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.prev = 0, n = Object(o["a"])({}, t.pageInfo), e && (n.id = e, delete n.keywords), a.next = 5, i["c"].getInstructionReq(n);
                case 5:
                  r = a.sent, 200 === r.data.status ? (t.tableData = r.data.data.list, t.pageInfo.limit = parseInt(r.data.data.per_page_limit), t.pageInfo.total = r.data.data.total) : (t.tableData = [], t.pageInfo = {
                    page: 1,
                    limit: 20,
                    total: 0
                  }), a.next = 11;
                  break;
                case 9:
                  a.prev = 9, a.t0 = a["catch"](0);
                case 11:
                case "end":
                  return a.stop();
              }
            }, a, null, [[0, 9]]);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    c = l,
    u = (a("1955"), a("2877")),
    p = Object(u["a"])(c, n, r, !1, null, "4663aaab", null);
  t["default"] = p.exports;
}
</script>
