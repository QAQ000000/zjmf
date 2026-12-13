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
