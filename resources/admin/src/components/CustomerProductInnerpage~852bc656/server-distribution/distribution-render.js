  var s = function () {
      var e = this,
        t = e.$createElement,
        a = e._self._c || t;
      return a("div", {}, [a("el-dialog", e._g(e._b({
        attrs: {
          width: "1100px"
        },
        on: {
          open: e.onOpen,
          close: e.onClose
        }
      }, "el-dialog", e.$attrs, !1), e.$listeners), [a("div", {
        staticClass: "selectLimit "
      }, [a("el-input", {
        staticClass: "mb-10",
        style: {
          width: "230px"
        },
        attrs: {
          size: "small",
          clearable: "",
          placeholder: e.$lang.IP_search
        },
        on: {
          clear: e.getupperTable
        },
        model: {
          value: e.search.in_ip,
          callback: function (t) {
            e.$set(e.search, "in_ip", t);
          },
          expression: "search.in_ip"
        }
      }), a("el-select", {
        staticClass: "mb-10 ml-10",
        staticStyle: {
          width: "200px"
        },
        attrs: {
          size: "small",
          placeholder: e.$lang.supplier,
          filterable: "",
          clearable: ""
        },
        on: {
          clear: e.changeSupplierClear,
          change: e.changeSupplier
        },
        model: {
          value: e.supplierSelect,
          callback: function (t) {
            e.supplierSelect = t;
          },
          expression: "supplierSelect"
        }
      }, e._l(e.supplierOptions, function (e, t) {
        return a("el-option", {
          key: t,
          attrs: {
            label: e.name,
            value: e.id
          }
        });
      }), 1)], 1), a("el-row", {
        attrs: {
          gutter: 15
        }
      }, [[a("el-table", {
        staticStyle: {
          width: "100%"
        },
        attrs: {
          data: e.tableData
        }
      }, [a("div", {
        attrs: {
          slot: "empty"
        },
        slot: "empty"
      }, [!e.tableData.length && e.tableLoading ? a("span", [a("i", {
        staticClass: "el-icon-loading"
      }), e._v(" " + e._s(e.$lang.load_data) + " ")]) : e._e(), e.tableData.length || e.tableLoading ? e._e() : a("span", [e._v(e._s(e.$lang.no_data))])]), a("el-table-column", {
        attrs: {
          prop: "power_status",
          label: e.$lang.power_supply,
          width: "50px",
          align: "center"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var s = t.row;
            return [s.loading ? a("span", [a("i", {
              staticClass: "el-icon-loading"
            })]) : e._e(), s.loading ? e._e() : a("span", {
              staticStyle: {
                cursor: "pointer"
              },
              on: {
                click: function (t) {
                  return e.refreshStatus(s);
                }
              }
            }, ["on" === s.power_status ? a("span", [a("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.starting_up,
                placement: "bottom"
              }
            }, [a("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [a("use", {
              attrs: {
                "xlink:href": "#icon-kaiji"
              }
            })])])], 1) : "off" === s.power_status ? a("span", [a("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.shutdown,
                placement: "bottom"
              }
            }, [a("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [a("use", {
              attrs: {
                "xlink:href": "#icon-guanji"
              }
            })])])], 1) : "error" === s.power_status ? a("span", [a("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.mistake,
                placement: "bottom"
              }
            }, [a("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [a("use", {
              attrs: {
                "xlink:href": "#icon-cuowu"
              }
            })])])], 1) : a("span", [a("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.unknown,
                placement: "bottom"
              }
            }, [a("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [a("use", {
              attrs: {
                "xlink:href": "#icon-weizhi-copy"
              }
            })])])], 1)])];
          }
        }])
      }), a("el-table-column", {
        attrs: {
          prop: "ip",
          label: "IP",
          width: "110"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            return [t.row.ips ? a("el-popover", {
              attrs: {
                placement: "bottom",
                trigger: "hover"
              }
            }, [e._l(t.row.ip, function (t, s) {
              return a("div", {
                key: s,
                staticStyle: {
                  display: "flex",
                  "justify-content": "center"
                }
              }, [a("span", [e._v(e._s(t.ip))]), a("span", {
                directives: [{
                  name: "clipboard",
                  rawName: "v-clipboard",
                  value: t.ip,
                  expression: "item.ip"
                }, {
                  name: "clipboard",
                  rawName: "v-clipboard:success",
                  value: e.onCopy,
                  expression: "onCopy",
                  arg: "success"
                }, {
                  name: "clipboard",
                  rawName: "v-clipboard:error",
                  value: e.onError,
                  expression: "onError",
                  arg: "error"
                }],
                staticClass: "el-icon-copy-document copyIp"
              })]);
            }), a("span", {
              attrs: {
                slot: "reference"
              },
              slot: "reference"
            }, [a("el-link", {
              on: {
                click: function (a) {
                  return e.goIP(t.row);
                }
              }
            }, [e._v(e._s(t.row.in_ip + "(" + t.row.ipcount + ")"))])], 1)], 2) : a("span", [t.row.ipcount > 1 ? a("span", [e._v(e._s(t.row.in_ip + "(" + t.row.ipcount + ")"))]) : a("el-link", {
              on: {
                click: function (a) {
                  return e.goIP(t.row);
                }
              }
            }, [e._v(e._s("" + t.row.in_ip))])], 1)];
          }
        }])
      }), a("el-table-column", {
        attrs: {
          prop: "pz",
          label: e.$lang.configuration
        }
      }), a("el-table-column", {
        attrs: {
          prop: "root",
          label: e.$lang.user_name_password,
          width: "140"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var s = t.row;
            return [a("span", [e._v(" " + e._s(s.username) + e._s(s.username ? "/" + s.password : "-") + " ")])];
          }
        }])
      }), a("el-table-column", {
        attrs: {
          prop: "uname",
          label: e.$lang.upstream
        }
      }), a("el-table-column", {
        attrs: {
          prop: "ipmi",
          label: "IPMI"
        }
      }), a("el-table-column", {
        attrs: {
          prop: "ipmijq",
          label: e.$lang.IPMI_authentication
        }
      }), a("el-table-column", {
        attrs: {
          prop: "total",
          label: e.$lang.cost,
          width: "80px"
        }
      }), a("el-table-column", {
        attrs: {
          prop: "names",
          label: e.$lang.affiliated_customer_product,
          sortable: "",
          width: "200px"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var s = t.row;
            return [s.name ? (s.cname + s.name).toString().length < 14 ? a("el-link", {
              style: {
                color: s.domainstatus.color
              },
              on: {
                click: function (t) {
                  return e.goProduct(s);
                }
              }
            }, [a("span", [e._v(" " + e._s(s.cname) + " " + e._s(s.name ? "-" + s.name : "") + " ")])]) : a("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-center",
                effect: "light",
                placement: "right"
              }
            }, [a("div", {
              attrs: {
                slot: "content"
              },
              slot: "content"
            }, [e._v(e._s(s.cname)), a("br"), a("br"), e._v(e._s(s.name ? "" + s.name : ""))]), a("el-link", {
              style: {
                color: s.domainstatus.color
              },
              on: {
                click: function (t) {
                  return e.goProduct(s);
                }
              }
            }, [a("span", [e._v(" " + e._s((s.cname + (s.name ? "-" + s.name : "")).substring(0, 14)) + "... ")])])], 1) : a("span", [e._v("-")])];
          }
        }])
      }), a("el-table-column", {
        attrs: {
          prop: "nextduedate",
          label: e.$lang.due_time,
          width: "90px",
          align: "center"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            return [a("span", [e._v(e._s(t.row.paid_time ? e.$moment(1e3 * t.row.paid_time).format("YYYY-MM-DD") : "-"))])];
          }
        }])
      }), a("el-table-column", {
        attrs: {
          label: e.$lang.operate,
          width: "70",
          align: "center"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var s = t.row;
            return [s.names ? a("span", [a("el-button", {
              staticClass: "span-danger",
              attrs: {
                size: "mini",
                type: "text"
              },
              on: {
                click: function (t) {
                  return e.makeFree(s);
                }
              }
            }, [e._v(e._s(e.$lang.free))])], 1) : a("span", [a("el-button", {
              staticClass: "span-primary",
              attrs: {
                size: "mini",
                type: "text"
              },
              on: {
                click: function (t) {
                  return e.distribution(s);
                }
              }
            }, [e._v(e._s(e.$lang.distribution))])], 1)];
          }
        }])
      })], 1), a("el-pagination", {
        attrs: {
          "current-page": e.search.page,
          "page-sizes": [10, 15, 20, 25, 50, 100],
          "page-size": e.search.limit,
          layout: "total, sizes, prev, pager, next, jumper",
          total: e.total
        },
        on: {
          "size-change": e.handleSizeChange,
          "current-change": e.getupperTable,
          "update:currentPage": function (t) {
            return e.$set(e.search, "page", t);
          },
          "update:current-page": function (t) {
            return e.$set(e.search, "page", t);
          },
          "update:pageSize": function (t) {
            return e.$set(e.search, "limit", t);
          },
          "update:page-size": function (t) {
            return e.$set(e.search, "limit", t);
          }
        }
      })]], 2)], 1)], 1);
    },
