<template>
<div class="sup">
  <div class="sup_left_main">
    <span class="sup_left_title">{{ $lang.the_available_document }}</span>
    <div class="sup_left">
      <el-tree :data="groupData.selectno" :props="defaultProps" default-expand-all="" @node-click="handleNodeClick">
        <span slot-scope="{ data: c }">
          <span v-if="0 === c.parentid">
            <span style="font-size: 14px; color: #333">{{ c.name }}</span>
          </span>
          <span v-else>
            <span class="left_file_name">{{ c.name }}</span>
          </span>
        </span>
      </el-tree>
    </div>
  </div>
  <span v-if="loading">
    <i class="el-icon-loading loadingIcon"></i>
  </span>
  <span v-else class="lrIcon">
    <i class="el-icon-arrow-left"></i>
    <i class="el-icon-arrow-right"></i>
  </span>
  <div class="sup_right_main">
    <span class="sup_left_title">{{ $lang.select_the_file }}</span>
    <div class="sup_right">
      <span v-if="!groupData.select.length" class="sup_right_empty">{{ $lang.no_data }}</span>
      <div class="right_list">
        <ul class="right_list_ul">
          <li v-for="(t, c) in groupData.select" :key="c" class="right_list_li" @click="delFile(t)">
            <span class="right_file_name">{{ t.title }}</span>
          </li>
        </ul>
      </div>
    </div>
  </div>
</div>
</template>

<script>
// Baseline module de58 in js/EditProduct~ca2dc83e.8e0820b5.js:1:156
export default function (e, t, r) {
  "use strict";

  r("a4d3"), r("e01a"), r("99af"), r("4de4"), r("4160"), r("b0c0"), r("a9e3"), r("b680"), r("d3b7"), r("ac1f"), r("6062"), r("8a79"), r("3ca3"), r("5319"), r("2ca0"), r("159b"), r("ddb0");
  var c = r("5530"),
    a = r("2909"),
    n = (r("96cf"), r("1da1")),
    i = r("6a8e"),
    o = r("f421"),
    u = r("33e2"),
    s = r("7ded"),
    d = __adminRender0,
    l = __adminStaticRenderFns0,
    // @include ./product-editor/product-downloads.js
    p = h,
    y = (r("60f6"), r("2877")),
    f = Object(y["a"])(p, d, l, !1, null, "73039d3c", null),
    m = f.exports,
    g = {
      inject: ["reload"],
      metaInfo: {
        title: window.zjmf_cw_lang.edit_commodity
      },
      components: {
        CatalogPublicationSettings: r("catalog-publication-settings").default,
        service: m
      },
      // @include ./product-editor/editor-state.js
      computed: {
        disablePayOntrialStatus: function () {
          return "normal" != this.savedApiType && (1 != this.zjmf_cw_license_type || !this.editProductFormData.upstream_ontrial_status);
        }
      },
      filters: {
        typeFilter: function (e) {
          switch (e) {
            case 1:
              return "下拉";
            case 2:
              return "单选";
            case 3:
              return "是否";
            case 4:
              return "数量";
            case 5:
              return "操作系统";
            case 6:
              return "cpu核心单选";
            case 7:
              return "cpu核心范围";
            case 8:
              return "内存单选";
            case 9:
              return "内存范围";
            case 10:
              return "带宽单选";
            case 11:
              return "带宽范围";
            case 12:
              return "数据中心";
            case 13:
              return "系统盘容量单选";
            case 14:
              return "系统盘容量范围";
            case 15:
              return "数量(阶段计费)";
            case 16:
              return "cpu核心范围(阶段计费)";
            case 17:
              return "内存范围(阶段计费)";
            case 18:
              return "带宽范围(阶段计费)";
            case 19:
              return "系统盘容量范围(阶段计费)";
            case 20:
              return "单选框-层级联动";
          }
        },
        openProRecommend: function (e) {
          return 0 === e ? "根据系统设置的推介比例进行提成。" : 1 === e ? "自定义设置该商品的推介提成比例。" : 2 === e ? "若不启用，则用户购买此商品后推荐人不会获得佣金。" : void 0;
        }
      },
      methods: {
        freeChange: function (e) {
          e || 0 != sessionStorage.getItem("zjmf_cw_license_type") || (this.editProductFormData.cancel_control = 1, this.$message.warning(this.$lang.free_version_this_feature_is_not_available));
        },
        getCommon: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, c;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(s["b"])();
                case 2:
                  r = t.sent, c = r.data, 200 !== c.status ? e.$message.error(c.msg) : void 0;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        onCopy: function (e) {
          this.$message({
            message: this.$lang.copy_success,
            type: "success"
          });
        },
        onError: function () {
          this.$message({
            message: this.$lang.copy_defeated,
            type: "error"
          });
        },
        // @include ./product-editor/pricing-plans.js
        getId: function () {
          this.productId = this.$route.query.id;
        },
        getTabName: function () {
          var e = window.sessionStorage.getItem("tabName");
          this.activeName = e || "details";
        },
        tabClick: function (e) {
          window.sessionStorage.setItem("tabName", e.name);
        },
        // @include ./product-editor/product-details.js
        // @include ./product-editor/supplier-and-module-settings.js
        // @include ./product-editor/save-product.js
        // @include ./product-editor/os-options.js
        cancelSubmit: function () {
          this.$refs.editProductFormRef.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        // @include ./product-editor/billing-cycle-changes.js
        // @include ./product-editor/configuration-groups.js
        getProductsList: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, c, a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return r = 1, c = e.$route.query.id, t.next = 4, Object(i["f"])(r, c);
                case 4:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message.error(n.msg), t.abrupt("return");
                case 9:
                  e.upgradepackagesOptions = n.client_groups;
                case 10:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getEmailList: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, c;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["c"])("product");
                case 2:
                  if (r = t.sent, c = r.data, 200 === c.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(c.msg), t.abrupt("return");
                case 7:
                  e.upgradeemailOptions = c.email, e.welcomeemailOptions = c.email;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      created: function () {
        var e = this;
        this.getId(), this.getData(), this.getProductsList(), this.getEmailList(), this.getCommon(), localStorage.removeItem("localProRatio"), this.zjmf_cw_license_type = sessionStorage.getItem("zjmf_cw_license_type"), 0 == this.zjmf_cw_license_type && this.$nextTick(function () {
          e.editProductFormData.clientscount_rule = 0, e.editProductFormData.pay_ontrial_num_rule = 0;
        });
      },
      mounted: function () {
        this.setRateNone();
      },
      watch: {
        pricePlan: function (e) {
          "close" === e && this.setRateNone();
        }
      },
      beforeRouteEnter: function (e, t, r) {
        r(function (e) {
          "configurableOption" === t.name && (e.activeName = "configuration"), localStorage.removeItem("priceTableData");
        });
      }
    };
  t["a"] = g;
}
</script>

<style scoped data-scope="data-v-73039d3c">
.sup_left_title {
  font-size: 14px;
  color: #2f54ea;
  margin-bottom: 20px;
}
::v-deep {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
::-webkit-scrollbar {
  width: 6px;
  height: 6px;
}
::-webkit-scrollbar-thumb {
  background-image: -webkit-gradient(linear,left bottom,left top,from(#ddd),to(#ddd));
  background-image: linear-gradient(0deg,#ddd 0,#ddd);
  -webkit-box-shadow: none;
}
::-webkit-scrollbar-track {
  border-radius: 10px;
  background-color: none;
  -webkit-box-shadow: none;
}
.sup {
  margin: 20px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  width: 720px;
  min-height: 490px;
  padding: 39px 60px 57px;
  -webkit-box-shadow: 0 4px 20px 2px #eef2f9;
  box-shadow: 0 4px 20px 2px #eef2f9;
  position: relative;
}
.sup::v-deep .el-tree-node__expand-icon.expanded {
  -webkit-transform: rotate(0deg);
  transform: rotate(0deg);
  -webkit-transition: all .2s;
  transition: all .2s;
}
.sup::v-deep .el-icon-caret-right:before {
  content: "\e791";
  font-size: 18px;
}
.sup::v-deep .el-tree-node__expand-icon.expanded.el-icon-caret-right:before {
  content: "\e790";
  font-size: 18px;
}
.sup::v-deep .el-tree {
  background-color: #f5f4f7;
  color: #999;
  margin-top: 20px;
  height: 327px;
  overflow-y: scroll;
}
.sup::v-deep .el-tree-node__content {
  padding-left: 0 !important;
}
.sup::v-deep .el-tree-node__content:hover {
  background-color: transparent;
  color: #2f54ea;
}
.sup .sup_left,.sup .sup_right {
  width: 270px;
  height: 360px;
  background-color: #f5f4f7;
  padding-bottom: 26px;
}
.sup .sup_left .left_file_name,.sup .sup_right .left_file_name {
  font-size: 12px;
}
.sup .sup_left .right_file_name,.sup .sup_right .right_file_name {
  display: inline-block;
  margin-left: 11px;
  text-indent: 20px;
}
.sup .sup_left .right_list_li:hover .right_file_name,.sup .sup_right .right_list_li:hover .right_file_name {
  -webkit-box-shadow: inset 2px 0 #2e53e9;
  box-shadow: inset 2px 0 #2e53e9;
  color: #2f54ea;
}
.sup .sup_left .right_list_ul,.sup .sup_right .right_list_ul {
  margin: 0;
  padding: 0;
  margin-top: 20px;
  list-style: none;
}
.sup .sup_left .right_list_ul .right_list_li,.sup .sup_right .right_list_ul .right_list_li {
  font-size: 12px;
  line-height: 26px;
  width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  cursor: pointer;
}
.sup .sup_right {
  overflow-y: scroll;
  position: relative;
}
.sup_right_main {
  margin-left: 49px;
}
.sup_left_main,.sup_right_main {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.loadingIcon,.lrIcon {
  position: absolute;
  left: 48%;
  top: 50%;
  -webkit-transform: translate(-50%,-50%);
  transform: translate(-50%,-50%);
}
.lrIcon {
  left: 49.5%;
}
.sup_right_empty {
  display: inline-block;
  position: absolute;
  left: 50%;
  top: 50%;
  -webkit-transform: translate(-50%,-50%);
  transform: translate(-50%,-50%);
}
</style>
