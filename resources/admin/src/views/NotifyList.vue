<template>
<div>
  <h2>用户列表</h2>
  <br>
  <el-row type="flex" justify="space-between">
    <el-col><el-input style="width: 200px" size="small" v-model="pageInfo.keywords"></el-input>&#32;<el-button type="primary" icon="el-icon-search" size="small" @click="getTableData">搜索</el-button></el-col>
  </el-row>
  <br>
  <el-table style="width: 100%" :data="tableData">
    <el-table-column prop="id" label="ID"></el-table-column>
    <el-table-column prop="username" label="姓名">
      <template slot-scope="{ row: n }">
        <div>
          <div>{{ n.username }}</div>
          <div>{{ n.companyname }}</div>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="phonenumber" label="手机号/邮箱">
      <template slot-scope="{ row: n }">
        <div>
          <div>{{ n.phonenumber }}</div>
          <div>{{ n.email }}</div>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="address" label="联系信息">
      <template slot-scope="{ row: n }">
        <el-row type="flex">
          <span v-for="t in n.i_account" :key="t.i_type">&#32;{{ t.i_type }}( {{ t.i_account }}) </span>
        </el-row>
      </template>
    </el-table-column>
    <el-table-column prop="execute_log" label="最新指令">
      <template slot-scope="{ row: n }">
        <div v-if="n.execute_log.constructor !== Array">
          <router-link :to='{   name: "InstructionQuery",   query: {     id: n.execute_log.id   } }'>&#32;{{ n.execute_log.execute_message }}&#32;</router-link>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="execute_log" label="上次沟通时间">
      <template slot-scope="{ row: n }">
        <div v-if="n.execute_log.constructor !== Array">&#32;{{ $moment(1e3 * n.execute_log.create_time).format("lll") }}&#32;</div>
      </template>
    </el-table-column>
  </el-table>
</div>
</template>

<script>
// Baseline module 099b in js/ResourceRool~31ecd969.2b01a3b4.js:1:93
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = a("26476"),
    i = {
      data: function () {
        return {
          tableData: [],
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
        this.getTableData();
      },
      mounted: function () {},
      methods: {
        getTableData: async function () {
          try {
            var a = await s["c"].getUserListReq(this.pageInfo);
            200 === a.data.status ? (this.tableData = a.data.data.list, this.pageInfo.limit = parseInt(a.data.data.per_page_limit), this.pageInfo.total = a.data.data.total) : (this.tableData = [], this.pageInfo = {
              page: 1,
              limit: 20,
              total: 0
            });
          } catch (e) {}
        }
      },
      computed: {},
      watch: {}
    },
    l = i,
    c = a("2877"),
    u = Object(c["a"])(l, n, r, !1, null, "54eea020", null);
  t["default"] = u.exports;
}
</script>
