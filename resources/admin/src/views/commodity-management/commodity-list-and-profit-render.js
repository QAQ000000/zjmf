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
