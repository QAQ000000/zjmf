        staticStyle: {
          width: "100%",
          "margin-top": "10px"
        },
        attrs: {
          data: e.tableData
        },
        on: {
          "sort-change": e.sortChange
        }
      }, [r("div", {
        attrs: {
          slot: "empty"
        },
        slot: "empty"
      }, [!e.tableData.length && e.tableLoading ? r("span", [r("i", {
        staticClass: "el-icon-loading"
      }), e._v(" " + e._s(e.$lang.loading) + " ... ")]) : e._e(), e.tableData.length || e.tableLoading ? e._e() : r("span", [e._v(e._s(e.$lang.no_data))])]), r("el-table-column", {
        attrs: {
          label: e.$lang.reload_crack,
          width: "100",
          align: "center"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var a = t.row;
            return [a.button.includes("reinstall") || a.button.includes("crackPass") ? r("el-popover", {
              directives: [{
                name: "show",
                rawName: "v-show",
                value: !a.result,
                expression: "!row.result"
              }],
              attrs: {
                placement: "right",
                width: "400",
                trigger: "hover"
              }
            }, [r("el-row", ["{}" === JSON.stringify(a.reinstallObj) ? r("el-col", [e._v(e._s(e.$lang.click_to_check_progress))]) : [r("el-col", {
              attrs: {
                span: 24
              }
            }, [e._v(" " + e._s(e.$lang.rate_of_progress) + "：" + e._s(a.reinstallObj.progress ? a.reinstallObj.progress + "%" : "") + " ")]), r("el-col", {
              attrs: {
                span: 24
              }
            }, [e._v(e._s(e.$lang.operation) + "：" + e._s(a.reinstallObj.info))]), r("el-col", {
              attrs: {
                span: 24
              }
            }, [e._v(e._s(a.reinstallObj.reinstall_msg))]), r("el-col", {
              attrs: {
                span: 24
              }
            }, [e._v(e._s(e.$lang.at_present) + "：" + e._s(a.reinstallObj.step))]), r("el-button", {
              staticStyle: {
                "margin-top": "5px"
              },
              attrs: {
                type: "primary",
                size: "mini"
              },
              on: {
                click: function (t) {
                  return e.cancelTask(a);
                }
              }
            }, [e._v(" " + e._s(a.reinstallObj.cancel || e.$lang.cancel_reload_crack) + " ")])]], 2), r("div", {
              staticStyle: {
                height: "100%",
                cursor: "pointer"
              },
              attrs: {
                slot: "reference"
              },
              on: {
                click: function (t) {
                  return e.getProgress(a);
                }
              },
              slot: "reference"
            }, [r("el-progress", {
              attrs: {
                "show-text": !1,
                percentage: parseInt(a.reinstallObj.progress) || 0,
                width: 20
              }
            })], 1)], 1) : e._e()];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "power_status",
          label: e.$lang.power_supply,
          width: "50px",
          align: "center"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var a = t.row;
            return [a.loading ? r("span", [r("i", {
              staticClass: "el-icon-loading"
            })]) : e._e(), a.loading ? e._e() : r("span", {
              staticStyle: {
                cursor: "pointer"
              },
              on: {
                click: function (t) {
                  return e.refreshStatus(a);
                }
              }
            }, ["on" === a.power_status ? r("span", [r("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.starting_up,
                placement: "bottom"
              }
            }, [r("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [r("use", {
              attrs: {
                "xlink:href": "#icon-kaiji"
              }
            })])])], 1) : "off" === a.power_status ? r("span", [r("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.shutdown,
                placement: "bottom"
              }
            }, [r("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [r("use", {
              attrs: {
                "xlink:href": "#icon-guanji"
              }
            })])])], 1) : "error" === a.power_status ? r("span", [r("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.mistake,
                placement: "bottom"
              }
            }, [r("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [r("use", {
              attrs: {
                "xlink:href": "#icon-cuowu"
              }
            })])])], 1) : r("span", [r("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.unknown,
                placement: "bottom"
              }
            }, [r("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [r("use", {
              attrs: {
                "xlink:href": "#icon-weizhi-copy"
              }
            })])])], 1)])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "ip",
          label: "IP",
          width: "130"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            return [t.row.ips ? r("el-popover", {
              attrs: {
                placement: "right",
                trigger: "hover"
              }
            }, [e._l(t.row.ip, function (t, a) {
              return r("div", {
                key: a,
                staticStyle: {
                  display: "flex",
                  "justify-content": "center"
                }
              }, [r("span", [e._v(e._s(t.ip))]), r("span", {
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
            }), r("span", {
              attrs: {
                slot: "reference"
              },
              slot: "reference"
            }, [t.row.names ? r("el-link", {
              on: {
                click: function (r) {
                  return e.goProduct(t.row);
                }
              }
            }, [e._v(" " + e._s(t.row.in_ip + "(" + t.row.ipcount + ")"))]) : r("span", [e._v(e._s(t.row.in_ip + "(" + t.row.ipcount + ")"))])], 1)], 2) : r("span", [t.row.ipcount > 1 ? r("span", [e._v(e._s(t.row.in_ip + "(" + t.row.ipcount + ")"))]) : r("span", [e._v(e._s("" + t.row.in_ip))])])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "pz",
          label: e.$lang.configuration
        }
      }), r("el-table-column", {
        attrs: {
          prop: "mark",
          label: e.$lang.remark
        }
      }), r("el-table-column", {
        attrs: {
          prop: "root",
          label: e.$lang.user_name_password
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var a = t.row;
            return [r("span", [e._v(" " + e._s(a.username) + " " + e._s(a.username ? "/" + a.password.replace(/[^]/g, "*") : "-") + " ")])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "uname",
          label: e.$lang.supplier,
          width: "120"
        }
      }), r("el-table-column", {
        attrs: {
          prop: "total",
          label: e.$lang.cost,
          width: "100"
        }
      }), r("el-table-column", {
        attrs: {
          prop: "names",
          label: e.$lang.affiliated_customer_product,
          width: "250px"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var a = t.row;
            return [a.name ? (a.cname + a.name).toString().length <= 20 ? r("el-link", {
              style: {
                color: a.domainstatus.color
              },
              on: {
                click: function (t) {
                  return e.goProduct(a);
                }
              }
            }, [r("span", [e._v(" " + e._s(a.cname) + " " + e._s(a.name ? "-" + a.name : "") + " ")])]) : r("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                placement: "bottom"
              }
            }, [r("div", {
              attrs: {
                slot: "content"
              },
              slot: "content"
            }, [e._v(e._s(a.cname)), r("br"), r("br"), e._v(e._s(a.name ? "" + a.name : ""))]), r("el-link", {
              style: {
                color: a.domainstatus.color
              },
              on: {
                click: function (t) {
                  return e.goProduct(a);
                }
              }
            }, [r("span", [e._v(" " + e._s((a.cname + (a.name ? "-" + a.name : "")).substring(0, 18)) + "... ")])])], 1) : r("span", [e._v("-")])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          prop: "nextduedate",
          label: e.$lang.expire_date,
          sortable: "",
          width: "110",
          align: "center"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var a = t.row;
            return [r("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                disabled: !a.nextduedate && !a.paid_time,
                effect: "light",
                placement: "bottom"
              }
            }, [r("div", {
              attrs: {
                slot: "content"
              },
              slot: "content"
            }, [e._v(" " + e._s(e.$lang.product_expiration_time) + ":" + e._s(a.nextduedate ? e.$moment(1e3 * a.nextduedate).format("YYYY-MM-DD") : "-") + " ")]), r("span", {
              style: {
                color: a.nextColor
              }
            }, [e._v(" " + e._s(a.paid_time ? e.$moment(1e3 * a.paid_time).format("YYYY-MM-DD") : "-") + " ")])])];
          }
        }])
      }), r("el-table-column", {
        attrs: {
          label: e.$lang.operation,
          width: "230"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var a = t.row;
            return [e._l(a.button, function (t, n) {
              return [r("el-tooltip", {
                key: n,
                staticClass: "item",
                attrs: {
                  transition: "el-zoom-in-top",
                  effect: "light",
                  content: e._f("realLabel")(t),
                  placement: "bottom"
                }
              }, ["status" !== t ? r("span", {
                staticClass: "mr-10 curp"
              }, [r("i", {
                class: e._f("realClass")(t),
                on: {
                  click: function (r) {
                    return e.operation(t, a);
                  }
                }
              })]) : e._e()])];
            }), r("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.edit,
                placement: "bottom"
              }
            }, [r("span", {
              staticClass: "mr-10 curp"
            }, [r("i", {
              staticClass: "el-icon-edit changeOriginal blue",
              on: {
                click: function (t) {
                  return e.editResource(a);
                }
              }
            })])]), r("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.delete,
                placement: "bottom"
              }
            }, [r("span", {
              staticClass: "mr-10 curp"
            }, [r("i", {
              staticClass: "el-icon-delete changeOriginal red",
              on: {
                click: function (t) {
                  return e.deleteResource(a);
                }
              }
            })])])];
          }
        }])
      })], 1), r("el-pagination", {
        staticClass: "mt-10",
        attrs: {
          "current-page": e.search.page,
          "page-sizes": [10, 15, 20, 25, 50, 100],
          "page-size": e.search.limit,
          layout: "total, sizes, prev, pager, next, jumper",
          total: e.pageInfo.total
        },
        on: {
          "size-change": e.handleSizeChange,
          "current-change": e.currentChange
        }
      })], 1)]), r("Reinstall", {
        ref: "reinstallDia",
        attrs: {
          visible: e.reinstallVis,
          title: e.$lang.reinstall_the_system
        },
        on: {
          "update:visible": function (t) {
            e.reinstallVis = t;
          },
          "reinstall-success": e.reinstallDcimSuc
        }
      }), r("Crackpass", {
        ref: "crackpassDia",
        attrs: {
          visible: e.crackPassVis,
          title: e.$lang.cracking_password
        },
        on: {
          "update:visible": function (t) {
            e.crackPassVis = t;
          },
          "crackpass-success": e.crackpassDcimSuc
        }
      })], 1);
    },
