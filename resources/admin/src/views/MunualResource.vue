<script>
// Baseline module 7179 in js/MunualResource~e74b0f58.aacb3a4f.js:1:93
// Render 0 provenance: Vue compiler rejected template: duplicate attribute: v-if
export default function (e, t, r) {
  "use strict";

  r.r(t);
  // @include ./manual-resource/resource-search-render.js
        // @include ./manual-resource/resource-list-render.js
    s = [],
    i = (r("99af"), r("caad"), r("b0c0"), r("a9e3"), r("ac1f"), r("2532"), r("841c"), r("1276"), r("96cf"), r("1da1")),
    c = r("4e25"),
    o = r("dc57"),
    u = r("0aab"),
    l = r("bd52"),
    p = {
      components: {
        Reinstall: u["a"],
        Crackpass: l["a"]
      },
      metaInfo: {
        title: window.zjmf_cw_lang.manual_resources
      },
      data: function () {
        return {
          id: this.$route.query.id,
          tableLoading: !1,
          reinstallVis: !1,
          crackPassVis: !1,
          paymentOptions: [],
          typeSelectOption: [],
          statusSelectOption: [{
            id: 1,
            name: "待审核"
          }, {
            id: 2,
            name: "通过"
          }, {
            id: 3,
            name: "拒绝"
          }],
          accessTypeSelectOptions: [{
            id: 1,
            name: "余额"
          }, {
            id: 2,
            name: "仅记录"
          }, {
            id: 3,
            name: "流水支持"
          }],
          showSearchArea: !1,
          showSearchArea2: !1,
          search: {
            pid: void 0,
            in_ip: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            keyword: void 0
          },
          search2: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: void 0,
            sort: "desc",
            name: void 0,
            phone: void 0,
            type: void 0
          },
          labelWidth: window.document.body.clientWidth > 768 ? "155px" : null,
          activeName: "grouping",
          toData: [],
          dialogVis: !1,
          withdrawDepositVis: !1,
          isEdit: !1,
          isAdd: !1,
          isReject: !1,
          isPass: !1,
          tableData: [],
          tableData02: [],
          pageInfo: {
            total: 0
          },
          pageInfo2: {
            total: 0
          },
          formData: {},
          withdrawDepositData: {
            id: void 0,
            status: void 0,
            type: void 0,
            payment: void 0,
            trans_id: void 0,
            reason: void 0
          },
          defaultProps: {
            label: "name",
            children: "children"
          },
          rules: {
            affiliate_renew_type: [{
              required: !0,
              message: "请选择二次续费比例比例类型",
              trigger: "change"
            }],
            affiliate_type: [{
              required: !0,
              message: "请选择推介计划比例类型",
              trigger: "change"
            }],
            affiliate_reorder_type: [{
              required: !0,
              message: "请选择二次订单比例类型",
              trigger: "change"
            }]
          },
          accessOrRjectRules: {
            type: [{
              required: !0,
              message: "请选择通过类型",
              trigger: "change"
            }],
            payment: [{
              required: !0,
              message: "请选择支付方式",
              trigger: "change"
            }],
            trans_id: [{
              required: !0,
              message: "请填写付款流水号",
              trigger: "blur"
            }],
            reason: [{
              required: !0,
              message: "请填写驳回原因",
              trigger: "blur"
            }]
          },
          pidsOptions: [],
          btnLoading: !1
        };
      },
      beforeCreate: function () {
        a = this;
      },
      filters: {
        withdrawDepositDataFilter: function (e) {
          return 1 === e ? "提现的金额将添加到推介人的余额中。" : 2 === e ? "在此列表中记录，不会有任何的操作。" : 3 === e ? "审核后系统将添加一笔交易流水。" : void 0;
        },
        realClass: function (e) {
          return "on" === e ? "iconfont icon-kaiji green" : "off" === e ? "iconfont icon-guanji red" : "reboot" === e ? "iconfont icon-zhongqi orange" : "vnc" === e ? "iconfont icon-kongzhitai1 purple" : "reinstall" === e ? "iconfont icon-zhongzhuang green" : "crackPass" === e ? "iconfont icon-zu red" : void 0;
        },
        realLabel: function (e) {
          return "on" === e ? a.$lang.starting_up : "off" === e ? a.$lang.shutdown : "reboot" === e ? a.$lang.restart : "vnc" === e ? "VNC" : "reinstall" === e ? a.$lang.reinstall_the_system : "crackPass" === e ? a.$lang.cracking_password : void 0;
        }
      },
      methods: {
        // @include ./manual-resource/task-progress-and-operations.js
        // @include ./manual-resource/power-and-console.js
        // @include ./manual-resource/recovery-and-status.js
        // @include ./manual-resource/resource-and-supplier-actions.js
        // @include ./manual-resource/resource-list.js
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.$route.params.tabIndex && 2 === this.$route.params.tabIndex && (this.activeName = "ladder"), this.getData(this.search);
      },
      beforeDestroy: function () {
        for (var e = 0; e < this.tableData.length; e++) {
          var t = this.tableData[e];
          t.button.includes("reinstall") || t.button.includes("crackPass");
        }
      }
    },
    d = p,
    m = (r("71d4"), r("2877")),
    h = Object(m["a"])(d, n, s, !1, null, "1c20a84a", null);
  t["default"] = h.exports;
}
</script>

<style scoped data-scope="data-v-1c20a84a">
::v-deep,:after,:before {
  outline: none;
}
.curp {
  cursor: pointer;
}
.changeOriginal {
  font-size: 16px;
}
.green {
  color: #46be8a;
}
.red {
  color: #f96868;
}
.orange {
  color: #f2a654;
}
.cyan {
  color: #57c7d4;
}
.purple {
  color: #6116c0;
}
.blue {
  color: #62a8ea;
}
.copyIp {
  position: relative;
  top: 2px;
  margin-left: 10px;
}
.copyIp:hover {
  cursor: pointer;
}
::v-deep .el-form-item {
  margin-bottom: 15px !important;
}
.unit {
  display: inline-block;
  height: 36px;
  line-height: 36px;
}
.title {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  margin-bottom: 30px;
}
.limit {
  position: relative;
}
.limit .percentage {
  position: absolute;
  right: 15px;
  top: 50%;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  -webkit-user-select: none;
  -moz-user-select: none;
  -ms-user-select: none;
  user-select: none;
  cursor: text;
}
</style>
