// Baseline module c9e0 in js/BusinessStatement~31ecd969.8107ebee.js:1:3555
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    l = (a("4160"), a("b0c0"), a("a9e3"), a("d3b7"), a("ac1f"), a("25f0"), a("841c"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    s = a("af9c"),
    i = a("19d6"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.deal_flow
      },
      filters: {
        typeFilter: function (e) {
          switch (e) {
            case "recharge":
              return "充值";
            case "host":
              return "产品";
            case "renew":
              return "续费";
            case "all":
              return "全部";
            case "combine":
              return "合并账单";
          }
        }
      },
      data: function () {
        return {
          price: "",
          flowloading: !1,
          searchArea: !1,
          flowArea: !1,
          tableLoading02: !1,
          tableLoading: !1,
          saleOptions: [],
          activeName: "",
          tableData: [],
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1,
          temp: {},
          dialogVisible: !1,
          summary: [],
          search: {
            username: "",
            sale_id: "",
            uid: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            show: void 0,
            description: void 0,
            trans_id: void 0,
            start_time: void 0,
            end_time: void 0,
            amount: void 0,
            gateway: void 0,
            type: ""
          },
          showOptions: [{
            label: this.$lang.payment_has_been_received,
            value: "amount_in"
          }, {
            label: this.$lang.payment_has_been_sent,
            value: "amount_out"
          }],
          paymentOptions: [],
          addformData: {
            refund: 0,
            uid: void 0,
            pay_time: null,
            description: void 0,
            trans_id: void 0,
            invoice_id: void 0,
            gateway: void 0,
            amount_in: 0,
            amount_out: 0,
            fees: 0,
            currency: void 0
          },
          addrules: {
            uid: [{
              required: !0,
              message: this.$lang.select_the_associated_user,
              trigger: "change"
            }],
            pay_time: [{
              required: !0,
              message: this.$lang.select_time,
              trigger: "change"
            }],
            description: [{
              required: !0,
              message: this.$lang.enter_describe,
              trigger: "change"
            }],
            trans_id: [],
            invoice_id: [],
            gateway: [],
            amount_in: [],
            amount_out: [],
            currency: [],
            fees: []
          },
          uidOptions: [],
          invoiceOptions: [],
          gatewayOptions: [],
          currencyOptions: [],
          editformData: {
            id: void 0,
            currency: 1,
            gateway: void 0,
            pay_time: null,
            amount_in: void 0,
            amount_out: void 0,
            fees: void 0,
            invoice_id: void 0
          },
          editrules: {
            id: [{
              required: !0,
              message: this.$lang.enter_running_water_id,
              trigger: "blur"
            }],
            currency: [],
            gateway: [],
            pay_time: [],
            amount_in: [],
            amount_out: [],
            fees: [],
            invoice_id: []
          },
          gatewayDiaOptions: [],
          btnLoading: !1,
          typeTabActive: "",
          typeOptions: [{
            label: this.$lang.all,
            value: ""
          }, {
            label: this.$lang.recharge,
            value: "recharge"
          }, {
            label: this.$lang.product,
            value: "host"
          }, {
            label: this.$lang.renew,
            value: "renew"
          }]
        };
      },
      methods: {
        tabsSearch: function (e) {
          window.cancel(), this.search.type = e.name, this.getTableData();
        },
        changeSearchArea: function () {
          this.flowArea = !1, this.searchArea = !this.searchArea;
        },
        changeFlowArea: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.flowloading = !0, t.next = 3, e.handleClick();
                case 3:
                  e.searchArea = !1, e.flowArea = !e.flowArea, e.flowloading = !1;
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        clearUid: function () {
          this.addformData.uid = "";
        },
        handleSelect: function (e) {
          "notFound" !== e.type && (this.addformData.username = e.username, this.addformData.uid = e.id);
        },
        querySearchAsync: function (e, t) {
          var a = this;
          return Object(l["a"])(regeneratorRuntime.mark(function r() {
            var n, l, i;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(s["f"])(e);
                case 2:
                  if (n = r.sent, l = n.data, 200 === l.status) {
                    r.next = 7;
                    break;
                  }
                  return a.$message.error(l.msg), r.abrupt("return");
                case 7:
                  l.data.length ? t(l.data) : (i = [{
                    username: a.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], t(i));
                case 8:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        getTableData: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.$urlUpdate(e.search, location.href, e.$route.query), e.tableLoading = !0, e.activeName = "", e.btnLoading = !0, e.tableLoading02 = !0, t.next = 7, Object(i["g"])(e.search);
                case 7:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 14;
                    break;
                  }
                  return e.$message.error(e.$lang.request_failed), t.abrupt("return", !1);
                case 14:
                  e.tableData = r.data, e.total = r.page.total, e.summary = e.objToArr(r.count), e.price = r.amount_in_totals;
                case 18:
                  e.btnLoading = !1, e.tableLoading = !1, e.tableLoading02 = !1;
                case 21:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        sortChange: function (e, t, a) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "AESC" : this.search.sort = "DESC", this.getTableData();
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        getPaymentData: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["f"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(r.msg), t.abrupt("return");
                case 7:
                  e.paymentOptions = r.gateway, e.saleOptions = r.salelist;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleClick: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["e"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(r.msg), t.abrupt("return");
                case 7:
                  e.gatewayOptions = r.data.gateways, e.currencyOptions = r.data.currency, e.addformData.currency = e.currencyOptions.length ? e.currencyOptions[0].code : void 0, e.addformData.pay_time = Number(new Date().getTime().toString().substr(0, 10) + "000");
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        userSelectChange: function (e) {
          var t = this;
          (this.uidOptions || []).forEach(function (a) {
            a.id === e && (t.invoiceOptions = a.invoices);
          });
        },
        handleDelete: function (e) {
          var t = this;
          return Object(l["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.$confirm(t.$lang.delete_flow_record_hint, t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(function () {
                    Object(i["b"])(e.id).then(function (e) {
                      200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.stream_has_been_deleted), t.getTableData());
                    });
                  }).catch(function () {});
                case 1:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        editStatement: function (e) {
          var t = this;
          return Object(l["a"])(regeneratorRuntime.mark(function a() {
            var r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.dialogVisible = !0, t.editformData.id = e.id, a.next = 4, Object(i["c"])(e.id);
                case 4:
                  r = a.sent, t.gatewayDiaOptions = r.data.gateway, t.invoiceOptions = r.data.invoices, r.data.list.pay_time = r.data.list.pay_time ? 1e3 * r.data.list.pay_time : new Date().getTime(), t.editformData = r.data.list;
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        resetSearchForm: function () {
          this.$refs.elForm.resetFields(), this.search.show = void 0;
        },
        addSubmitForm: function () {
          var e = this;
          this.$refs.addForm.validate(function () {
            var t = Object(l["a"])(regeneratorRuntime.mark(function t(a) {
              var r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    if (e.addformData.uid) {
                      t.next = 5;
                      break;
                    }
                    return e.$message.error(e.$lang.enter_associated_user), t.abrupt("return");
                  case 5:
                    return e.btnLoading = !0, t.next = 8, Object(i["a"])(e.addformData);
                  case 8:
                    r = t.sent, 200 === r.data.status ? (e.$message.success(r.data.msg), e.getTableData(), e.$refs.addForm.resetFields(), Object.assign(e.addformData, e.$options.data().addformData), e.$nextTick(function () {
                      e.$refs.addForm.clearValidate(), e.addformData.username = "";
                    })) : e.$message.error(r.data.msg), e.btnLoading = !1;
                  case 11:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.addForm.resetFields();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getTableData();
        },
        currentChange: function (e) {
          this.getTableData();
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.editForm.resetFields(), this.dialogVisible = !1;
        },
        close: function () {
          this.dialogVisible = !1, this.$emit("update:visible", !1);
        },
        handelConfirm: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.$refs.editForm.validate(function () {
                    var t = Object(l["a"])(regeneratorRuntime.mark(function t(a) {
                      var r;
                      return regeneratorRuntime.wrap(function (t) {
                        while (1) switch (t.prev = t.next) {
                          case 0:
                            if (a) {
                              t.next = 2;
                              break;
                            }
                            return t.abrupt("return", !1);
                          case 2:
                            return e.btnLoading = !0, t.next = 5, Object(i["d"])(e.editformData.id, e.editformData);
                          case 5:
                            r = t.sent, 200 !== r.data.status ? e.$message.error(r.data.msg) : (e.close(), e.$message.success(r.data.msg), e.summary = [], e.getTableData()), e.btnLoading = !1;
                          case 8:
                          case "end":
                            return t.stop();
                        }
                      }, t);
                    }));
                    return function (e) {
                      return t.apply(this, arguments);
                    };
                  }());
                case 1:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        objToArr: function (e) {
          var t = [];
          for (var a in e) {
            var r = {
              code: a,
              info: e[a]
            };
            t.push(r);
          }
          return t;
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getPaymentData(), this.getTableData();
      }
    },
    c = o,
    u = (a("10c2"), a("2877")),
    d = Object(u["a"])(c, r, n, !1, null, "4b621598", null);
  t["default"] = d.exports;
}
