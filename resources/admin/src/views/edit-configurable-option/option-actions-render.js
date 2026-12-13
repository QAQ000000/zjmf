        staticClass: "mt-20",
        attrs: {
          xs: 18,
          sm: 12,
          md: 12,
          lg: 12,
          xl: 12
        }
      }, [i("el-form-item", {
        attrs: {
          label: e.$lang.add_child,
          prop: e.optionId ? "" : "addoptionname"
        }
      }, [i("span", {
        attrs: {
          slot: "label"
        },
        slot: "label"
      }, [e._v(" " + e._s(e.$lang.configuration_item_name) + " "), i("el-popover", {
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
          placeholder: e.$lang.please_input_subitem_name,
          clearable: ""
        },
        model: {
          value: e.optionFormData.addoptionname,
          callback: function (t) {
            e.$set(e.optionFormData, "addoptionname", t);
          },
          expression: "optionFormData.addoptionname"
        }
      })], 1)], 1) : e._e(), 3 !== e.optionFormData.option_type ? i("el-col", {
        staticClass: "tac mt-20",
        attrs: {
          xs: 4,
          sm: 2,
          md: 2,
          lg: 2,
          xl: 2
        }
      }, [i("el-form-item", {
        attrs: {
          "label-width": "0",
          prop: "addsortorder"
        }
      }, [i("el-input", {
        style: {
          width: "100%"
        },
        attrs: {
          size: "small"
        },
        model: {
          value: e.optionFormData.addsortorder,
          callback: function (t) {
            e.$set(e.optionFormData, "addsortorder", t);
          },
          expression: "optionFormData.addsortorder"
        }
      })], 1)], 1) : e._e(), 3 !== e.optionFormData.option_type ? i("el-col", {
        staticClass: "tac mt-20",
        attrs: {
          xs: 2,
          sm: 2,
          md: 2,
          lg: 2,
          xl: 2
        }
      }, [i("el-form-item", {
        attrs: {
          "label-width": "0",
          prop: "addhidden"
        }
      }, [i("el-checkbox", {
        model: {
          value: e.optionFormData.addhidden,
          callback: function (t) {
            e.$set(e.optionFormData, "addhidden", t);
          },
          expression: "optionFormData.addhidden"
        }
      })], 1)], 1) : e._e()] : e._e()], 2)], 1), i("el-row", {
        staticClass: "mt-10 mb-10"
      }, [i("el-col", {
        staticClass: "tac",
        attrs: {
          xs: 24,
          sm: 24,
          md: 24,
          lg: 24,
          xl: 24
        }
      }, [20 != e.optionFormData.option_type || 1 == e.updatePirce ? i("el-button", {
        attrs: {
          size: "small",
          type: "primary",
          loading: e.btnLoading
        },
        on: {
          click: e.saveEditSubmitForm
        }
      }, [e._v(e._s(e.optionId ? e.$lang.save_the_changes : e.$lang.confirm_add) + " ")]) : i("el-button", {
        attrs: {
          size: "small",
          type: "primary",
          loading: e.btnLoading
        },
        on: {
          click: e.saveConfigOptionInfo
        }
      }, [e._v(e._s(e.optionId ? e.$lang.save_the_changes : e.$lang.confirm_add) + " ")]), e.$valIsNull(e.updatePirce) ? i("el-button", {
        attrs: {
          size: "small"
        },
        on: {
          click: e.backtHandleClick
        }
      }, [e._v(e._s(e.$lang.shut_down))]) : e._e()], 1)], 1), i("el-dialog", {
        attrs: {
          title: "提示",
          visible: e.dialogVisible,
          width: "80%"
        },
        on: {
          "update:visible": function (t) {
            e.dialogVisible = t;
          },
          close: e.handleClose
        }
      }, [e.iLoading ? i("div", {
        directives: [{
          name: "loading",
          rawName: "v-loading",
          value: !0,
          expression: "true"
        }],
        staticStyle: {
          width: "100%",
          height: "200px"
        }
      }) : e._e(), e.updateIDom ? i("iframe", {
        directives: [{
          name: "show",
          rawName: "v-show",
          value: e.showIDom,
          expression: "showIDom"
        }],
        staticClass: "diaIframe",
        attrs: {
          src: e.diaUrl
        }
      }) : e._e()])], 1);
