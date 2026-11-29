<script>
// Baseline module 29d6 in js/commodityManagement~31ecd969.d223acdd.js:1:460
// Render 0 provenance: Recompiled render differs from baseline at component.render[3][1].elements[3][4]
export default function (t, e, r) {
  "use strict";

  r.r(e);
  var n = function () {
      var t = this,
        e = t.$createElement,
        r = t._self._c || e;
      return r("div", [r("h2", [t._v("商品管理")]), r("div", [r("el-row", [r("el-col", {
        attrs: {
          sm: 24,
          md: 12
        }
      }, [r("el-button", {
        attrs: {
          size: "small",
          type: "success",
          icon: "el-icon-circle-plus-outline"
        },
        on: {
          click: function (e) {
            t.addGroupDialogVisible = !t.addGroupDialogVisible;
          }
        }
      }, [t._v("新增分组")]), r("el-button", {
        attrs: {
          size: "small",
          type: "primary",
          icon: "el-icon-plus"
        },
        on: {
          click: function (e) {
            return t.$router.push("resource-pool-shop");
          }
        }
      }, [t._v("代理商品")])], 1), r("el-col", {
        attrs: {
          sm: 24,
          md: 12
        }
      }, [r("div", {
        staticClass: "search_div"
      }, [r("el-input", {
        staticClass: "mr-10",
        staticStyle: {
          width: "200px"
        },
        attrs: {
          size: "small",
          placeholder: t.$lang.please_enter_product_keyword
        },
        nativeOn: {
          keyup: function (e) {
            return !e.type.indexOf("key") && t._k(e.keyCode, "enter", 13, e.key, "Enter") ? null : t.getData(e);
          }
        },
        model: {
          value: t.search.keywords,
          callback: function (e) {
            t.$set(t.search, "keywords", e);
          },
          expression: "search.keywords"
        }
      }), r("el-button", {
        attrs: {
          size: "small",
          icon: "el-icon-search",
          type: "primary"
        },
        on: {
          click: t.getData
        }
      }, [t._v("搜索")])], 1)])], 1)], 1), r("el-table", {
        staticClass: "mt-20",
        attrs: {
          data: t.tableList,
          border: "",
          "row-key": "guid",
          "expand-row-keys": t.expandRows
        }
      }, [r("div", {
        attrs: {
          slot: "empty"
        },
        slot: "empty"
      }, [!t.tableList.length && t.tableLoading ? r("span", [r("i", {
        staticClass: "el-icon-loading"
      }), t._v(" " + t._s(t.$lang.loading) + " ... ")]) : t._e(), t.tableList.length || t.tableLoading ? t._e() : r("span", [t._v(t._s(t.$lang.no_data))])]), r("el-table-column", {
        attrs: {
          prop: "name",
          label: t.$lang.commodity_name,
          "min-width": "180"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [n.groups || n.products ? r("span", [n.groups ? r("span", {
              style: {
                color: "#2c67ee"
              }
            }, [t._v(t._s(n.name))]) : t._e(), n.products ? r("span", {
              style: {
                color: "#333"
              }
            }, [t._v(t._s(n.name) + t._s(n.hidden ? t.$lang.conceal_two : ""))]) : t._e()]) : r("span", {
              staticClass: "color-999"
            }, [r("span", {
              staticClass: "mr-10 row_hover",
              staticStyle: {
                display: "inline-block",
                width: "2px",
                height: "2px",
                background: "#999999",
                "margin-bottom": "3px"
              }
            }), r("span", [t._v(t._s(n.name))])])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "billingcycle_zh",
          label: t.$lang.pricing,
          width: "100",
          align: "center"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [r("span", [t._v(t._s("free" != n.billingcycle && "onetime" != n.billingcycle && n.billingcycle ? t.$lang.period : n.billingcycle_zh))])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "list",
          label: t.$lang.inventory_local_upstream,
          align: "center"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [0 != n.qty || 0 != n.upstream_qty ? [r("span", [t._v(t._s(n.qty) + " "), n.qty >= 0 ? r("span", [t._v("/")]) : t._e(), t._v(" " + t._s(n.upstream_qty))])] : t._e()];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "list",
          label: t.$lang.available_total_quantity,
          align: "center"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [r("span", [t._v(t._s(n.host_active) + " "), n.host_active >= 0 ? r("span", [t._v("/")]) : t._e(), t._v(" " + t._s(n.host_count) + " ")])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "list",
          label: t.$lang.supplier,
          align: "center"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [r("span", [t._v(t._s(n.server_name))])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          label: "成本"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [r("el-popover", {
              attrs: {
                placement: "top-start",
                trigger: "hover"
              }
            }, [r("div", [r("p", {
              staticStyle: {
                margin: "0"
              }
            }, [t._v("相对汇率:"), r("span", {
              staticClass: "ml-5",
              staticStyle: {
                "font-weight": "bold"
              }
            }, [t._v(t._s(Number(n.current_rate).toFixed(4)))])]), r("p", {
              staticStyle: {
                margin: "0"
              }
            }, [t._v("资源池价格: "), r("span", {
              staticClass: "ml-5",
              staticStyle: {
                "font-weight": "bold"
              }
            }, [t._v(t._s(n.resource_price))])])]), r("span", {
              attrs: {
                slot: "reference"
              },
              slot: "reference"
            }, [n.product_count ? r("span", [t._v(t._s(t.prefix))]) : t._e(), t._v(t._s(n.product_count))])])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          label: "售价"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [n.product_price ? r("span", [t._v(t._s(t.prefix))]) : t._e(), t._v(t._s(n.product_price) + " ")];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "list",
          label: t.$lang.profit,
          align: "center"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [n.profit ? r("span", [t._v(t._s(t.prefix) + t._s(n.profit))]) : t._e()];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          label: t.$lang.operation,
          width: "180"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [n.groups || n.products ? t._e() : [r("router-link", {
              staticClass: "mr-10",
              staticStyle: {
                color: "#2c67ee"
              },
              attrs: {
                to: {
                  path: "/edit-product",
                  query: {
                    id: n.id,
                    prePage: n.type
                  }
                }
              }
            }, [t._v(t._s(t.$lang.edit))]), r("el-button", {
              staticStyle: {
                color: "#ee5186"
              },
              attrs: {
                size: "small",
                type: "text"
              },
              on: {
                click: function (e) {
                  return t.deleteProduct(n.id);
                }
              }
            }, [t._v(t._s(t.$lang.delete))])]];
          }
        }])
      })], 1), r("el-dialog", {
        attrs: {
          title: "代理商品信息",
          visible: t.DialogVisiable,
          width: "700px"
        },
        on: {
          "update:visible": function (e) {
            t.DialogVisiable = e;
          },
          closed: t.resetForm
        }
      }, [t._e(), r("div", [r("el-table", {
        attrs: {
          data: t.agentTableList,
          border: ""
        }
      }, [r("el-table-column", {
        attrs: {
          prop: "list",
          label: "店铺名称",
          align: "center"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [r("span", [t._v(t._s(n.server_name))])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "list",
          label: "商品名称",
          align: "center"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [r("span", [t._v(t._s(n.server_name))])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "list",
          label: "利润比例（%）",
          align: "center"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [n.input ? t._e() : r("span", [t._v(t._s(n.name))]), n.input ? r("el-input", {
              style: {
                width: "70%"
              },
              attrs: {
                size: "small"
              },
              model: {
                value: n.name,
                callback: function (e) {
                  t.$set(n, "name", t._n(e));
                },
                expression: "row.name"
              }
            }) : t._e(), n.input ? t._e() : r("i", {
              staticClass: "el-icon-edit fr cursor-pointer",
              staticStyle: {
                "line-height": "17px"
              },
              on: {
                click: function (t) {
                  n.input = !0;
                }
              }
            }), n.input && !n.loading ? r("i", {
              staticClass: "el-icon-check fr cursor-pointer",
              staticStyle: {
                "line-height": "28px"
              },
              on: {
                click: function (e) {
                  return t.editProfit(n);
                }
              }
            }) : t._e(), n.input && n.loading ? r("i", {
              staticClass: "el-icon-loading fr",
              staticStyle: {
                "line-height": "28px"
              }
            }) : t._e()];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "list",
          label: "本地名称",
          align: "center"
        },
        scopedSlots: t._u([{
          key: "default",
          fn: function (e) {
            var n = e.row;
            return [r("span", [t._v(t._s(n.name2))])];
          }
        }])
      })], 1)], 1), r("div", {
        staticClass: "dialog-footer",
        attrs: {
          slot: "footer"
        },
        slot: "footer"
      }, [r("el-button", {
        attrs: {
          size: "small"
        },
        on: {
          click: function (e) {
            t.DialogVisiable = !1;
          }
        }
      }, [t._v("取消")]), r("el-button", {
        attrs: {
          size: "small",
          type: "primary",
          loading: t.btnloding
        },
        on: {
          click: t.submitForm
        }
      }, [t._v("确定")])], 1)], 1), r("el-dialog", {
        attrs: {
          title: "新增分组",
          visible: t.addGroupDialogVisible,
          "append-to-body": !0
        },
        on: {
          "update:visible": function (e) {
            t.addGroupDialogVisible = e;
          },
          open: t.getGroupDialogData,
          closed: function (e) {
            return t.addGroupClose("addGroupFormRef");
          }
        }
      }, [r("el-form", {
        ref: "addGroupFormRef",
        attrs: {
          model: t.addGroupForm,
          "label-width": "auto",
          rules: t.addGroupRules
        }
      }, [r("el-form-item", {
        attrs: {
          label: "分组类型"
        }
      }, [r("el-radio-group", {
        attrs: {
          size: "small"
        },
        model: {
          value: t.createType,
          callback: function (e) {
            t.createType = e;
          },
          expression: "createType"
        }
      }, [r("el-radio", {
        attrs: {
          label: "1"
        }
      }, [t._v("商品分组")]), r("el-radio", {
        attrs: {
          label: "2"
        }
      }, [t._v("一级分组")])], 1)], 1), "1" === t.createType ? r("div", [r("el-form-item", {
        attrs: {
          label: "一级分组",
          prop: "gid",
          placeholder: "请选择分组"
        }
      }, [r("el-select", {
        attrs: {
          size: "small"
        },
        model: {
          value: t.addGroupForm.gid,
          callback: function (e) {
            t.$set(t.addGroupForm, "gid", e);
          },
          expression: "addGroupForm.gid"
        }
      }, t._l(t.resourceFirstGroups, function (t, e) {
        return r("el-option", {
          key: "firstgroup" + e,
          attrs: {
            value: t.id,
            label: t.name
          }
        });
      }), 1)], 1), r("el-form-item", {
        ref: "nameFormItem",
        attrs: {
          label: "商品组名称",
          prop: "name"
        }
      }, [r("el-input", {
        attrs: {
          size: "small",
          placeholder: "请输入商品组名称"
        },
        model: {
          value: t.addGroupForm.name,
          callback: function (e) {
            t.$set(t.addGroupForm, "name", e);
          },
          expression: "addGroupForm.name"
        }
      })], 1), r("el-form-item", {
        ref: "headlineFormItem",
        attrs: {
          label: "商品组标题",
          prop: "headline"
        }
      }, [r("el-input", {
        attrs: {
          size: "small",
          placeholder: "例如：选择您的完美的计划"
        },
        model: {
          value: t.addGroupForm.headline,
          callback: function (e) {
            t.$set(t.addGroupForm, "headline", e);
          },
          expression: "addGroupForm.headline"
        }
      })], 1), r("el-form-item", {
        ref: "taglineFormItem",
        attrs: {
          label: "商品组标语",
          prop: "tagline"
        }
      }, [r("el-input", {
        attrs: {
          size: "small",
          placeholder: "例如：凭我们30天退款保证，您千万不要错过！"
        },
        model: {
          value: t.addGroupForm.tagline,
          callback: function (e) {
            t.$set(t.addGroupForm, "tagline", e);
          },
          expression: "addGroupForm.tagline"
        }
      })], 1), r("el-form-item", {
        attrs: {
          label: "访问别名",
          prop: "bm"
        }
      }, [r("el-col", {
        attrs: {
          span: 22
        }
      }, [r("span", [t._v(" " + t._s(t.getUrl))]), r("el-input", {
        style: {
          width: "250px"
        },
        attrs: {
          size: "small",
          placeholder: "请输入访问别名",
          clearable: ""
        },
        on: {
          blur: t.bmVerify
        },
        model: {
          value: t.addGroupForm.alias,
          callback: function (e) {
            t.$set(t.addGroupForm, "alias", e);
          },
          expression: "addGroupForm.alias"
        }
      }), r("span", {
        staticClass: "ml-10"
      }, [t.bmVerifyLoding ? r("i", {
        staticClass: "el-icon-loading"
      }) : t._e(), this.addGroupForm.alias && !t.bmVerifyLoding && 1 === t.isUsed ? r("el-tooltip", {
        attrs: {
          effect: "light",
          content: "别名可用",
          placement: "right"
        }
      }, [r("i", {
        staticClass: "el-icon-circle-check yes-icon"
      })]) : t._e(), this.addGroupForm.alias && !t.bmVerifyLoding && 0 === t.isUsed ? r("el-tooltip", {
        attrs: {
          effect: "light",
          content: "别名不可用",
          placement: "right"
        }
      }, [r("i", {
        staticClass: "el-icon-circle-close no-icon"
      })]) : t._e()], 1)], 1)], 1), r("el-form-item", {
        attrs: {
          label: "订购表模板"
        }
      }, [r("el-radio-group", {
        model: {
          value: t.addGroupForm.tpl_type,
          callback: function (e) {
            t.$set(t.addGroupForm, "tpl_type", e);
          },
          expression: "addGroupForm.tpl_type"
        }
      }, [r("el-radio", {
        attrs: {
          label: "default"
        }
      }, [t._v("系统默认")]), r("el-radio", {
        attrs: {
          label: "custom"
        }
      }, [t._v("自定义")])], 1)], 1), "custom" === t.addGroupForm.tpl_type ? r("el-form-item", {
        attrs: {
          label: "",
          prop: "order_frm_tpl"
        }
      }, [r("el-radio-group", {
        model: {
          value: t.addGroupForm.order_frm_tpl,
          callback: function (e) {
            t.$set(t.addGroupForm, "order_frm_tpl", e);
          },
          expression: "addGroupForm.order_frm_tpl"
        }
      }, t._l(t.cart_themes, function (e, n) {
        return r("el-radio", {
          key: n,
          attrs: {
            label: e
          }
        }, [t._v(t._s(e))]);
      }), 1)], 1) : t._e()], 1) : t._e(), "2" === t.createType ? r("div", [r("el-form-item", {
        key: "name",
        attrs: {
          label: "分组组名称",
          prop: "name"
        }
      }, [r("el-input", {
        attrs: {
          size: "small",
          placeholder: "请输入商品组名称"
        },
        model: {
          value: t.addGroupForm.name,
          callback: function (e) {
            t.$set(t.addGroupForm, "name", e);
          },
          expression: "addGroupForm.name"
        }
      })], 1)], 1) : t._e(), r("el-form-item", {
        attrs: {
          label: "是否隐藏"
        }
      }, [r("el-radio", {
        attrs: {
          label: 1
        },
        model: {
          value: t.addGroupForm.hidden,
          callback: function (e) {
            t.$set(t.addGroupForm, "hidden", e);
          },
          expression: "addGroupForm.hidden"
        }
      }, [t._v("隐藏")]), r("el-radio", {
        attrs: {
          label: 0
        },
        model: {
          value: t.addGroupForm.hidden,
          callback: function (e) {
            t.$set(t.addGroupForm, "hidden", e);
          },
          expression: "addGroupForm.hidden"
        }
      }, [t._v("不隐藏")]), 1 === t.addGroupForm.hidden ? r("div", {
        staticClass: "hideMsg"
      }, [t._v("即使隐藏也可通过直接访问URL进行查看和订购")]) : t._e()], 1)], 1), r("div", {
        staticClass: "dialog-footer",
        attrs: {
          slot: "footer"
        },
        slot: "footer"
      }, [r("el-button", {
        attrs: {
          size: "small",
          type: "primary",
          loading: t.btnLoading
        },
        on: {
          click: function (e) {
            return t.addGroupSubmit("addGroupFormRef");
          }
        }
      }, [t._v("确定")]), r("el-button", {
        attrs: {
          size: "small"
        },
        on: {
          click: function (e) {
            t.addGroupDialogVisible = !1;
          }
        }
      }, [t._v("取消")])], 1)], 1)], 1);
    },
    a = [],
    o = (r("4160"), r("b0c0"), r("ac1f"), r("841c"), r("159b"), r("96cf"), r("1da1")),
    u = r("2118"),
    i = r("db75"),
    s = r("f421"),
    c = r("6a8e"),
    l = {
      data: function () {
        return {
          search: {
            keywords: ""
          },
          id: "",
          tableList: [],
          tableLoading: !1,
          expandRows: [],
          DialogVisiable: !1,
          formData: {
            name: "qweqwe",
            profit: "",
            name2: ""
          },
          rules: {
            profit: [{
              required: !0,
              message: this.$lang.please_enter_the_percentage_of_profit,
              trigger: "blur"
            }, {
              pattern: /^([1-9]|[1-9]\d|100)$/,
              message: this.$lang.number1_100_tips
            }],
            name2: [{
              required: !0,
              message: "请输入本地商品名称",
              trigger: "blur"
            }]
          },
          btnloding: !1,
          agentTableList: [{
            name: 11,
            name2: 22,
            input: !1,
            loading: !1
          }],
          createType: "1",
          addGroupDialogVisible: !1,
          btnLoading: !1,
          addGroupForm: {
            type: 1,
            name: "",
            headline: "",
            tagline: "",
            order_frm_tpl: void 0,
            tpl_type: "default",
            hidden: 0,
            is_resource: 1,
            id: void 0,
            gid: void 0,
            alias: "",
            zjmf_api_id: void 0,
            zjfm_api_id: void 0
          },
          addGroupRules: {
            gid: [{
              required: !0,
              message: "请选择一级分组",
              trigger: "change"
            }],
            name: [{
              required: !0,
              message: "请输入商品名称",
              trigger: "blur"
            }]
          },
          bmVerifyLoding: !1,
          isUsed: null,
          resourceFirstGroups: [],
          cart_themes: [],
          resource: void 0
        };
      },
      computed: {
        getUrl: function () {
          return window.location.origin + "/buy/";
        }
      },
      mounted: function () {
        this.getlist();
      },
      methods: {
        getGroupDialogData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var r, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(s["w"])();
                case 2:
                  if (r = e.sent, n = r.data, 200 === n.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(n.msg));
                case 6:
                  t.resourceFirstGroups = n.data.resourceFirstGroups, t.cart_themes = n.data.cart_themes, t.resource = n.data.resource;
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        bmVerify: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var r, n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  if (!t.addGroupForm.alias) {
                    e.next = 10;
                    break;
                  }
                  return t.bmVerifyLoding = !0, r = {}, r = "1" === t.createType ? {
                    alias: t.addGroupForm.alias,
                    id: t.addGroupForm.id
                  } : {
                    alias: t.addGroupForm.alias
                  }, e.next = 6, Object(c["a"])(r);
                case 6:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : (t.isUsed = a.data, t.bmVerifyLoding = !1), t.bmVerifyLoding = !1;
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        addGroupSubmit: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  e.$refs[t].validate(function () {
                    var t = Object(o["a"])(regeneratorRuntime.mark(function t(r) {
                      var n, a, o, u;
                      return regeneratorRuntime.wrap(function (t) {
                        while (1) switch (t.prev = t.next) {
                          case 0:
                            if (r) {
                              t.next = 2;
                              break;
                            }
                            return t.abrupt("return", !1);
                          case 2:
                            if ("default" === e.addGroupForm.tpl_type && (e.addGroupForm.order_frm_tpl = "default"), "1" != e.createType) {
                              t.next = 16;
                              break;
                            }
                            return e.addGroupForm.zjfm_api_id = e.resource, e.addGroupForm.is_upstream = "1", e.btnLoading = !0, t.next = 9, Object(s["p"])(e.addGroupForm);
                          case 9:
                            if (n = t.sent, a = n.data, 200 === a.status) {
                              t.next = 13;
                              break;
                            }
                            return t.abrupt("return", e.$message.error(a.msg));
                          case 13:
                            e.$message.success(a.msg), t.next = 26;
                            break;
                          case 16:
                            return e.addGroupForm.zjmf_api_id = e.resource, e.addGroupForm.is_upstream = "1", e.btnLoading = !0, t.next = 21, Object(s["B"])(e.addGroupForm);
                          case 21:
                            if (o = t.sent, u = o.data, 200 === u.status) {
                              t.next = 25;
                              break;
                            }
                            return t.abrupt("return", e.$message.error(u.msg));
                          case 25:
                            e.$message.success(u.msg);
                          case 26:
                            e.getlist(), e.btnLoading = !1, e.addGroupDialogVisible = !1;
                          case 29:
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
                  return r.stop();
              }
            }, r);
          }))();
        },
        addGroupClose: function (t) {
          this.isUsed = null, this.bmVerifyLoding = !1, this.createType = "1", this.addGroupForm.name = "", this.addGroupForm.alias = "", this.addGroupForm.zjmf_api_id = void 0, this.addGroupForm.zjfm_api_id = void 0, this.$refs[t].resetFields();
        },
        editProfit: function (t) {
          var e = /^([1-9]|[1-9]\d|100)$/;
          if (t.loading = !0, !e.test(t.name)) return this.$message.error(this.$lang.number1_100_tips), t.loading = !1, void (t.name = "");
        },
        submitForm: function () {
          this.$router.push({
            path: this.$route.path
          });
        },
        resetForm: function () {},
        getlist: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function r() {
            var n, a, o, s, c, l, d;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return e.tableList = [], e.tableLoading = !0, n = {
                    keyword: e.search.keywords
                  }, e.id && (n.id = e.id), r.next = 6, Object(i["f"])(n);
                case 6:
                  if (a = r.sent, e.tableLoading = !1, o = [], 200 == a.data.status) {
                    for (s in e.prefix = a.data.data.prefix, a.data.data.products) {
                      for (l in c = {
                        name: s,
                        groups: []
                      }, a.data.data.products[s]) d = {
                        name: l,
                        products: a.data.data.products[s][l]
                      }, c.groups.push(d);
                      o.push(c);
                    }
                    o.forEach(function (r) {
                      r.children = r.groups, r.guid = Object(u["a"])(), e.expandRows.push(r.guid), (r.groups || []).forEach(function (n) {
                        n.children = n.products, n.guid = Object(u["a"])(), (r.groups.length <= 15 || n.id === t) && e.expandRows.push(n.guid), n.products.forEach(function (t) {
                          t.guid = Object(u["a"])();
                        });
                      });
                    }), e.tableList = o;
                  } else e.tableLoading = !1, e.$message.error(a.data.msg);
                case 10:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        getData: function () {
          this.getlist();
        },
        deleteProduct: function (t) {
          var e = this;
          this.$confirm(this.$lang.delete_the_goods_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(o["a"])(regeneratorRuntime.mark(function r() {
            var n, a;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(s["m"])(t);
                case 2:
                  n = r.sent, a = n.data, 200 !== a.status ? e.$message.error(a.msg) : (e.$message.success(a.msg), e.getData());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        }
      }
    },
    d = l,
    p = (r("706a"), r("2877")),
    m = Object(p["a"])(d, n, a, !1, null, "38b9b688", null);
  e["default"] = m.exports;
}
</script>

<style scoped data-scope="data-v-38b9b688">
.search_div {
  text-align: right;
}
@media screen and (max-width:768px) {
  .search_div {
    text-align: left;
  }
}
</style>
