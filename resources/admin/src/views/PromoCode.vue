<template>
<div class="promo">
  <h5 class="mt-0">{{ $lang.promo_code_tips }}&#32;<el-link type="primary" href="https://www.idcsmart.com/wiki_list/680.html" target="blank">{{ $lang.help_document }}</el-link></h5>
  <el-row>
    <el-col class="mb-10" :xs="24" :span="12">
      <el-button size="small" type="success" icon="el-icon-plus" @click="addPromo">{{ $lang.add_promotion_code }}</el-button>
    </el-col>
    <el-col class="mb-10 rbtn" :xs="24" :span="12">
      <el-radio-group size="small" @change="initPromo" v-model="type">
        <el-radio-button label="active">{{ $lang.active_offer_code }}</el-radio-button>
        <el-radio-button label="expired">{{ $lang.expired_offer_code }}</el-radio-button>
        <el-radio-button label="all">{{ $lang.all_offer_code }}</el-radio-button>
      </el-radio-group>
    </el-col>
  </el-row>
  <el-table class="mb-10" :data="frontEndPageChange" border="">
    <div slot="empty">
      <span v-if="!frontEndPageChange.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(frontEndPageChange.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" width="50" align="center"></el-table-column>
    <el-table-column prop="code" :label="$lang.promotion_code" width="100"></el-table-column>
    <el-table-column prop="type" :label="$lang.type" width="120">
      <template slot-scope="e">
        <span v-if='"percent" === e.row.type'>{{ $lang.percentage }}</span>
        <span v-if='"fixed" === e.row.type'>{{ $lang.fixed_amount }}</span>
        <span v-if='"override" === e.row.type'>{{ $lang.replacement_price }}</span>
        <span v-if='"free" === e.row.type'>{{ $lang.free_install }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="value" :label="$lang.value">
      <template slot-scope="{ row: n }">&#32;{{ "percent" === n.type ? n.value + "%" : n.value }}&#32;</template>
    </el-table-column>
    <el-table-column prop="recurring" :label="$lang.revolving_offer" width="100" align="center">
      <template slot-scope="e">
        <span v-if="1 === e.row.recurring">
          <i class="el-icon-circle-check yes-icon"></i>
        </span>
        <span v-if="0 === e.row.recurring">
          <i class="el-icon-circle-check no-icon"></i>
        </span>
      </template>
    </el-table-column>
    <el-table-column prop="used" :label="$lang.used_time_maximun" width="200" align="center">
      <template slot-scope="e">&#32;{{ e.row.used }} / {{ e.row.max_times }}&#32;</template>
    </el-table-column>
    <el-table-column prop="start_time" :label="$lang.start_time" width="135" align="center"></el-table-column>
    <el-table-column prop="expiration_time" :label="$lang.failure_time" width="135" align="center"></el-table-column>
    <el-table-column :label="$lang.operation" width="230" align="center">
      <template slot-scope="e">
        <el-button class="span-warning" size="small" type="text" icon="el-icon-time" @click="expiresNowPromo(e.row)">{{ $lang.expires_immediately }}&#32;</el-button>
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editPromo(e.row)">&#32;{{ $lang.edit }}&#32;</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deletePromo(e.row)">&#32;{{ $lang.delete }}&#32;</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="z-pagination" :current-page="paginationOptions.currentPage" :page-size="paginationOptions.pageSize" :page-sizes="paginationOptions.pageSizes" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handlePageChange"></el-pagination>
</div>
</template>

<script>
// Baseline module 729a in js/PromoCode~31ecd969.e1e975e9.js:1:90
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    o = __adminStaticRenderFns0,
    r = (n("fb6a"), n("a9e3"), n("96cf"), n("1da1")),
    i = n("f235"),
    l = {
      inject: ["reload"],
      metaInfo: {
        title: window.zjmf_cw_lang.promotion_code
      },
      data: function () {
        return {
          tableLoading: !1,
          tableData: [],
          total: 0,
          paginationOptions: {
            currentPage: 1,
            pageSize: Number(localStorage.getItem("limit")) || 50,
            pageSizes: [10, 15, 20, 25, 50]
          },
          type: "active"
        };
      },
      methods: {
        handleSizeChange: function (t) {
          this.paginationOptions.pageSize = t;
        },
        handlePageChange: function (t) {
          this.paginationOptions.currentPage = t;
        },
        initPromo: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(i["h"])({
                    type: t.type
                  });
                case 3:
                  if (n = e.sent, 200 === n.data.status) {
                    e.next = 8;
                    break;
                  }
                  return t.$message.error(t.$lang.there_an_error), t.tableLoading = !1, e.abrupt("return");
                case 8:
                  t.tableLoading = !1, t.tableData = n.data.data, t.total = n.data.data.length;
                case 11:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        addPromo: function () {
          this.$router.push({
            name: "promoCodeAdd"
          });
        },
        expiresNowPromo: function (t) {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function n() {
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  e.$confirm(e.$lang.offer_code_tips_title, e.$lang.hint, {
                    confirmButtonText: e.$lang.confirm,
                    cancelButtonText: e.$lang.cancel,
                    type: "warning"
                  }).then(function () {
                    Object(i["f"])(t.id).then(function (t) {
                      200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(e.$lang.offer_code_tips_text), e.initPromo());
                    });
                  }).catch(function () {});
                case 1:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        editPromo: function (t) {
          this.$router.push({
            name: "promoCodeAdd",
            query: {
              id: t.id
            }
          });
        },
        deletePromo: function (t) {
          var e = this;
          this.$confirm(this.$lang.offer_code_del_tips_title, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(i["c"])(t.id).then(function (t) {
              200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(e.$lang.offer_code_del_tips_text), e.initPromo());
            });
          }).catch(function () {});
        }
      },
      created: function () {
        this.initPromo();
      },
      computed: {
        frontEndPageChange: function () {
          var t = (this.paginationOptions.currentPage - 1) * this.paginationOptions.pageSize,
            e = this.paginationOptions.currentPage * this.paginationOptions.pageSize;
          return this.tableData.slice(t, e);
        }
      }
    },
    s = l,
    c = (n("ff51"), n("2877")),
    u = Object(c["a"])(s, a, o, !1, null, "3e8f66f4", null);
  e["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-3e8f66f4">
.promo::v-deep .el-radio-button__inner {
  padding: 12px 7px;
}
@media screen and (min-width:768px) {
  .rbtn {
    text-align: right;
  }
}
</style>
