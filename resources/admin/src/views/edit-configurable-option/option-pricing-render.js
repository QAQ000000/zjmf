        attrs: {
          gutter: 15
        }
      }, [i("el-row", {
        staticClass: "view-box"
      }, [i("el-col", {
        staticClass: "test-box",
        attrs: {
          xs: 24,
          sm: 24,
          md: 24,
          lg: 24,
          xl: 24
        }
      }, [i("el-col", {
        staticClass: "title-box p-0",
        attrs: {
          xs: 24,
          sm: 24,
          md: 24,
          lg: 24,
          xl: 24
        }
      }, [i("el-col", {
        staticClass: "flex p-0",
        attrs: {
          xs: 24,
          sm: 24,
          md: 24,
          lg: 24,
          xl: 24
        }
      }, [i("el-col", {
        staticClass: "child-oprion-title flex-2"
      }, [e._v(e._s(e.$lang.subitem_name))]), i("el-col", {
        staticClass: "child-oprion-title money-type flex-1"
      }), i("el-col", {
        staticClass: "p-0 flex-18"
      }, [i("div", {
        staticClass: "p-0 flex"
      }, [i("div", {
        staticClass: "child-oprion-title flex-1",
        class: {
          "border-b-r": e.payTypeTitleList.length
        }
      }), e._l(e.payTypeTitleList, function (t, a) {
        return i("div", {
          key: a,
          staticClass: "child-oprion-title flex-1",
          class: {
            "border-b-r": e.payTypeTitleList.length
          }
        }, [e._v(e._s(t.label))]);
      })], 2)]), i("el-col", {
        staticClass: "child-oprion-title flex-1"
      }, [e._v(e._s(e.$lang.sort))]), i("el-col", {
        staticClass: "child-oprion-title flex-1"
      }, [e._v(e._s(e.$lang.conceal))])], 1)], 1), e._l(e.subOptionList, function (t) {
        return i("el-col", {
          key: t.id,
          staticClass: "content p-0",
          class: {
            "border-bottom-1": !e.payTypeTitleList.length
          },
          attrs: {
            xs: 24,
            sm: 24,
            md: 24,
            lg: 24,
            xl: 24
          }
        }, e._l(t.child, function (a, o) {
          return i("el-col", {
            key: a.uid,
            staticClass: "flex p-0",
            attrs: {
              span: 24
            }
          }, [i("el-col", {
            staticClass: "child-oprion-title mt-3 flex-2 tac",
            class: {
              "flex-bottom": 0 === o,
              "flex-top": 0 !== o,
              "border-b-r": e.payTypeTitleList.length
            }
          }, [0 === o ? i("el-input", {
            attrs: {
              size: "small"
            },
            model: {
              value: t.option_name,
              callback: function (i) {
                e.$set(t, "option_name", i);
              },
              expression: "item1.option_name"
            }
          }) : e._e(), [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(e.optionFormData.option_type) && 0 === o ? i("div", {
            staticClass: "mt-10",
            staticStyle: {
              width: "100%"
            }
          }, [i("div", [i("span", [e._v(e._s(e.$lang.minimum_value) + ":")]), i("el-input-number", {
            staticStyle: {
              width: "40%"
            },
            attrs: {
              size: "mini",
              controls: !1,
              min: 0
            },
            model: {
              value: t.qty_minimum,
              callback: function (i) {
                e.$set(t, "qty_minimum", i);
              },
              expression: "item1.qty_minimum"
            }
          })], 1), i("div", {
            staticClass: "mt-10"
          }, [i("span", [e._v(e._s(e.$lang.maximum) + ":")]), i("el-input-number", {
            staticStyle: {
              width: "40%"
            },
            attrs: {
              size: "mini",
              controls: !1,
              min: t.qty_minimum
            },
            model: {
              value: t.qty_maximum,
              callback: function (i) {
                e.$set(t, "qty_maximum", i);
              },
              expression: "item1.qty_maximum"
            }
          })], 1)]) : e._e(), 0 === o ? i("i", {
            staticClass: "el-icon-delete cursor-pointer mt-3",
            staticStyle: {
              color: "red"
            },
            on: {
              click: function (i) {
                return e.deleteSubOptionHandleClick(t.id);
              }
            }
          }) : e._e()], 1), i("el-col", {
            staticClass: "child-oprion-title money-type flex-1 flex-center"
          }, [e._v(e._s(a.code))]), a.setupPrice.length && a.price.length ? i("el-col", {
            staticClass: "p-0 flex-18",
            class: {
              "border-bottom-1": !e.payTypeTitleList.length
            }
          }, e._l(e.priceTypeArr, function (o) {
            return i("div", {
              key: o,
              staticClass: "p-0 flex"
            }, [i("div", {
              staticClass: "child-oprion-title mt-3 flex-1 flex-center",
              class: {
                "border-b-r": e.payTypeTitleList.length
              }
            }, [e._v(e._s(o))]), e._l(a.setupPriceCost, function (t) {
              return i("div", {
                directives: [{
                  name: "show",
                  rawName: "v-show",
                  value: o === e.$lang.initial_installation_cost && a.setupPriceCost,
                  expression: "item3 === $lang.initial_installation_cost && item2.setupPriceCost"
                }],
                key: t.uid,
                staticClass: "child-oprion-title mt-3 flex-1",
                class: {
                  "border-b-r": e.payTypeTitleList.length
                }
              }, [i("el-input", {
                style: {
                  width: "100%"
                },
                attrs: {
                  type: "number",
                  size: "small",
                  precision: 2,
                  controls: !1,
                  min: 0,
                  disabled: !0
                },
                model: {
                  value: t.price,
                  callback: function (i) {
                    e.$set(t, "price", i);
                  },
                  expression: "item4.price"
                }
              })], 1);
            }), e._l(a.setupPrice, function (n) {
              return i("div", {
                directives: [{
                  name: "show",
                  rawName: "v-show",
                  value: o === e.$lang.installation_fee,
                  expression: "item3 === $lang.installation_fee"
                }],
                key: n.uid,
                staticClass: "child-oprion-title mt-3 flex-1",
                class: {
                  "border-b-r": e.payTypeTitleList.length
                }
              }, [i("el-input", {
                style: {
                  width: "100%"
                },
                attrs: {
                  type: "number",
                  size: "small",
                  precision: 2,
                  controls: !1,
                  min: 0
                },
                on: {
                  input: function (i) {
                    return e.setupfeeChange(t, a, n);
                  }
                },
                model: {
                  value: n.price,
                  callback: function (t) {
                    e.$set(n, "price", t);
                  },
                  expression: "item4.price"
                }
              })], 1);
            }), e._l(a.priceCost, function (t) {
              return i("div", {
                directives: [{
                  name: "show",
                  rawName: "v-show",
                  value: o === e.$lang.price_cost && a.priceCost,
                  expression: "item3 === $lang.price_cost && item2.priceCost"
                }],
                key: t.uid,
                staticClass: "child-oprion-title mt-3 flex-1",
                class: {
                  "border-b-r": e.payTypeTitleList.length
                }
              }, [i("el-input", {
                style: {
                  width: "100%"
                },
                attrs: {
                  type: "number",
                  size: "small",
                  precision: 2,
                  controls: !1,
                  min: 0,
                  disabled: !0
                },
                model: {
                  value: t.price,
                  callback: function (i) {
                    e.$set(t, "price", i);
                  },
                  expression: "item4.price"
                }
              })], 1);
            }), e._l(a.price, function (n) {
              return i("div", {
                directives: [{
                  name: "show",
                  rawName: "v-show",
                  value: o === e.$lang.price,
                  expression: "item3 === $lang.price"
                }],
                key: n.uid,
                staticClass: "child-oprion-title mt-3 flex-1",
                class: {
                  "border-b-r": e.payTypeTitleList.length
                }
              }, [i("el-input", {
                style: {
                  width: "100%"
                },
                attrs: {
                  type: "number",
                  size: "small",
                  precision: 2,
                  controls: !1,
                  min: 0
                },
                on: {
                  input: function (i) {
                    return e.priceChange(t, a, n);
                  }
                },
                model: {
                  value: n.price,
                  callback: function (t) {
                    e.$set(n, "price", t);
                  },
                  expression: "item4.price"
                }
              })], 1);
            }), e._l(a.price_plan, function (t) {
              return i("div", {
                directives: [{
                  name: "show",
                  rawName: "v-show",
                  value: o === e.$lang.coefficient,
                  expression: "item3 === $lang.coefficient"
                }],
                key: "xishu" + t.uid,
                staticClass: "child-oprion-title mt-3 flex-1",
                class: {
                  "border-b-r": e.payTypeTitleList.length
                }
              }, [i("el-input", {
                style: {
                  width: "100%"
                },
                attrs: {
                  size: "small",
                  disabled: ""
                },
                model: {
                  value: t.ratio,
                  callback: function (i) {
                    e.$set(t, "ratio", i);
                  },
                  expression: "item4.ratio"
                }
              })], 1);
            })], 2);
          }), 0) : i("el-col", {
            staticClass: "p-0 flex-18 tac"
          }, e._l(["", ""], function (t, a) {
            return i("div", {
              key: "freepro" + a,
              staticClass: "p-0 flex"
            }, [i("div", {
              staticClass: "child-oprion-title mt-3 flex-1 flex-center",
              class: {
                "border-b-r": e.payTypeTitleList.length
              }
            }, [e._v(e._s(t))])]);
          }), 0), i("el-col", {
            staticClass: "child-oprion-title mt-3 flex-1",
            class: {
              "border-b-r": e.payTypeTitleList.length
            }
          }, [0 === o ? i("el-input-number", {
            style: {
              width: "100%"
            },
            attrs: {
              size: "small",
              controls: !1,
              min: 0
            },
            model: {
              value: t.sort_order,
              callback: function (i) {
                e.$set(t, "sort_order", i);
              },
              expression: "item1.sort_order"
            }
          }) : e._e()], 1), i("el-col", {
            staticClass: "child-oprion-title flex-1",
            class: {
              "border-b-r": e.payTypeTitleList.length
            }
          }, [0 === o ? i("el-checkbox", {
            model: {
              value: t.hidden,
              callback: function (i) {
                e.$set(t, "hidden", i);
              },
              expression: "item1.hidden"
            }
          }) : e._e()], 1)], 1);
        }), 1);
      })], 2)], 1), 1 != e.updatePirce ? [3 !== e.optionFormData.option_type || 3 === e.optionFormData.option_type && !e.optionId ? i("el-col", {
