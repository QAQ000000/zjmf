<template>
<div>
  <h5 class="mt-0">{{ $lang.black_list_tips_text }}</h5>
  <el-table class="mt-10" :data="tableData" border="">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" width="80" align="center"></el-table-column>
    <el-table-column prop="username" :label="$lang.user_name"></el-table-column>
    <el-table-column prop="type" :label="$lang.operation_type"></el-table-column>
    <el-table-column prop="ip" label="IP"></el-table-column>
    <el-table-column prop="create_time" :label="$lang.login_date" width="135" align="center">
      <template slot-scope="{ row: n }">
        <span>{{ n.create_time ? $moment(1e3 * n.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operation" width="80" align="center">
      <template slot-scope="{ row: n }">
        <el-button class="span-danger" size="small" type="text" @click="removeBlack(n)">{{ $lang.clear_forbidden }}</el-button>
      </template>
    </el-table-column>
  </el-table>
</div>
</template>

<script>
// Baseline module a0d2 in js/blackList~f71cff67.91965b32.js:1:88
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    l = (a("96cf"), a("1da1")),
    c = a("c9da"),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.black_list_text
      },
      data: function () {
        return {
          tableLoading: !1,
          tableData: []
        };
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(l["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(c["f"])();
                case 3:
                  a = e.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : t.tableData = n.data.list, t.tableLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        removeBlack: function (t) {
          var e = this;
          this.$confirm(this.$lang.sure_clear_forbidden, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(c["g"])({
              id: t.id
            }).then(function (t) {
              200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(t.data.msg), e.getData());
            });
          }).catch(function () {});
        }
      },
      created: function () {
        this.getData();
      }
    },
    o = i,
    s = a("2877"),
    u = Object(s["a"])(o, n, r, !1, null, "1b95b668", null);
  e["default"] = u.exports;
}
</script>
