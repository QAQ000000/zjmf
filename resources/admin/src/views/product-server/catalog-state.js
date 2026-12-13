      data: function () {
        return {
          seniorFlag: !1,
          customfields: [],
          pTypeOptions: [],
          isUsed: null,
          originUrl: "",
          alias: "",
          bmVerifyLoding: !1,
          baseAdd: sessionStorage.getItem("domain"),
          now: "",
          photos: [r("a6ea"), r("baaf"), r("07c1")],
          tableLoading: !1,
          batchSelectedIds: [],
          batchDialogVisible: !1,
          batchSaving: !1,
          batchListRequest: 0,
          batchEnabled: {},
          batchValues: {},
          batchErrors: [],
          batchErrorMessage: "",
          batchFields: [
            {key: "allow_qty", label: "允许一次购买多数量", options: [{label: "开启", value: 1}, {label: "关闭", value: 0}]},
            {key: "hidden", label: "商品显示状态", options: [{label: "显示", value: 0}, {label: "隐藏", value: 1}]},
            {key: "is_truename", label: "购买需要实名认证", options: [{label: "开启", value: 1}, {label: "关闭", value: 0}]},
            {key: "is_bind_phone", label: "购买需要绑定手机", options: [{label: "开启", value: 1}, {label: "关闭", value: 0}]},
            {key: "clientscount", label: "单个客户最大购买数量"},
            {key: "clientscount_rule", label: "购买数量计算规则", options: [{label: "账户中任意状态的产品数量", value: 0}, {label: "账户中激活状态的产品数量", value: 1}]},
            {key: "cancel_control", label: "允许客户申请停用", options: [{label: "允许", value: 1}, {label: "禁止", value: 0}]},
            {key: "catalog_publication", label: "公开介绍（SEO/GEO）", defaultValue: 1, options: [{label: "开启（同时开启所属分组）", value: 1}, {label: "关闭（仅所选商品）", value: 0}]}
          ],
          search: {
            keywords: "",
            timer: null
          },
          tableData: [],
          expandRows: [],
          addProductDialog: !1,
          formData: {
            productname: void 0,
            type: void 0,
            gid: void 0,
            ptype: void 0
          },
          addProductRules: {
            productname: [{
              required: !0,
              message: this.$lang.please_enter_commodity_name,
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: this.$lang.please_select_commodity_type,
              trigger: "change"
            }],
            gid: [{
              required: !0,
              message: this.$lang.please_select_commodity_group,
              trigger: "change"
            }],
            ptype: [{
              required: !0,
              message: this.$lang.please_select_member_center_navigation_classification,
              trigger: "change"
            }]
          },
          typeOptions: [],
          gidOptions: [],
          productId: void 0,
          copyProductDialog: !1,
          copyProductFormData: {
            existingproduct: void 0,
            newproductname: void 0
          },
          copyProductFormRules: {
            existingproduct: [{
              required: !0,
              message: this.$lang.please_select_available_goods,
              trigger: "change"
            }],
            newproductname: [{
              required: !0,
              message: this.$lang.please_enter_new_product_name,
              trigger: "blur"
            }]
          },
          existingproductOptions: [],
          pid: void 0,
          btnLoading: !1,
          addGroupVis: !1,
          addGroupForm: {
            publication: undefined,
            type: 1,
            name: "",
            headline: "",
            tagline: "",
            order_frm_tpl: void 0,
            tpl_type: "default",
            hidden: 0,
            id: void 0,
            gid: void 0,
            alias: "",
            is_upstream: "",
            zjmf_api_id: ""
          },
          cart_themes: [],
          addGroupFormRules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_a_group_name,
              trigger: "blur"
            }],
            gid: [{
              required: !0,
              message: this.$lang.please_select_the_first_level_group,
              trigger: "change"
            }]
          },
          createType: "1",
          firstGroups: [],
          asyncOsDialog: !1,
          asyncOsTableLoading: !1,
          asyncOsTableData: [],
          asyncSelectedData: []
        };
      },
