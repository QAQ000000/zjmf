        attrs: {
          xs: 24,
          sm: 24,
          md: 8
        }
      }, [i("el-row", {
        attrs: {
          gutter: 15
        }
      }, [e.optionFormData.option_name ? i("el-col", {
        staticClass: "config-demo-box",
        staticStyle: {
          "line-height": "37px"
        },
        attrs: {
          xs: 24,
          sm: 24
        }
      }, [i("el-row", [i("el-col", {
        staticClass: "tar pr-10",
        staticStyle: {
          "font-size": "14px",
          color: "#333"
        },
        attrs: {
          lg: 6,
          xs: 8
        }
      }, [e._v(e._s(e._f("optionNameFilter")(e.optionFormData.option_name)) + " "), i("el-popover", {
        attrs: {
          placement: "top-start",
          title: "",
          width: "200",
          trigger: "hover"
        }
      }, [i("el-row", [i("el-col", {
        attrs: {
          span: 24
        }
      }, [e._v(e._s(e.$lang.preview_tips_text))])], 1), i("i", {
        staticClass: "el-icon-question blue_qus",
        attrs: {
          slot: "reference"
        },
        slot: "reference"
      })], 1)], 1), i("el-col", {
        attrs: {
          lg: 18,
          xs: 16
        }
      }, [1 === e.optionFormData.option_type ? i("el-select", {
        attrs: {
          size: "small",
          placeholder: e.$lang.please_choose
        },
        model: {
          value: e.demoStr,
          callback: function (t) {
            e.demoStr = t;
          },
          expression: "demoStr"
        }
      }, e._l(e.otherSubOptions, function (t) {
        return i("el-option", {
          key: "Dropdown" + t.id,
          attrs: {
            label: t.option_name,
            value: t.id
          }
        }, [e._v(e._s(e._f("optionNameFilter")(t.option_name)))]);
      }), 1) : e._e(), 2 === e.optionFormData.option_type ? i("div", e._l(e.otherSubOptions, function (t) {
        return i("el-radio", {
          key: "Radio" + t.id,
          attrs: {
            label: t.id
          },
          model: {
            value: e.demoStr,
            callback: function (t) {
              e.demoStr = t;
            },
            expression: "demoStr"
          }
        }, [e._v(e._s(e._f("optionNameFilter")(t.option_name)))]);
      }), 1) : e._e(), 3 === e.optionFormData.option_type ? i("div", e._l(e.otherSubOptions, function (t) {
        return i("el-checkbox", {
          key: "yes/no" + t.id,
          attrs: {
            "true-label": t.id,
            "false-label": void 0
          },
          model: {
            value: e.demoStr,
            callback: function (t) {
              e.demoStr = t;
            },
            expression: "demoStr"
          }
        }, [e._v(e._s(e._f("optionNameFilter")(t.option_name)))]);
      }), 1) : e._e(), [4, 7, 9, 11, 14, 15, 16, 17, 18, 19].includes(e.optionFormData.option_type) ? i("div", {
        staticClass: "quantity_box"
      }, [i("el-slider", {
        staticClass: "fl quantity_box_slider",
        attrs: {
          min: e.optionFormData.qty_minimum,
          max: e.optionFormData.qty_maximum,
          disabled: e.optionFormData.qty_minimum === e.optionFormData.qty_maximum
        },
        model: {
          value: e.demoNum,
          callback: function (t) {
            e.demoNum = t;
          },
          expression: "demoNum"
        }
      }), i("div", {
        staticClass: "fl ml-10 quantity_box_input"
      }, [i("el-input-number", {
        staticClass: "quantity_input",
        attrs: {
          size: "small",
          controls: !0,
          precision: 0,
          min: e.optionFormData.qty_minimum,
          max: e.optionFormData.qty_maximum,
          disabled: e.optionFormData.qty_minimum === e.optionFormData.qty_maximum
        },
        model: {
          value: e.demoNum,
          callback: function (t) {
            e.demoNum = t;
          },
          expression: "demoNum"
        }
      }), 4 === e.optionFormData.option_type || 15 === e.optionFormData.option_type ? i("span", {
        staticClass: "quantity_unit"
      }, [e._v("个")]) : e._e(), 7 === e.optionFormData.option_type || 16 === e.optionFormData.option_type ? i("span", {
        staticClass: "quantity_unit"
      }, [e._v("核心")]) : e._e(), 9 === e.optionFormData.option_type || 17 === e.optionFormData.option_type ? i("span", {
        staticClass: "quantity_unit"
      }, [e._v("GB")]) : e._e(), 11 === e.optionFormData.option_type || 18 === e.optionFormData.option_type ? i("span", {
        staticClass: "quantity_unit"
      }, [e._v("Mbps")]) : e._e(), 14 === e.optionFormData.option_type || 19 === e.optionFormData.option_type ? i("span", {
        staticClass: "quantity_unit"
      }, [e._v("GB")]) : e._e()], 1)], 1) : e._e(), 6 === e.optionFormData.option_type || 8 === e.optionFormData.option_type || 10 === e.optionFormData.option_type || 13 === e.optionFormData.option_type ? i("div", {
        staticClass: "select_block_box"
      }, e._l(e.otherSubOptions, function (t, a) {
        return i("div", {
          key: a,
          staticClass: "select_block_item",
          class: {
            block_item_active: t.id === e.demoNum
          },
          on: {
            click: function (i) {
              e.demoNum = t.id;
            }
          }
        }, [e._v(" " + e._s(e._f("optionNameFilter")(t.option_name)) + " ")]);
      }), 0) : e._e(), 5 === e.optionFormData.option_type ? i("div", [i("el-select", {
        staticClass: "mr-10",
        attrs: {
          size: "small",
          placeholder: e.$lang.please_choose
        },
        on: {
          change: e.osArrChange
        },
        model: {
          value: e.demoGroup,
          callback: function (t) {
            e.demoGroup = t;
          },
          expression: "demoGroup"
        }
      }, [i("template", {
        slot: "prefix"
      }, [i("img", {
        staticStyle: {
          height: "20px",
          "margin-right": "10px",
          "margin-top": "10px"
        },
        attrs: {
          src: "/upload/common/system/" + e.demoGroup + ".svg",
          alt: ""
        }
      })]), e._l(e.osArr, function (t) {
        return i("el-option", {
          key: "os" + t.osGroup,
          attrs: {
            label: t.osGroup,
            value: t.osSvg
          }
        }, [i("img", {
          staticStyle: {
            height: "15px",
            marginRight: "10px"
          },
          attrs: {
            src: "/upload/common/system/" + t.osSvg + ".svg",
            alt: ""
          }
        }), e._v(e._s(t.osGroup) + " ")]);
      })], 2), i("el-select", {
        staticStyle: {
          width: "300px"
        },
        attrs: {
          size: "small",
          placeholder: e.$lang.please_choose
        },
        model: {
          value: e.demoStr,
          callback: function (t) {
            e.demoStr = t;
          },
          expression: "demoStr"
        }
      }, e._l(e.osVersionArr, function (e) {
        return i("el-option", {
          key: "os" + e,
          attrs: {
            label: e,
            value: e
          }
        });
      }), 1)], 1) : e._e(), 12 === e.optionFormData.option_type ? i("div", [i("div", {
        staticClass: "country_box"
      }, e._l(e.dataCenterArr, function (t, a) {
        return i("div", {
          key: a,
          staticClass: "country_item fl",
          class: {
            country_item_active: t.active,
            country_item_noarea: t.noarea
          },
          on: {
            click: function (i) {
              return e.cityHandleClick(t);
            }
          }
        }, [i("div", {
          staticClass: "country_item_innerbox"
        }, [i("img", {
          staticClass: "country_item_flag",
          attrs: {
            src: "/upload/common/country/" + t.country_code + ".png",
            alt: ""
          }
        }), i("div", {
          staticClass: "country_item_name"
        }, [e._v(e._s(t.city))])]), i("div", {
          staticClass: "w-100"
        }, [i("el-select", {
          staticStyle: {
            width: "100%"
          },
          attrs: {
            size: "mini"
          },
          model: {
            value: t.selected_area,
            callback: function (i) {
              e.$set(t, "selected_area", i);
            },
            expression: "cityItem.selected_area"
          }
        }, e._l(t.child, function (e, t) {
          return i("el-option", {
            key: t,
            attrs: {
              label: e,
              value: e
            }
          });
        }), 1)], 1)]);
      }), 0)]) : e._e()], 1)], 1)], 1) : e._e()], 1)], 1)], 1), 20 == e.optionFormData.option_type && e.domUpdate && 1 != e.updatePirce ? i("el-row", e._l(e.group_list, function (t, a) {
        return i("el-col", {
          key: t.id,
          staticClass: "group_div",
          attrs: {
            xs: 24,
            sm: 12,
            md: 8,
            lg: 4,
            xl: 4,
            span: 4
          }
        }, [i("div", {
          staticClass: "group_content"
        }, [i("div", {
          staticClass: "group_title"
        }, 0 == a ? [i("el-input", {
          staticClass: "title_input",
          attrs: {
            size: "mini",
            placeholder: "请输入分组名称"
          },
          model: {
            value: e.optionFormData.option_name,
            callback: function (t) {
              e.$set(e.optionFormData, "option_name", t);
            },
            expression: "optionFormData.option_name"
          }
        })] : [i("el-input", {
          staticClass: "title_input",
          attrs: {
            size: "mini",
            placeholder: "请输入分组名称"
          },
          model: {
            value: t.option_name,
            callback: function (i) {
              e.$set(t, "option_name", i);
            },
            expression: "item.option_name"
          }
        })], 1), i("ul", {
          staticClass: "group_center",
          attrs: {
            id: "group_center" + a
          }
        }, e._l(t.sub_son, function (o) {
          return i("li", {
            key: o.id,
            staticClass: "gc_list"
          }, [i("div", {
            staticClass: "gc_list_div"
          }, [i("i", {
            staticClass: "el-icon-sort"
          }), o.disabled ? i("el-input", {
            staticClass: "gc_input",
            class: o.checkSub ? "checkInput" : "",
            attrs: {
              size: "small",
              placeholder: "请输入"
            },
            on: {
              blur: function (i) {
                return e.inputBlur(a, o.option_name, t.id, o.id, t.sub_pid);
              },
              focus: function (t) {
                return e.inputFocus(o.id);
              }
            },
            model: {
              value: o.option_name,
              callback: function (t) {
                e.$set(o, "option_name", t);
              },
              expression: "itemSub.option_name"
            }
          }) : i("div", {
            staticClass: "disabled_input",
            class: o.checkSub ? "check_disabled_input" : "",
            on: {
              click: function (t) {
                return e.sub_input_click(a, o.id);
              }
            }
          }, [e._v(e._s(o.option_name))]), o.disabled ? e._e() : i("i", {
            staticClass: "el-icon-edit-outline",
            on: {
              click: function (t) {
                return e.edit_this(a, o.id, o.linkage_pid);
              }
            }
          }), i("i", {
            staticClass: "el-icon-delete",
            on: {
              click: function (t) {
                return e.del_list(a, o.id);
              }
            }
          }), o.checkSub ? i("i", {
            staticClass: "el-icon-caret-right"
          }) : e._e()], 1)]);
        }), 0), void 0 == t.sub_son || t.sub_son.length < 10 ? i("div", {
          staticClass: "add_list",
          on: {
            click: function (t) {
              return e.add_group(a);
            }
          }
        }, [i("span", [i("i", {
          staticClass: "el-icon-plus"
        }), e._v(" 添加同级")])]) : e._e(), e.$valIsNull(t.sub_son) || 0 == t.sub_son.length ? e._e() : i("div", {
          staticClass: "group_bottom_btn",
          on: {
            click: function (i) {
              return e.edit_group(t);
            }
          }
        }, [i("span", [e._v("编辑")])])])]);
      }), 1) : i("el-row", {
