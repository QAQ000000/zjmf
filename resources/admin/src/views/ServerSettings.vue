<template>
<div>
  <h2>{{ $lang.common_interface }}</h2>
  <h5 class="mt-0">{{ $lang.configure_interface_to_communicate }}</h5>
  <el-tabs @tab-click="handleClick" v-model="activeName">
    <el-tab-pane :label="$lang.interface" name="1">
      <div class="btn-box">
        <el-button size="small" type="primary" icon="el-icon-circle-plus-outline" @click="toInterface">{{ $lang.create_the_interface }}</el-button>
        <el-input :style='{   width: "250px",   marginLeft: "15px" }' size="small" :placeholder="$lang.search_by_interface_name" clearable="" v-model="search">
          <el-button slot="append" size="small" icon="el-icon-search" @click="getInterface()"></el-button>
        </el-input>
      </div>
      <el-table border="" :data="interfaceData">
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
            <el-button size="mini" type="primary" @click="toEditInterface(a)">{{ $lang.edit }}</el-button>
            <el-button size="mini" type="danger" @click="deleteServer(a)">{{ $lang.delete }}</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination :current-page="pageInfo.current" :page-sizes="[10, 20, 30, 50, 100]" :page-size="pageInfo.limit" layout="total, sizes, prev, pager, next, jumper" :total="pageInfo.total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
    </el-tab-pane>
    <el-tab-pane :label="$lang.interface_group_name" name="2">
      <div class="btn-box">
        <el-button size="small" type="primary" icon="el-icon-circle-plus-outline" @click="addGroup">{{ $lang.create_group }}</el-button>
      </div>
      <el-table border="" :data="interfaceGroupData">
        <div slot="empty">
          <span v-if="!interfaceGroupData.length &amp;&amp; groupTableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(interfaceGroupData.length || groupTableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="name" :label="$lang.grouping_name" align="center">
          <template slot-scope="{ row: a }">
            <span class="group-name" @click="toGroupList(a)">{{ a.name }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="open_num" align="center">
          <template slot="header">&#32;{{ $lang.interface_group_number_use }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.used_total }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></template>
        </el-table-column>
        <el-table-column prop="mode" :label="$lang.allocation" align="center"></el-table-column>
        <el-table-column prop="disabled" :label="$lang.operation" width="200" align="center">
          <template slot-scope="{ row: a }">
            <el-button size="mini" type="primary" @click="toGroupEdit(a)">{{ $lang.edit }}</el-button>
            <el-button size="mini" type="danger" @click="deleteServerGroup(a)">{{ $lang.delete }}</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination :current-page="groupPageInfo.current" :page-sizes="[10, 20, 30, 50, 100]" :page-size="groupPageInfo.limit" layout="total, sizes, prev, pager, next, jumper" :total="groupPageInfo.total" @size-change="handleGroupSizeChange" @current-change="handleGroupCurrentChange"></el-pagination>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<script>
// Baseline module 376e in js/ServerSettings~31ecd969.bdedc9ce.js:1:194
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    o = (n("4160"), n("b0c0"), n("ac1f"), n("841c"), n("1276"), n("159b"), n("bdf0")),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.common_interface
      },
      data: function () {
        return {
          search: "",
          tableLoading: !1,
          groupTableLoading: !1,
          activeName: "1",
          interfaceData: [],
          interfaceGroupData: [],
          pageInfo: {
            total: 0,
            limit: 10,
            current: 1
          },
          groupPageInfo: {
            total: 0,
            limit: 10,
            current: 1
          }
        };
      },
      mounted: function () {
        var t = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        t && (this.search = JSON.parse(t)["search"]), this.getInterface();
      },
      methods: {
        toEditInterface: function (t) {
          this.$router.push({
            path: "/add-interface",
            query: {
              id: t.id,
              type: "edit"
            }
          });
        },
        toInterface: function () {
          this.$router.push({
            path: "/add-interface",
            query: {
              type: "add"
            }
          });
        },
        toGroupEdit: function (t) {
          this.$router.push({
            path: "/add-group",
            query: {
              id: t.id,
              type: "edit"
            }
          });
        },
        addGroup: function () {
          this.$router.push({
            path: "/add-group",
            query: {
              type: "add"
            }
          });
        },
        toGroupList: function (t) {
          this.$router.push({
            path: "/group-list",
            query: {
              id: t.id,
              name: t.name
            }
          });
        },
        async deleteServerGroup(t) {
          const confirmed = await this.$confirm(this.$lang.will_delete_interface_group, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).catch(error => error);
          if ("confirm" !== confirmed) return this.$message.info(this.$lang.cancel_del_text);
          const response = await Object(o["f"])(t.id);
          if (200 !== response.data.status) return this.$message.error(response.data.msg);
          this.$message.success(response.data.msg);
          this.getInterfaceGroup();
        },
        handleClick: function () {
          switch (this.activeName) {
            case "1":
              this.getInterface();
              break;
            case "2":
              this.getInterfaceGroup();
              break;
            default:
              break;
          }
        },
        getAllStatus: function () {
          var t = this;
          (this.interfaceData || []).forEach(function (e) {
            t.getSingleStatus(e);
          });
        },
        async getSingleStatus(t) {
          t.statusLoading = !0;
          this.$forceUpdate();
          const response = await Object(o["a"])(t.id);
          const {data} = response;
          200 !== data.status ? t.msg = data.msg : (t.link_status = data.data.server_status, 0 === data.data.server_status ? t.msg = data.data.msg : t.msg = this.$lang.connection_succeed);
          t.statusLoading = !1;
          this.$forceUpdate();
        },
        async deleteServer(t) {
          const confirmed = await this.$confirm(this.$lang.to_delete_operation, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).catch(error => error);
          if ("confirm" !== confirmed) return this.$message.info(this.$lang.cancel_del_text);
          const response = await Object(o["g"])(t.id);
          if (200 !== response.data.status) return this.$message.error(response.data.msg);
          this.$message.success(response.data.msg);
          this.getInterface();
        },
        getInterface: function () {
          var t = this;
          this.$urlUpdate({
            search: this.search
          }, location.href, this.$route.query), Object(o["n"])(this.pageInfo.limit, this.pageInfo.current, this.search).then(function (e) {
            200 === e.status && (t.pageInfo.total = e.data.count, (e.data.data || []).forEach(function (t) {
              t.statusLoading = !1;
            }), t.interfaceData = e.data.data, t.getAllStatus());
          });
        },
        getInterfaceGroup: function () {
          var t = this;
          Object(o["k"])(this.groupPageInfo.limit, this.groupPageInfo.current).then(function (e) {
            200 === e.data.status && (t.groupPageInfo.total = e.data.count, t.interfaceGroupData = e.data.data);
          });
        },
        handleSizeChange: function (t) {
          this.pageInfo.limit = t, this.getInterface();
        },
        handleCurrentChange: function (t) {
          this.pageInfo.current = t, this.getInterface();
        },
        handleGroupSizeChange: function (t) {
          this.groupPageInfo.limit = t, this.getInterfaceGroup();
        },
        handleGroupCurrentChange: function (t) {
          this.groupPageInfo.current = t, this.getInterfaceGroup();
        }
      }
    },
    c = s,
    l = (n("d38b"), n("2877")),
    u = Object(l["a"])(c, a, r, !1, null, "5ff5e4e7", null);
  e["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-5ff5e4e7">
.btn-box {
  margin: 10px 0;
}
.group-name {
  cursor: pointer;
  color: #2f54ea;
}
</style>
