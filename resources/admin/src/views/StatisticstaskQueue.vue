<template>
<div>
  <h5 class="mt-0">{{ $lang.you_can_view_all_the_automatic_task_actions_and_sources_here }}</h5>
  <div class="mb-20 customerlist_header">
    <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.please_select_a_condition" @change="clearSearch" v-model="searchSelect">
      <el-option v-for="(t, e) in searchOptions" :key="e" :label="t.label" :value="t.value"></el-option>
    </el-select>
    <el-select v-if='"" != StatusOptions.length &amp;&amp; searchSelect' :style='{   width: "200px" }' size="small" clearable="" :placeholder="$lang.please_choose" v-model="searchStr">
      <el-option v-for="t in StatusOptions" :key="t.value" :label="t.label" :value="t.value"></el-option>
    </el-select>
    <el-input v-if='"" == StatusOptions.length &amp;&amp; searchSelect' :style='{   width: "150px" }' size="small" :placeholder="$lang.please_enter_a_user_name" name="" clearable="" v-model="searchStr"></el-input>
    <el-input :style='{   width: "150px" }' size="small" :placeholder="$lang.input_key_words" clearable="" v-model="searchInput"></el-input>
    <el-button size="small" type="primary" icon="el-icon-search" :loading="btnLoading" @click="searchClick">{{ $lang.search }}</el-button>
  </div>
  <el-table :data="tableList" border="">
    <div slot="empty">
      <span v-if="!tableList.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableList.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="user" :label="$lang.client" width="180">
      <template slot-scope="e">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: e.row.user_id   } }'>
          <el-link @click="goToView(e.row.user_id)">{{ e.row.user }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="domain" :label="$lang.product">
      <template slot-scope="{ row: r }">
        <router-link :to='{   name: "productInnerpage",   query: {     id: r.user_id,     hid: r.host_id   } }'>
          <el-link @click="goToProduct(r.user_id, r.host_id)">&#32;{{ r.name }}{{ r.dedicatedip ? "(" + r.dedicatedip + ")" : "" }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="active_type" :label="$lang.motion" width="70"></el-table-column>
    <el-table-column prop="description" :label="$lang.describe"></el-table-column>
    <el-table-column prop="from_type" :label="$lang.source" width="70"></el-table-column>
    <el-table-column prop="credit" :label="$lang.state" width="60">
      <template slot-scope="{ row: r }">
        <span v-if="!r.loading" class="Dot" :style='0 == r.status ? "background: #FD365B;" : "background: #15C6B2;"'></span>
        <span>{{ r.loading || 1 !== r.status ? r.loading || 0 !== r.status ? "" : $lang.fail : $lang.succeed }}</span>
        <i v-if="r.loading" class="el-icon-loading"></i>
      </template>
    </el-table-column>
    <el-table-column prop="last_execute_time" :label="$lang.last_operating_time" width="120"></el-table-column>
    <el-table-column prop="credit" :label="$lang.operation" width="120" center="">
      <template slot-scope="e">
        <el-button v-if="0 === e.row.status" type="primary" size="mini" @click="handleClick(e.row)">{{ $lang.tautology }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 0d1f in js/statisticstaskQueue~31ecd969.a015e876.js:1:100
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    i = (a("d81d"), a("a9e3"), a("b64b"), a("ac1f"), a("841c"), a("1276")),
    s = a("4e25"),
    u = {
      metaInfo: {
        title: window.zjmf_cw_lang.task_queue
      },
      data: function () {
        return {
          searchOptions: [{
            label: this.$lang.client,
            value: "user"
          }, {
            label: this.$lang.motion,
            value: "active_type"
          }, {
            label: this.$lang.source,
            value: "from_type"
          }, {
            label: this.$lang.state,
            value: "status"
          }],
          StatusOptions: [],
          searchInput: "",
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50
          },
          total: 0,
          searchSelect: "",
          searchStr: "",
          btnLoading: !1,
          tableList: [],
          tableLoading: !1
        };
      },
      mounted: function () {
        this.$route.query.type && (this.searchSelect = "active_type", this.clearSearch(), this.searchStr = this.$route.query.type);
        var t = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        t && (this.searchSelect = JSON.parse(t).searchSelect, this.searchStr = JSON.parse(t).searchStr, this.searchInput = JSON.parse(t).searchInput), this.getData();
      },
      methods: {
        goToProduct: function (t, e) {
          this.$router.push({
            name: "productInnerpage",
            query: {
              id: t,
              hid: e
            }
          });
        },
        goToView: function (t) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: t
            }
          });
        },
        clearSearch: function () {
          var t = [{
              label: this.$lang.opening,
              value: 1
            }, {
              label: this.$lang.pause,
              value: 2
            }, {
              label: this.$lang.remove_suspended,
              value: 3
            }, {
              label: this.$lang.delete,
              value: 4
            }, {
              label: this.$lang.renew,
              value: 5
            }, {
              label: this.$lang.demotioneing_run,
              value: 6
            }, {
              label: this.$lang.dcim_traffic_to_reset,
              value: 7
            }, {
              label: this.$lang.rubiks_cube_cloud_traffic_to_reset,
              value: 8
            }],
            e = [{
              label: this.$lang.succeed,
              value: 1
            }, {
              label: this.$lang.fail,
              value: 0
            }],
            a = [{
              label: this.$lang.timed_task,
              value: 100
            }, {
              label: this.$lang.manual_tasks,
              value: 200
            }, {
              label: this.$lang.order_form,
              value: 300
            }, {
              label: this.$lang.docking_upstream,
              value: 400
            }, {
              label: this.$lang.a_downstream,
              value: 500
            }];
          this.searchStr = "", "active_type" == this.searchSelect ? this.StatusOptions = t : "from_type" == this.searchSelect ? this.StatusOptions = a : "status" == this.searchSelect ? this.StatusOptions = e : this.StatusOptions = [];
        },
        searchClick: function () {
          this.search.page = 1, this.getData();
        },
        async handleClick(t) {
          t.loading = !0;
          const response = await Object(s["t"])({rm_id: t.id});
          200 == response.data.status ? (this.$message({message: response.data.msg, type: "success"}), t.loading = !1, t.status = 1) : (t.loading = !1, this.$message.error(response.data.msg));
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getData();
        },
        async getData() {
          this.$urlUpdate({searchSelect: this.searchSelect, searchStr: this.searchStr, searchInput: this.searchInput}, location.href, this.$route.query);
          this.tableLoading = !0;
          let filters = {};
          "" !== this.searchSelect && (filters = "active_type" === this.searchSelect ? {active_type: this.searchStr} : "from_type" === this.searchSelect ? {from_type: this.searchStr} : "status" === this.searchSelect ? {status: this.searchStr} : "user" === this.searchSelect ? {user: this.searchStr} : {description: this.searchStr});
          const params = {page: this.search.page, limit: this.search.limit, keywords: this.searchInput};
          const response = await Object(s["u"])(params, Object.keys(filters)[0], filters[Object.keys(filters)[0]]);
          this.tableLoading = !1;
          200 == response.data.status ? (this.total = response.data.data.count, this.tableList = response.data.data.list.map(item => {
            item.from_type = this.formType(item.from_type), item.active_type = this.activeType(item.active_type), item.loading = !1;
            return item;
          })) : this.$message.error(response.data.msg);
        },
        formType: function (t) {
          var e = "";
          return e = 100 == t ? this.$lang.timed_task : 200 == t ? this.$lang.manual_tasks : 400 == t ? this.$lang.docking_upstream : 300 == t ? this.$lang.order_form : this.$lang.a_downstream, e;
        },
        activeType: function (t) {
          var e = "";
          return 1 == t ? e = this.$lang.opening : 2 == t ? e = this.$lang.pause : 3 == t ? e = this.$lang.remove_suspended : 4 == t ? e = this.$lang.delete : 5 == t ? e = this.$lang.renew : 6 == t ? e = this.$lang.demotioneing_run : 7 == t ? e = this.$lang.dcim_traffic_to_reset : 8 == t && (e = this.$lang.rubiks_cube_cloud_traffic_to_reset), e;
        }
      }
    },
    c = u,
    l = (a("3e83"), a("2877")),
    o = Object(l["a"])(c, r, n, !1, null, "138faa3b", null);
  e["default"] = o.exports;
}
</script>

<style scoped data-scope="data-v-138faa3b">
.customerlist_header {
  width: -webkit-max-content;
  width: -moz-max-content;
  width: max-content;
}
.customerlist_header * {
  margin-right: 15px;
}
.Dot {
  display: inline-block;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  margin-right: 5px;
}
@media screen and (max-width:800px) {
  .customerlist_header {
    display: grid;
    grid-template-columns: repeat(2,48%);
    grid-gap: 15px 0;
  }
}
@media screen and (max-width:768px) {
  .customerlist_header .el-button {
    width: 32vw;
  }
  .customerlist_header .el-input,.customerlist_header .el-select {
    width: 32vw !important;
  }
}
</style>
