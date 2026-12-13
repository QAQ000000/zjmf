<template>
<div class="customerlist">
  <h5 style="margin-top: 0">{{ $lang.click_name_manage }}<el-link @click="openDoc">{{ $lang.help_document }}</el-link></h5>
  <div class="mb-20">
    <el-button size="small" type="success" icon="el-icon-circle-plus-outline" @click="goToAddCustomer">{{ $lang.add_customer }}&#32;</el-button>
    <el-button class="ml-10" size="small" @click="showSearchArea = !showSearchArea">&#32;{{ showSearchArea ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
  </div>
  <transition name="el-zoom-in-top">
    <el-form v-if="showSearchArea" ref="elForm" class="mt-20 unfold-search" inline="" :model="search" label-width="120px">
      <el-form-item v-for="(item, r) in searchOptions" :key="r" :label="item.label == $lang.mail ? $lang.email : item.label" :prop="item.value">
        <template v-if='"status" === item.value'>
          <el-select :key="tempIndex" :style='{   width: "150px" }' size="small" clearable="" :placeholder="$lang.please_choose" v-model="search[item.value]">
            <el-option v-for="e in StatusOptions" :key="e.value" :label="e.label" :value="e.value"></el-option>
          </el-select>
        </template>
        <template v-else-if='"api_status" === item.value'>
          <el-select :style='{   width: "150px" }' size="small" clearable="" :placeholder="$lang.please_choose" v-model="search[item.value]">
            <el-option v-for="(e, t) in apiDtatusOptions" :key="t" :label="e" :value="t"></el-option>
          </el-select>
        </template>
        <template v-else-if='"sale" === item.value'>
          <el-select :style='{   width: "150px" }' size="small" filterable="" clearable="" :placeholder="$lang.please_choose" v-model="search[item.value]">
            <el-option v-for="(e, t) in searchData[item.value]" :key="t" :label="e.user_nickname" :value="e.id"></el-option>
          </el-select>
        </template>
        <template v-else-if='"client_groups" === item.value'>
          <el-select :style='{   width: "150px" }' size="small" filterable="" clearable="" :placeholder="$lang.please_choose" v-model="search[item.value]">
            <el-option v-for="(e, t) in searchData[item.value]" :key="t" :label="e.group_name" :value="e.id"></el-option>
          </el-select>
        </template>
        <template v-else>
          <el-input :style='{   width: "150px" }' size="small" :placeholder="$lang.input_key_words" clearable="" @change="inputChange" @keyup.enter.native="getData" v-model="search[item.value]"></el-input>
        </template>
      </el-form-item>
      <el-form-item label="实名状态">
        <el-select :key="tempIndex" :style='{   width: "150px" }' size="small" clearable="" placeholder="请选择实名状态" v-model="search.certifi">
          <el-option :value="1" label="已实名"></el-option>
          <el-option :value="0" label="未实名"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item label=" ">
        <el-button size="mini" type="primary" :loading="btnLoading" @click="searchClick">{{ $lang.search }}</el-button>
        <el-button size="mini" @click="clearSearchHandleClick">{{ $lang.empty }}</el-button>
      </el-form-item>
    </el-form>
  </transition>
  <el-row class="mt-10">
    <el-col>
      <el-table :data="customerListTableData" border="" @sort-change="changeSort">
        <div slot="empty">
          <span v-if="!customerListTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(customerListTableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" width="70" sortable="custom" align="center">
          <template slot-scope="{ row: r }">
            <router-link :to='{   path: "/customer-view/abstract",   query: {     id: r.id   } }'>
              <el-link @click="goToView(r.id)">{{ r.id }}</el-link>
            </router-link>
          </template>
        </el-table-column>
        <el-table-column prop="username" :label="$lang.name">
          <template slot-scope="{ row: r }">
            <div class="first-row">
              <router-link :to='{   path: "/customer-view/abstract",   query: {     id: r.id   } }'>
                <el-link :style="{   color: r.group_colour }" type="primary" @click="goToView(r.id)">&#32;{{ r.username }}&#32;</el-link>
              </router-link>
              <el-tooltip v-if="r.company_status === $lang.certified" class="item" effect="light" :content="$lang.enterprise_certified" placement="right">
                <i class="iconfont icon-qiyerenzheng color-suc indent2"></i>
              </el-tooltip>
              <el-tooltip v-else-if="r.company_status != $lang.certified &amp;&amp; r.person_status === $lang.certified" class="item" effect="light" :content="$lang.person_certified" placement="right">
                <i class="iconfont icon-gerenrenzheng1 color-suc indent2"></i>
              </el-tooltip>
            </div>
            <div class="second-row">&#32;{{ r.companyname || "" }}&#32;</div>
          </template>
        </el-table-column>
        <el-table-column prop="phonenumber" :label="$lang.phone_email" min-width="100">
          <template slot-scope="{ row: r }">
            <el-row>
              <el-col v-if="r.phonenumber" style="min-height: 17px">{{ r.phonenumber }}</el-col>
              <el-col v-if="r.email" class="second-row" style="min-height: 17px">{{ r.email }}</el-col>
            </el-row>
          </template>
        </el-table-column>
        <el-table-column prop="host_total" :label="$lang.server" min-width="70">
          <template slot-scope="{ row: r }">
            <router-link :to='{   path: "/customer-view/product-list",   query: {     id: r.id,     currency_id: r.currency_id   } }'>
              <el-link>{{ r.host_total }}</el-link>
            </router-link>
          </template>
        </el-table-column>
        <el-table-column prop="amount_in" :label="$lang.income_expenditure" width="115" sortable="custom">
          <template slot-scope="{ row: r }">
            <div>
              <span>{{ r.prefix }}{{ r.amount_in }}</span>
            </div>
            <div class="second-row">
              <span>{{ r.prefix }}{{ r.amount_out }}</span>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="credit" :label="$lang.remain_sum" min-width="90" sortable="custom"></el-table-column>
        <el-table-column prop="group_name" :label="$lang.customer_group" width="135" align="center">
          <template slot-scope="{ row: r }">
            <span :style='{   color: r.group_colour || "#333" }'>{{ r.group_name || "-" }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="status" :label="$lang.state" sortable="custom" width="85" align="center">
          <template slot-scope="{ row: r }">
            <el-tag v-if="0 === r.status" size="small" type="danger">{{ r.client_status }}</el-tag>
            <el-tag v-else-if="1 === r.status" size="small" type="success">{{ r.client_status }}</el-tag>
            <el-tag v-else size="small" type="info">{{ r.client_status }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="user_nickname" :label="$lang.sell">
          <template slot-scope="{ row: r }">
            <span v-if="r.sale_id">{{ r.user_nickname }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="credit_limit" :label="$lang.credit_amount" width="200">
          <template slot-scope="{ row: r }">
            <div>
              <span>{{ r.prefix }}{{ r.credit_limit_used }}</span>
            </div>
            <div class="second-row">
              <span>{{ r.prefix }}{{ r.credit_limit }}</span>
            </div>
          </template>
        </el-table-column>
        <el-table-column v-if='"0" != allow_resource_api' prop="create_time" :label="$lang.API_open_time" sortable="custom" width="135" align="center">
          <template slot-scope="{ row: a }">&#32;{{ a.api_create_time ? $moment(1e3 * a.api_create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
        </el-table-column>
      </el-table>
    </el-col>
  </el-row>
  <el-pagination v-if="adPageFlag &amp;&amp; !OriginalSearch" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, prev, pager, next, jumper" :total="vuexTotal" @current-change="adSizeChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-pagination v-else :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 41f5 in js/CustomerList~31ecd969.a488bd54.js:1:192
export default function (e, t, a) {
  "use strict";

  a.r(t);
  a("a9e3"), a("9129"), a("ac1f"), a("5319"), a("841c"), a("1276");
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    i = a("ade3"),
    l = a("f6b0"),
    c = a("dd77"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.customer_list
      },
      data: function () {
        return {
          levelOptions: [],
          tempIndex: 0,
          searchData: [],
          showSearchArea: !1,
          allow_resource_api: "",
          levelLength: 1,
          activeName: "999",
          adPageFlag: !1,
          OriginalSearch: void 0,
          first: !0,
          vuexTotal: this.$store.state.searchObj.total,
          searchStr: "",
          searchSelect: "username",
          customerListTableData: [],
          total: 0,
          search: Object(i["a"])({
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            username: void 0,
            companyname: void 0,
            email: void 0,
            phonenumber: void 0,
            status: void 0,
            qq: void 0,
            custom: void 0,
            level: void 0,
            api_status: void 0,
            sale: void 0,
            client_groups: void 0,
            certifi: void 0
          }, "level", void 0),
          StatusOptions: [{
            label: this.$lang.normal,
            value: 1
          }, {
            label: this.$lang.disable,
            value: 0
          }],
          apiDtatusOptions: [],
          searchOptions: [],
          btnLoading: !1,
          tableLoading: !1
        };
      },
      methods: {
        inputChange: function () {
          this.tempIndex++;
        },
        clearSearchHandleClick: function () {
          this.$refs["elForm"].resetFields(), this.clearSearch(), this.search.username = void 0, this.adPageFlag = !1, this.OriginalSearch = !0, this.search.page = 1, this.search.api_status = void 0, this.search.status = void 0, this.search.certifi = void 0;
        },
        openDoc: function () {
          open("https://www.idcsmart.com/wiki_list/650.html");
        },
        async adSearch(page) {
          const params = Object.assign({}, this.$route.query);
          params.page = page;
          params.table = this.$route.query.type;
          params.limit = Number(localStorage.getItem("limit")) || 50;
          const {data} = await Object(c["a"])(params);
          this.customerListTableData = data.list;
          this.vuexTotal = data.total;
          this.btnLoading = false;
          const query = JSON.parse(JSON.stringify(this.$route.query));
          query.page = page;
          delete query.request_time;
          this.$router.replace({query});
        },
        adSizeChange: function (e) {
          this.adSearch(e);
        },
        searchClick: function () {
          this.adPageFlag = !1, this.OriginalSearch = !0, this.btnLoading = !0, this.search.page = 1, this.getData();
        },
        async getData() {
          this.$urlUpdate(this.search, location.href, this.$route.query);
          if (this.$route.query.type && !this.OriginalSearch) {
            const {data: metadata} = await Object(l["r"])();
            this.searchData = metadata.seachData;
            const options = [];
            for (const key in metadata.search) options.push({label: metadata.search[key], value: key});
            this.searchOptions = options.reverse();
            this.adPageFlag = true;
            const params = Object.assign({}, this.$route.query);
            params.table = this.$route.query.type;
            params.limit = Number(localStorage.getItem("limit")) || 50;
            if (params.customize != 0) {
              params.customfields = [];
              params.customfields[params.customize] = params.value;
            }
            this.search.page = Number(this.$route.query.page) || 1;
            delete params.type;
            delete params.customize;
            const {data} = await Object(c["a"])(this.$qs.stringify(params));
            this.customerListTableData = data.list;
            this.levelOptions = data.level_search;
            this.vuexTotal = data.total;
            this.btnLoading = false;
            return;
          }

          if (this.$store.state.adFlag && this.first) {
            this.adPageFlag = this.$store.state.adFlag;
            this.customerListTableData = this.$store.state.searchObj.list;
            this.vuexTotal = this.$store.state.searchObj.total;
            this.btnLoading = false;
            this.first = false;
            this.$store.commit("setAdFlag", false);
            return;
          }

          const params = Object.assign({}, this.search);
          for (const key in params) {
            if (Number.isNaN(parseInt(key))) {
              if (!params[key] && params[key] != "0") delete params[key];
            } else {
              if (params[key]) params[`custom[${key}]`] = params[key];
              delete params[key];
            }
          }
          this.tableLoading = true;
          const {data} = await Object(l["r"])(this.$qs.stringify(params));
          this.searchData = data.seachData;
          this.allow_resource_api = data.allow_resource_api;
          this.apiDtatusOptions = data.api_status;
          this.customerListTableData = data.list;
          this.levelOptions = data.level_search;
          this.levelLength = data.level_search.length;
          data.level_search.unshift({id: 999, level_name: this.$lang.all});
          this.total = data.total;
          this.btnLoading = false;
          this.tableLoading = false;
          const options = [];
          for (const key in data.search) options.push({label: data.search[key], value: key});
          this.searchOptions = options.reverse();
        },
        clearSearch: function () {
          "status" === this.searchSelect ? (this.searchStr = "", this.search.page = 1, this.search.limit = Number(localStorage.getItem("limit")) || 50, this.search.order = "id", this.search.sort = "DESC") : (this.search.page = 1, this.search.limit = Number(localStorage.getItem("limit")) || 50, this.search.order = "id", this.search.sort = "DESC"), this.search.username = void 0, this.search.companyname = void 0, this.search.email = void 0, this.search.phonenumber = void 0, this.search.status = void 0, this.search.qq = void 0;
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        goToAddCustomer: function () {
          this.$router.push("/customer-add");
        },
        async handleSizeChange() {
          this.search.page = 1;
          this.getData();
        },
        changeSort: function ({column, prop, order}) {
          const field = prop || column?.property;
          if (field === "amount_out") return;
          this.search.order = order ? field : "id";
          this.search.sort = order === "ascending" ? "ASC" : "DESC";
          this.search.page = 1;
          return this.getData();
        }
      },
      beforeDestroy: function () {
        this.$store.commit("searchQuery", {}), this.$store.commit("setAdFlag", !1);
      },
      watch: {
        vuexData: function (e) {
          this.adPageFlag = !0, this.customerListTableData = e.list, this.vuexTotal = e.total, this.btnLoading = !1, this.OriginalSearch = !1, this.first = !1, this.$store.commit("setAdFlag", !1);
        }
      },
      computed: {
        vuexData: function () {
          return this.$store.state.searchObj;
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getData();
      }
    },
    u = o,
    d = (a("f50d"), a("2877")),
    h = Object(d["a"])(u, r, n, !1, null, "3a7c7393", null);
  t["default"] = h.exports;
}
</script>

<style scoped data-scope="data-v-3a7c7393">
.indent2 {
  margin-left: 3px;
  vertical-align: middle;
  font-size: 17px;
}
.customerlist::v-deep .el-table td {
  height: 45px !important;
  padding: 0 !important;
}
.customerlist::v-deep .el-table .not_first_group td {
  padding: 0 !important;
}
.customerlist_header {
  width: -webkit-max-content;
  width: -moz-max-content;
  width: max-content;
}
.customerlist_header * {
  margin-right: 15px;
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
.api-open-status-1 {
  background: #35ba61;
}
.api-open-status-1,.api-open-status-2 {
  display: inline-block;
  color: #fff;
  font-size: 12px;
  padding: 0 5px;
  border-radius: 10px;
  margin-left: 5px;
  cursor: default;
}
.api-open-status-2 {
  background: #f20d0d;
}
</style>
