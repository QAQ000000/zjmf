        staticStyle: {
          padding: "0 10px"
        }
      }, [e.titleHide ? e._e() : i("h2", [e._v(e._s(e.$lang.configurable_options))]), e.titleHide ? e._e() : i("el-divider"), i("el-form", {
        ref: "elForm",
        attrs: {
          model: e.optionFormData,
          rules: e.optionRules,
          "label-width": "120px"
        }
      }, [i("el-row", [i("el-col", {
        attrs: {
          xs: 24,
          sm: 24,
          md: 16
        }
      }, [i("el-row", [i("el-col", {
        attrs: {
          xs: 24,
          sm: 24,
          md: 12
        }
      }, [i("el-form-item", {
        attrs: {
          label: e.$lang.configuration_optione_name,
          prop: "option_name"
        }
      }, [i("span", {
        attrs: {
          slot: "label"
        },
        slot: "label"
      }, [e._v(" " + e._s(e.$lang.configuration_optione_name) + " "), i("el-popover", {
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
      }, [e._v(e._s(e.$lang.configuration_item_tips_text))]), i("el-col", {
        staticClass: "tar",
        attrs: {
          span: 24
        }
      }, [i("el-link", {
        attrs: {
          href: "https://www.idcsmart.com/wiki_list/681.html",
          type: "primary",
          target: "blank"
        }
      }, [e._v(e._s(e.$lang.help_document))])], 1)], 1), i("i", {
        staticClass: "el-icon-question blue_qus",
        attrs: {
          slot: "reference"
        },
        slot: "reference"
      })], 1)], 1), i("el-input", {
        style: {
          width: "100%"
        },
        attrs: {
          size: "small",
          placeholder: e.$lang.please_input_configuration_item_name,
          clearable: ""
        },
        model: {
          value: e.optionFormData.option_name,
          callback: function (t) {
            e.$set(e.optionFormData, "option_name", t);
          },
          expression: "optionFormData.option_name"
        }
      })], 1)], 1), 1 != e.updatePirce ? i("el-col", {
        attrs: {
          xs: 24,
          sm: 24,
          md: 8
        }
      }, [i("el-form-item", {
        attrs: {
          label: e.$lang.configuration_item_type,
          prop: "option_type"
        }
      }, [i("el-select", {
        style: {
          width: "100%"
        },
        attrs: {
          size: "small",
          placeholder: e.$lang.please_input_configuration_item_type,
          clearable: ""
        },
        on: {
          change: e.optionTypeChange
        },
        model: {
          value: e.optionFormData.option_type,
          callback: function (t) {
            e.$set(e.optionFormData, "option_type", t);
          },
          expression: "optionFormData.option_type"
        }
      }, e._l(e.option_typeOptions, function (e, t) {
        return i("el-option", {
          key: t,
          attrs: {
            label: e.name_zh,
            value: e.id
          }
        });
      }), 1), 5 !== e.optionType || "dcim" !== e.prePage && "dcimcloud" !== e.prePage ? e._e() : i("el-button", {
        staticStyle: {
          "margin-left": "10px"
        },
        attrs: {
          size: "small",
          loading: e.asyncBtnLoading
        },
        on: {
          click: e.asyncOsApi
        }
      }, [e._v(e._s(e.$lang.synchronous_operating_system))])], 1)], 1) : e._e(), i("el-col", {
        attrs: {
          sm: 24,
          md: 4
        }
      }, [i("el-form-item", {
        attrs: {
          label: e.$lang.advanced_setting
        }
      }, [i("el-checkbox", {
        attrs: {
          "true-label": 1,
          "false-label": 0
        },
        model: {
          value: e.optionFormData.senior,
          callback: function (t) {
            e.$set(e.optionFormData, "senior", t);
          },
          expression: "optionFormData.senior"
        }
      })], 1)], 1), i("el-row", {
        staticStyle: {
          "margin-top": "52px"
        }
      }, [1 == e.optionFormData.senior ? i("el-col", {
        attrs: {
          sm: 24,
          md: 12
        }
      }, [i("el-form-item", {
        attrs: {
          label: e.$lang.optionexplain
        }
      }, [i("el-input", {
        style: {
          width: "100%"
        },
        attrs: {
          size: "small",
          placeholder: e.$lang.enter_remarks,
          clearable: ""
        },
        model: {
          value: e.optionFormData.notes,
          callback: function (t) {
            e.$set(e.optionFormData, "notes", t);
          },
          expression: "optionFormData.notes"
        }
      })], 1)], 1) : e._e(), 1 == e.optionFormData.senior ? i("el-col", {
        attrs: {
          sm: 24,
          md: 12
        }
      }, [i("el-form-item", {
        attrs: {
          label: e.$lang.option_tail_text
        }
      }, [i("span", {
        attrs: {
          slot: "label"
        },
        slot: "label"
      }, [e._v(" " + e._s(e.$lang.option_tail_text) + " "), i("el-popover", {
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
      }, [e._v(e._s(e.$lang.option_tail_text))])], 1), i("i", {
        staticClass: "el-icon-question blue_qus",
        attrs: {
          slot: "reference"
        },
        slot: "reference"
      })], 1)], 1), i("el-input", {
        style: {
          width: "60%"
        },
        attrs: {
          size: "small",
          placeholder: e.$lang.enter_option_tail_text,
          clearable: ""
        },
        model: {
          value: e.optionFormData.unit,
          callback: function (t) {
            e.$set(e.optionFormData, "unit", t);
          },
          expression: "optionFormData.unit"
        }
      })], 1)], 1) : e._e(), 1 != e.optionFormData.senior || 4 != e.optionFormData.option_type && 7 != e.optionFormData.option_type && 9 != e.optionFormData.option_type && 11 != e.optionFormData.option_type && 14 != e.optionFormData.option_type && 15 != e.optionFormData.option_type && 16 != e.optionFormData.option_type && 17 != e.optionFormData.option_type && 18 != e.optionFormData.option_type && 19 != e.optionFormData.option_type ? e._e() : i("el-col", {
        attrs: {
          sm: 24,
          md: 12
        }
      }, [i("el-form-item", {
        attrs: {
          label: e.$lang.number_ladder,
          prop: "qty_stage"
        }
      }, [i("el-input-number", {
        staticStyle: {
          width: "40%"
        },
        attrs: {
          size: "small",
          controls: !1,
          min: 1,
          max: 99999
        },
        model: {
          value: e.optionFormData.qty_stage,
          callback: function (t) {
            e.$set(e.optionFormData, "qty_stage", t);
          },
          expression: "optionFormData.qty_stage"
        }
      })], 1)], 1), 1 == e.optionFormData.senior ? i("el-col", {
        attrs: {
          sm: 24,
          md: 12
        }
      }, [i("el-form-item", {
        attrs: {
          label: e.$lang.automatic_price_calculation
        }
      }, [i("span", {
        attrs: {
          slot: "label"
        },
        slot: "label"
      }, [e._v(" " + e._s(e.$lang.automatic_price_calculation) + " "), i("el-popover", {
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
      }, [e._v(e._s(e.$lang.automatic_price_calculation_tips_text))])], 1), i("i", {
        staticClass: "el-icon-question blue_qus",
        attrs: {
          slot: "reference"
        },
        slot: "reference"
      })], 1)], 1), i("el-select", {
        attrs: {
          size: "small",
          placeholder: e.$lang.please_set_price_automatically
        },
        on: {
          change: e.planSelectChange
        },
        model: {
          value: e.pricePlan,
          callback: function (t) {
            e.pricePlan = t;
          },
          expression: "pricePlan"
        }
      }, e._l(e.plans, function (t, a) {
        return i("el-option", {
          key: "plan" + a,
          attrs: {
            value: t.value,
            label: "close" === t.value ? e.$lang.closed_text : t.label
          }
        }, [e._v(e._s(t.label))]);
      }), 1)], 1)], 1) : e._e()], 1)], 1)], 1), i("el-col", {
