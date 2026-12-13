// Baseline module 6012c in js/orderManagementList~31ecd969.32f8c6b4.js:1:393
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = __adminRender1,
    i = __adminStaticRenderFns1,
    l = (a("c740"), a("b0c0"), a("a9e3"), a("ac1f"), a("841c"), a("4c53"), a("96cf"), a("1da1")),
    s = a("db75"),
    u = {
      data: function () {
        var e = this,
          t = function (t, a, r) {
            a > e.diff_amount && r(new Error("可退款金额不足")), r();
          };
        return {
          uploadAction: this.$baseUrl + "/agent/upload",
          showSearchArea: !1,
          orderStatus: [],
          orderType: [],
          supplier: [],
          searchTime: [],
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            type: "order_type",
            id: void 0,
            name: void 0,
            order_status: void 0,
            order_type: void 0,
            amount: void 0,
            supplier: void 0,
            start_time: void 0,
            end_time: void 0
          },
          searchOptions: [{
            label: "全部",
            value: "all"
          }],
          tableList: [],
          tableLoading: !1,
          total: 0,
          DialogVisiable: !1,
          formData: {
            invoiceid: void 0,
            orderNum: void 0,
            name: void 0,
            amount: void 0,
            subtotal: void 0,
            refundReason: void 0,
            applyReason: void 0,
            agent_img: []
          },
          rules: {
            amount: [{
              required: !0,
              message: "请输入退款金额",
              trigger: "blur"
            }, {
              validator: t,
              trigger: "blur"
            }],
            refundReason: [{
              required: !0,
              message: "请输入退款原因",
              trigger: "blur"
            }],
            applyReason: [{
              required: !0,
              message: "请输入售后原因",
              trigger: "blur"
            }]
          },
          diff_amount: 0,
          DialogVisiableTwo: !1,
          btnloding: !1,
          evaluationDialogVisible: !1,
          evaluationForm: {
            supplier_username: void 0,
            id: void 0,
            content: void 0,
            type: void 0,
            score: void 0,
            netword_score: void 0,
            hardware_score: void 0,
            img: []
          },
          evaluateReles: {
            content: [{
              required: !0,
              message: "请输入评价内容",
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: "请选择评价",
              trigger: "change"
            }],
            score: [{
              required: !0,
              message: "请选择综合评价",
              trigger: "change"
            }],
            netword_score: [{
              required: !0,
              message: "请选择网络质量评价",
              trigger: "change"
            }],
            hardware_score: [{
              required: !0,
              message: "请选择硬件年限评价",
              trigger: "change"
            }]
          }
        };
      },
      mounted: function () {
        this.getData(!0), this.getSearchStatus();
      },
      methods: {
        handleDelete: function () {
          this.search.id = void 0, this.search.name = void 0, this.search.order_status = void 0, this.search.order_type = void 0, this.search.amount = void 0, this.search.supplier = void 0, this.search.start_time = void 0, this.search.end_time = void 0, this.searchTime = [];
        },
        handleSearch: function () {
          for (var e in this.search) this.search[e] || (this.search[e] = void 0);
          this.getData();
        },
        dateSelectChange: function (e) {
          e ? (this.search.start_time = e[0] / 1e3, this.search.end_time = e[1] / 1e3) : (this.search.start_time = void 0, this.search.end_time = void 0);
        },
        getSearchStatus: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(s["v"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", e.$message.error(r.msg));
                case 6:
                  e.orderStatus = r.data.order_status, e.orderType = r.data.order_type, e.supplier = r.data.supplier;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        revoke: function (e) {
          var t = this;
          this.$confirm("是否撤销申请", this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(s["x"])({
              id: e.id
            }).then(function (e) {
              200 == e.data.status ? (t.$message.success(e.data.msg), t.getData()) : t.$message.error(e.data.msg);
            });
          });
        },
        handleUploadRemovAgent: function (e) {
          if (200 !== e.response.status) return this.$message.error(e.msg);
          this.$delete(this.formData.agent_img, this.formData.agent_img.findIndex(function (t) {
            return t == e.response.savename;
          }));
        },
        handleUploadSuccessAgent: function (e) {
          if (200 !== e.status) return this.$message.error(e.msg);
          this.formData.agent_img.push(e.savename);
        },
        submitFormTwo: function () {
          var e = this,
            t = {
              orderid: this.formData.orderNum,
              reason: this.formData.applyReason,
              agent_img: this.formData.agent_img
            };
          this.$refs.interventionForm.validate(function () {
            var a = Object(l["a"])(regeneratorRuntime.mark(function a(r) {
              var n, o;
              return regeneratorRuntime.wrap(function (a) {
                while (1) switch (a.prev = a.next) {
                  case 0:
                    if (!r) {
                      a.next = 15;
                      break;
                    }
                    return e.btnloding = !0, a.next = 4, Object(s["b"])(t);
                  case 4:
                    if (n = a.sent, o = n.data, e.btnloding = !1, 200 != o.status) {
                      a.next = 14;
                      break;
                    }
                    e.$message.success(o.msg), e.$refs.afterUpload.clearFiles(), e.DialogVisiableTwo = !1, e.getData(), a.next = 15;
                    break;
                  case 14:
                    return a.abrupt("return", e.$message.error(o.msg));
                  case 15:
                  case "end":
                    return a.stop();
                }
              }, a);
            }));
            return function (e) {
              return a.apply(this, arguments);
            };
          }());
        },
        applyAftersale: function (e) {
          this.formData.orderNum = e.id, this.formData.name = e.name, this.DialogVisiableTwo = !0;
        },
        submitForm: function () {
          var e = this,
            t = {
              invoiceid: this.formData.invoiceid,
              amount: this.formData.amount,
              subtotal: this.formData.subtotal,
              refund_reason: this.formData.refundReason
            };
          this.$refs.refundForm.validate(function () {
            var a = Object(l["a"])(regeneratorRuntime.mark(function a(r) {
              var n, o;
              return regeneratorRuntime.wrap(function (a) {
                while (1) switch (a.prev = a.next) {
                  case 0:
                    if (!r) {
                      a.next = 14;
                      break;
                    }
                    return e.btnloding = !0, a.next = 4, Object(s["o"])(t);
                  case 4:
                    if (n = a.sent, o = n.data, e.btnloding = !1, 200 != o.status) {
                      a.next = 13;
                      break;
                    }
                    e.$message.success(o.msg), e.DialogVisiable = !1, e.getData(), a.next = 14;
                    break;
                  case 13:
                    return a.abrupt("return", e.$message.error(o.msg));
                  case 14:
                  case "end":
                    return a.stop();
                }
              }, a);
            }));
            return function (e) {
              return a.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.formData = {
            orderNum: "",
            name: "",
            invoiceid: void 0,
            subtotal: void 0,
            amount: void 0,
            refundReason: "",
            applyReason: ""
          }, this.diff_amount = 0, this.$valIsNull(this.evaluationForm.img) || this.$refs.afterUpload.clearFiles(), this.$refs.refundForm && this.$refs.refundForm.resetFields(), this.$refs.interventionForm && this.$refs.interventionForm.resetFields();
        },
        refund: function (e) {
          this.formData.invoiceid = e.invoiceid, this.formData.name = e.name, this.formData.amount = Number(e.sub), this.formData.subtotal = Number(e.sub), this.diff_amount = Number(e.sub), this.DialogVisiable = !0;
        },
        getData: function (e) {
          var t = this;
          return Object(l["a"])(regeneratorRuntime.mark(function a() {
            var r, n, o;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.tableLoading = !0, a.next = 3, Object(s["e"])(t.search);
                case 3:
                  if (r = a.sent, n = r.data, 200 === n.status) {
                    if (t.tableList = n.data.rows, t.total = n.data.count, t.tableLoading = !1, e) for (o in n.data.type) "all" != o && t.searchOptions.push({
                      label: n.data.type[o],
                      value: o
                    });
                  } else t.tableLoading = !1, t.$message.error(n.msg);
                case 6:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getData();
        },
        handleIsEvaluation: function (e) {
          this.evaluationForm.id = e.invoiceid, this.evaluationForm.supplier_username = e.supplier_username, this.evaluationDialogVisible = !0;
        },
        handleUploadSuccessEvaluate: function (e) {
          if (200 !== e.status) return this.$message.error(data.msg);
          this.evaluationForm.img.push(e.savename);
        },
        handleUploadRemovEvaluate: function (e) {
          if (200 !== e.response.status) return this.$message.error("移除图片有误");
          this.$delete(this.evaluationForm.img, this.evaluationForm.img.findIndex(function (t) {
            return t == e.response.savename;
          }));
        },
        handleEvaluation: function (e) {
          var t = this;
          this.$refs[e].validate(function () {
            var e = Object(l["a"])(regeneratorRuntime.mark(function e(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (!a) {
                      e.next = 14;
                      break;
                    }
                    return delete t.evaluationForm.supplier_username, e.next = 4, Object(s["j"])(t.evaluationForm);
                  case 4:
                    if (r = e.sent, n = r.data, 200 === n.status) {
                      e.next = 8;
                      break;
                    }
                    return e.abrupt("return", t.$message.error(n.msg));
                  case 8:
                    t.$message.success(n.msg), t.getData(), t.$refs.evaluateUpload.clearFiles(), t.evaluationDialogVisible = !1, e.next = 15;
                    break;
                  case 14:
                    return e.abrupt("return", !1);
                  case 15:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        handleEvaluateDialogVisibleClosed: function (e) {
          this.evaluationForm.id = void 0, this.evaluationForm.supplier_username = void 0, this.evaluationForm.content = void 0, this.evaluationForm.type = void 0, this.evaluationForm.score = void 0, this.evaluationForm.netword_score = void 0, this.evaluationForm.hardware_score = void 0, this.evaluationForm.img = [], this.$refs.evaluateUpload.clearFiles(), this.$refs[e].resetFields();
        }
      }
    },
    c = u,
    d = (a("bf7b"), a("2877")),
    m = Object(d["a"])(c, o, i, !1, null, "5ef01862", null),
    p = m.exports,
    f = __adminRender2,
    v = __adminStaticRenderFns2,
    h = {
      name: "RenewOrder",
      components: {},
      prop: {},
      data: function () {
        return {
          uploadAction: this.$baseUrl + "/agent/upload",
          evaluationDialogVisible: !1,
          showSearchArea: !1,
          tableLoading: !1,
          searchTime: [],
          formData: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            type: "order_type",
            id: void 0,
            name: void 0,
            order_status: void 0,
            order_type: void 0,
            amount: void 0,
            supplier: void 0,
            start_time: void 0,
            end_time: void 0
          },
          total: 0,
          tableData: [],
          supplier: [],
          evaluationForm: {
            supplier_username: void 0,
            id: void 0,
            content: void 0,
            type: void 0,
            score: void 0,
            netword_score: void 0,
            hardware_score: void 0,
            img: []
          },
          evaluateReles: {
            content: [{
              required: !0,
              message: "请输入评价内容",
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: "请选择评价",
              trigger: "change"
            }],
            score: [{
              required: !0,
              message: "请选择综合评价",
              trigger: "change"
            }],
            netword_score: [{
              required: !0,
              message: "请选择网络质量评价",
              trigger: "change"
            }],
            hardware_score: [{
              required: !0,
              message: "请选择硬件年限评价",
              trigger: "change"
            }]
          }
        };
      },
      created: function () {
        this.getData();
      },
      mounted: function () {},
      computed: {},
      methods: {
        getData: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(s["q"])(e.formData);
                case 3:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 7;
                    break;
                  }
                  return t.abrupt("return", e.$message.error(r.msg));
                case 7:
                  e.tableData = r.data.rows, e.total = r.data.count, e.tableLoading = !1;
                case 10:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getRenewSearchData: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(s["r"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", e.$message.error(r.msg));
                case 6:
                  e.supplier = r.data.supplier;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleCurrentChange: function (e) {
          this.formData.page = e, this.getData();
        },
        handleSizeChange: function (e) {
          this.formData.limit = e, this.getData();
        },
        searchHandeClick: function () {},
        handleSearch: function () {
          for (var e in this.formData) this.formData[e] || (this.formData[e] = void 0);
          this.getData();
        },
        dateSelectChange: function (e) {
          e ? (this.formData.start_time = e[0] / 1e3, this.formData.end_time = e[1] / 1e3) : (this.formData.start_time = void 0, this.formData.end_time = void 0);
        },
        handleDelete: function () {
          this.formData.id = void 0, this.formData.name = void 0, this.formData.order_status = void 0, this.formData.order_type = void 0, this.formData.amount = void 0, this.formData.supplier = void 0, this.formData.start_time = void 0, this.formData.end_time = void 0, this.searchTime = [], this.getData();
        },
        handleIsEvaluation: function (e) {
          this.evaluationForm.id = e.id, this.evaluationForm.supplier_username = e.supplier_username, this.evaluationDialogVisible = !0;
        },
        handleUploadSuccessEvaluate: function (e) {
          if (200 !== e.status) return this.$message.error(data.msg);
          this.evaluationForm.img.push(e.savename);
        },
        handleUploadRemovEvaluate: function (e) {
          if (200 !== e.response.status) return this.$message.error("移除图片有误");
          this.$delete(this.evaluationForm.img, this.evaluationForm.img.findIndex(function (t) {
            return t == e.response.savename;
          }));
        },
        handleEvaluation: function (e) {
          var t = this;
          this.$refs[e].validate(function () {
            var e = Object(l["a"])(regeneratorRuntime.mark(function e(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (!a) {
                      e.next = 14;
                      break;
                    }
                    return delete t.evaluationForm.supplier_username, e.next = 4, Object(s["j"])(t.evaluationForm);
                  case 4:
                    if (r = e.sent, n = r.data, 200 === n.status) {
                      e.next = 8;
                      break;
                    }
                    return e.abrupt("return", t.$message.error(n.msg));
                  case 8:
                    t.$message.success(n.msg), t.getData(), t.$refs.evaluateUpload.clearFiles(), t.evaluationDialogVisible = !1, e.next = 15;
                    break;
                  case 14:
                    return e.abrupt("return", !1);
                  case 15:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        handleEvaluateDialogVisibleClosed: function (e) {
          this.evaluationForm.id = void 0, this.evaluationForm.supplier_username = void 0, this.evaluationForm.content = void 0, this.evaluationForm.type = void 0, this.evaluationForm.score = void 0, this.evaluationForm.netword_score = void 0, this.evaluationForm.hardware_score = void 0, this.evaluationForm.img = [], this.$refs.evaluateUpload.clearFiles(), this.$refs[e].resetFields();
        }
      }
    },
    g = h,
    b = (a("996a"), Object(d["a"])(g, f, v, !1, null, "06b441b3", null)),
    _ = b.exports,
    w = {
      name: "Orede",
      components: {
        OrderDetail: p,
        RenewOrder: _
      },
      data: function () {
        return {
          activeName: "first"
        };
      },
      mounted: function () {},
      methods: {}
    },
    y = w,
    D = Object(d["a"])(y, r, n, !1, null, "6ba261e4", null);
  t["default"] = D.exports;
}
