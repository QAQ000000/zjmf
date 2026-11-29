<template>
<div>
  <h2>日志</h2>
  <el-form class="mb-10" size="small" :inline="true">
    <el-form-item label="时间">
      <el-date-picker type="date" placeholder="请选择日期" value-format="timestamp" @change="handleChangeDate" v-model="val"></el-date-picker>
    </el-form-item>
    <el-form-item label="描述">
      <el-input placeholder="请输入描述" v-model="formData.desc"></el-input>
    </el-form-item>
    <el-form-item>
      <el-button type="primary" icon="el-icon-search" :loading="tableLoading" @click="getData()">搜索</el-button>
      <el-button :loading="tableLoading" @click="handleReset">清空</el-button>
    </el-form-item>
  </el-form>
  <el-table v-loading="tableLoading" style="width: 100%" border="" :data="tableData">
    <el-table-column label="ID" align="center" prop="id" width="70"></el-table-column>
    <el-table-column label="时间" align="center" prop="create_time">
      <template slot-scope="{ row: a }">
        <span>{{ $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm:ss") }}</span>
      </template>
    </el-table-column>
    <el-table-column label="描述" prop="desc" align="center">
      <template slot-scope="{ row: a }">
        <span style="white-space: pre-wrap">{{ a.desc }}</span>
      </template>
    </el-table-column>
    <el-table-column label="来源" prop="referer" align="center"></el-table-column>
    <el-table-column label="用户名" prop="active_name" align="center"></el-table-column>
    <el-table-column label="用户角色" prop="user_type_cn" align="center"></el-table-column>
    <el-table-column label="IP地址" prop="ip" align="center"></el-table-column>
  </el-table>
  <el-pagination class="mt-10" layout="total, sizes, prev, pager, next, jumper" :disabled="tableLoading" :total="total" :page-size="formData.limit" :current-page="formData.page" :page-sizes="[10, 15, 20, 25, 50, 100]" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
</div>
</template>

<script>
// Baseline module 7903 in js/journalManagement~f71cff67.58929a43.js:1:96
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    o = (n("96cf"), n("1da1")),
    u = n("db75"),
    c = {
      name: "",
      components: {},
      prop: {},
      data: function () {
        return {
          val: void 0,
          tableLoading: !1,
          formData: {
            page: 1,
            limit: 50,
            order: "id",
            sort: "desc",
            timer: void 0,
            desc: void 0
          },
          total: 0,
          tableData: []
        };
      },
      created: function () {
        this.getData();
      },
      mounted: function () {},
      computed: {},
      methods: {
        getData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(u["m"])(t.formData);
                case 3:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(a.msg));
                case 7:
                  t.tableData = a.data.logs, t.total = a.data.count, t.tableLoading = !1;
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleCurrentChange: function (t) {
          this.formData.page = t, this.getData();
        },
        handleSizeChange: function (t) {
          this.formData.limit = t, this.getData();
        },
        handleChangeDate: function (t) {
          this.formData.timer = t / 1e3;
        },
        handleReset: function () {
          this.formData.timer = void 0, this.formData.desc = void 0;
        }
      }
    },
    i = c,
    l = n("2877"),
    s = Object(l["a"])(i, a, r, !1, null, "18027a1e", null);
  e["default"] = s.exports;
}
</script>
