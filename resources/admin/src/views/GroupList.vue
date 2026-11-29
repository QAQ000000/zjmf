<template>
<div class="group-list">
  <div class="group-list-flex" @click="back">
    <i class="back-icon el-icon-arrow-left"></i>
    <h2>{{ $route.query.name }}</h2>
  </div>
  <el-table class="mt-10" border="" :data="interfaceData">
    <div slot="empty">
      <span v-if="!interfaceData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(interfaceData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" width="70" align="center"></el-table-column>
    <el-table-column :label="$lang.state" width="60" align="center">
      <template slot="header">
        <i class="el-icon-refresh mr-5" style="cursor: pointer" @click="getAllStatus()"></i>
        <el-popover placement="top-start" title="" width="200" trigger="hover">
          <el-row>
            <el-col :span="24">{{ $lang.click_this_refresh }}</el-col>
          </el-row>
          <i class="el-icon-question blue_qus" slot="reference"></i>
        </el-popover>
      </template>
      <template slot-scope="{ row: a }">
        <el-tooltip v-if="!(0 !== a.link_status || a.statusLoading)" effect="light" :content="a.msg ? a.msg : $lang.connection_fail" placement="right">
          <i class="el-icon-circle-close no-icon"></i>
        </el-tooltip>
        <el-tooltip v-if="!(0 === a.link_status || a.statusLoading)" effect="light" :content="a.msg ? a.msg : $lang.connection_succeed" placement="right">
          <i class="el-icon-circle-check yes-icon"></i>
        </el-tooltip>
        <i v-if="a.statusLoading" class="el-icon-loading"></i>
      </template>
    </el-table-column>
    <el-table-column prop="name" :label="$lang.interface_name" align="center"></el-table-column>
    <el-table-column prop="type" :label="$lang.server_module" align="center"></el-table-column>
    <el-table-column prop="gname" :label="$lang.interface_group_name" align="center"></el-table-column>
    <el-table-column prop="ip_address" :label="$lang.ip_address" align="center"></el-table-column>
    <el-table-column prop="open_num" align="center">
      <template slot="header">&#32;{{ $lang.product_quantitys }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.used_total }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></template>
    </el-table-column>
    <el-table-column prop="disabled" :label="$lang.state" align="center">
      <template slot-scope="e">
        <span :style='"color:" + (1 == e.row.disabled ? "#F56C6C" : "#67C23A")'>{{ 1 == e.row.disabled ? $lang.forbidden : $lang.start_using }}</span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operation" width="200" align="center">
      <template slot-scope="{ row: a }">
        <el-button size="mini" type="primary" @click="toEdit(a)">{{ $lang.edit }}</el-button>
        <el-button size="mini" type="danger" @click="deleteServer(a)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="pageInfo.current" :page-sizes="[50, 100]" :page-size="pageInfo.limit" layout="total, sizes, prev, pager, next, jumper" :total="pageInfo.total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
</div>
</template>

<script>
// Baseline module 0057 in js/GroupList~f71cff67.2b4379ed.js:1:90
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (n("4160"), n("159b"), n("96cf"), n("1da1")),
    i = n("bdf0"),
    o = {
      data: function () {
        return {
          tableLoading: !1,
          interfaceData: [],
          pageInfo: {
            total: 0,
            limit: 10,
            current: 1
          }
        };
      },
      mounted: function () {
        this.getInterface();
      },
      methods: {
        getInterface: function () {
          var t = this;
          Object(i["n"])(this.pageInfo.limit, this.pageInfo.current, "", this.$route.query.id).then(function (e) {
            200 === e.status && (t.pageInfo.total = e.data.count, (e.data.data || []).forEach(function (t) {
              t.statusLoading = !1;
            }), t.interfaceData = e.data.data, t.getAllStatus());
          });
        },
        getAllStatus: function () {
          var t = this;
          (this.interfaceData || []).forEach(function (e) {
            t.getSingleStatus(e);
          });
        },
        getSingleStatus: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            var a, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return t.statusLoading = !0, e.$forceUpdate(), n.next = 4, Object(i["a"])(t.id);
                case 4:
                  a = n.sent, r = a.data, 200 !== r.status ? t.msg = r.msg : (t.link_status = r.data.server_status, 0 === r.data.server_status ? t.msg = r.data.msg : t.msg = e.$lang.connection_succeed), t.statusLoading = !1, e.$forceUpdate();
                case 9:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        deleteServer: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            var a, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, e.$confirm(e.$lang.to_delete_operation, e.$lang.hint, {
                    confirmButtonText: e.$lang.confirm,
                    cancelButtonText: e.$lang.cancel,
                    type: "warning"
                  }).catch(function (t) {
                    return t;
                  });
                case 2:
                  if (a = n.sent, "confirm" === a) {
                    n.next = 5;
                    break;
                  }
                  return n.abrupt("return", e.$message.info(e.$lang.cancel_del_text));
                case 5:
                  return n.next = 7, Object(i["g"])(t.id);
                case 7:
                  if (r = n.sent, 200 === r.data.status) {
                    n.next = 10;
                    break;
                  }
                  return n.abrupt("return", e.$message.error(r.data.msg));
                case 10:
                  e.$message.success(r.data.msg), e.getInterface();
                case 12:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        toEdit: function (t) {
          this.$router.push({
            path: "/add-interface",
            query: {
              id: t.id,
              type: "edit"
            }
          });
        },
        handleSizeChange: function (t) {
          this.pageInfo.limit = t;
        },
        handleCurrentChange: function (t) {
          this.pageInfo.currentPage = t;
        },
        back: function () {
          this.$router.back();
        }
      }
    },
    c = o,
    l = (n("4662"), n("2877")),
    u = Object(l["a"])(c, a, r, !1, null, "3086faad", null);
  e["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-3086faad">
.back-icon {
  font-size: 25px;
  cursor: pointer;
}
h2 {
  margin: 0;
}
.group-list-flex {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
</style>
