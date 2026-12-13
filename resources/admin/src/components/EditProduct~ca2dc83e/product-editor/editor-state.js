      data: function () {
        var e = this,
          t = function (t, r, c) {
            if ("1" == e.editProductFormData.host_rule_num || "1" == e.editProductFormData.host_rule_upper || "1" == e.editProductFormData.host_rule_lower) return c();
            c(new Error(e.$lang.choose_least_one_t));
          },
          r = function (t, r, c) {
            if ("1" == e.editProductFormData.password_rule_upper || "1" == e.editProductFormData.password_rule_num || "1" == e.editProductFormData.password_rule_lower || "1" == e.editProductFormData.password_rule_special) return c();
            c(new Error(e.$lang.choose_least_one_t));
          };
        return {
          upstream_auto_setup: "",
          isResource: void 0,
          productNumCalcRules: [{
            name: "账户中任意状态的产品数量",
            id: 0
          }, {
            name: "账户中激活状态的产品数量",
            id: 1
          }],
          pullingFlag: !1,
          edition: 0,
          defaultProps: {
            children: "child",
            label: "name"
          },
          pTypeOptions: [],
          prePage: this.$route.query.prePage,
          labelWidth: window.document.body.clientWidth > 768 ? "180px" : null,
          screenWidth: document.body.clientWidth,
          productId: void 0,
          activeName: "details",
          upper_reaches_idOptions: [],
          editProductFormData: {
            publication: undefined,
            clientscount_rule: 0,
            pay_ontrial_num_rule: 0,
            ptype: void 0,
            upper_reaches_id: "",
            product_shopping_url: "",
            product_group_url: "",
            clientscount: 0,
            cancel_control: 0,
            afpid: "",
            affiliate_enabled: 0,
            affiliate_bates: 0,
            affiliate_type: 1,
            affiliate_is_renew: void 0,
            affiliate_renew: 0,
            affiliate_renew_type: 1,
            name: void 0,
            type: void 0,
            gid: void 0,
            description: void 0,
            welcome_email: void 0,
            stock_control: 0,
            qty: void 0,
            is_featured: 0,
            hidden: 0,
            retired: 0,
            pay_type: "free",
            pay_method: void 0,
            allow_qty: 0,
            auto_terminate_email: void 0,
            pay_ontrial_status: 0,
            pay_ontrial_condition: [],
            pay_ontrial_cycle: void 0,
            pay_ontrial_num: 0,
            configoptionlinks: [],
            upgradepackages: void 0,
            config_options_upgrade: 0,
            upgrade_email: void 0,
            pay_day_cycle: 30,
            pay_hour_cycle: 720,
            affiliate_pay_type: void 0,
            affiliate_pay_amount: 0,
            affiliateonetime: 0,
            server_group: void 0,
            auto_setup: void 0,
            host_show: 0,
            host_prefix: "ser",
            host_rule_upper: 0,
            host_rule_lower: 0,
            host_rule_num: 1,
            host_rule_len_num: 10,
            password_show: 0,
            password_rule_len_num: 12,
            password_rule_upper: 0,
            password_rule_lower: 0,
            password_rule_num: 0,
            password_rule_special: 0,
            addfieldname: void 0,
            addfieldtype: void 0,
            addcustomfielddesc: void 0,
            addregexpr: void 0,
            addfieldoptions: void 0,
            addsortorder: void 0,
            addadminonly: 0,
            addrequired: 0,
            addshoworder: 0,
            addshowinvoice: 0,
            addshowdetail: 0,
            groupid: void 0,
            api_type: void 0,
            upstream_price_type: void 0,
            upstream_price_value: void 0,
            is_truename: 0,
            upstream_pid: 0,
            pay_ontrial_cycle_type: "day"
          },
          editProductFormRules: {
            ptype: [{
              required: !0,
              message: this.$lang.select_foreground_navigation_page,
              trigger: "change"
            }],
            host_rule_num: [{
              validator: t,
              trigger: "change"
            }],
            password_rule_upper: [{
              validator: r,
              trigger: "change"
            }],
            name: [{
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
            pay_method: [{
              required: !0,
              message: this.$lang.select_payment_method,
              trigger: "change"
            }],
            affiliate_pay_type: [{
              required: !0,
              message: this.$lang.select_custom_commission_settings,
              trigger: "change"
            }],
            affiliate_pay_amount: [{
              required: !0,
              message: this.$lang.enter_recommended_payment_amount,
              trigger: "blur"
            }],
            host_prefix: [{
              required: !1,
              pattern: /^[a-zA-Z-]{1,9}$/,
              message: this.$lang.please_enter_letter_two,
              trigger: "blur"
            }],
            affiliate_renew: [{
              required: !0,
              message: this.$lang.fill_number,
              trigger: "blur"
            }],
            affiliate_reorder: [{
              required: !0,
              message: this.$lang.fill_number,
              trigger: "blur"
            }],
            affiliate_delay_commission: [{
              required: !0,
              message: this.$lang.eenter_number_days_deferred_order_payment,
              trigger: "blur"
            }],
            affiliate_withdraw: [{
              required: !0,
              message: this.$lang.enter_minimum_withdrawal_amount,
              trigger: "blur"
            }],
            affiliate_cookie: [{
              required: !0,
              message: this.$lang.enter_cookie,
              trigger: "blur"
            }],
            affiliate_bates: [{
              required: !0,
              message: this.$lang.fill_number,
              trigger: "blur"
            }],
            affiliate_bonusde_posit: [{
              required: !0,
              message: this.$lang.fill_activation_gift,
              trigger: "blur"
            }],
            affiliate_renew_type: [{
              required: !0,
              message: this.$lang.select_second_type,
              trigger: "change"
            }],
            affiliate_type: [{
              required: !0,
              message: this.$lang.select_referral_plan_type,
              trigger: "change"
            }],
            affiliate_reorder_type: [{
              required: !0,
              message: this.$lang.select_second_order,
              trigger: "change"
            }]
          },
          typeOptions: [],
          gidOptions: [],
          welcomeemailOptions: [],
          pay_typeOptions: [],
          pay_methodOptions: [{
            label: this.$lang.prepayment,
            value: "prepayment"
          }],
          pay_ontrial_conditionOptions: {},
          auto_terminate_emailOptions: [],
          configoptionlinksOptions: [],
          upgradepackagesOptions: [],
          upgradeemailOptions: [],
          currencies: [],
          pricing: [],
          tableData: [],
          currencyCode: ["onetime", "hour", "day", "ontrial", "monthly", "quarterly", "semiannually", "annually", "biennially", "triennially", "fourly", "fively", "sixly", "sevenly", "eightly", "ninely", "tenly", "osetupfee", "hsetupfee", "dsetupfee", "ontrialfee", "msetupfee", "qsetupfee", "ssetupfee", "asetupfee", "bsetupfee", "tsetupfee", "foursetupfee", "fivesetupfee", "sixsetupfee", "sevensetupfee", "eightsetupfee", "ninesetupfee", "tensetupfee"],
          customfields: [],
          type_listOption: [],
          affiliatepaytypeOptions: [],
          hierarchy_cats: [],
          prop: {
            label: "name",
            children: "child"
          },
          addClassDialog: !1,
          addClassFormData: {
            title: void 0,
            description: void 0
          },
          addClassFormRules: {
            catid: [{
              required: !0,
              message: this.$lang.select_category,
              trigger: "change"
            }],
            title: [{
              required: !0,
              message: this.$lang.enter_classify_name,
              trigger: "blur"
            }]
          },
          uploadDialog: !1,
          uploadFormData: {},
          uploadFormRules: {
            catid: [{
              required: !0,
              message: this.$lang.select_category,
              trigger: "change"
            }],
            title: [{
              required: !0,
              message: this.$lang.enter_classify_name,
              trigger: "blur"
            }]
          },
          server_groupOptions: [],
          auto_setupOptions: [{
            label: this.$lang.nonautomatic,
            value: ""
          }, {
            label: this.$lang.automatic_after_payment,
            value: "payment"
          }, {
            label: this.$lang.open_order_without_payment,
            value: "order"
          }],
          affiliate_renewOptions: [{
            label: this.$lang.sum,
            value: 1
          }, {
            label: this.$lang.percentage,
            value: 2
          }],
          affiliateOptions: [{
            label: this.$lang.fixed_amount,
            value: 1
          }, {
            label: this.$lang.percentage,
            value: 2
          }],
          modulesList: [],
          product: {},
          hasDefault: !0,
          defaultTableData: [],
          defaultPid: [],
          defaultGroup: {},
          globalTableData: [],
          globalPid: [],
          globalGroup: [],
          globalConfig: [{
            group: {},
            data: []
          }],
          saveLoading: !1,
          preWindow: null,
          moduleMeta: {
            APIVersion: "",
            HelpDoc: ""
          },
          typeArr: [],
          api_typeOptions: [],
          UpstreamProductsOptions: [],
          syncLoading: !1,
          serverGroup: void 0,
          tempTableData: [],
          optType: 1,
          product_type: {},
          upstream_pay_ontrial_condition: [],
          upstreamProdcutInfo: {
            currency: "",
            rate: "",
            upstream_currency: ""
          },
          btnLoading: !1,
          groupDialog: !1,
          groupFormData: {
            name: void 0,
            description: void 0,
            p_id: [this.$route.query.id],
            global: 0
          },
          groupRules: {
            name: [{
              required: !0,
              message: this.$lang.group_name1_pla,
              trigger: "blur"
            }],
            description: [{
              required: !0,
              message: this.$lang.enter_describe,
              trigger: "blur"
            }],
            p_id: []
          },
          tableLoading: !1,
          savedApiType: "",
          flag: {
            type: 1,
            bates: ""
          },
          pricePlan: "close",
          plans: [{
            value: "nopromo",
            label: this.$lang.no_discount
          }, {
            value: "year",
            label: this.$lang.annual_payment_discount
          }, {
            value: "large",
            label: this.$lang.big_discount
          }, {
            value: "rule1",
            label: this.$lang.rule1
          }, {
            value: "rule2",
            label: this.$lang.rule2
          }, {
            value: "close",
            label: this.$lang.turn_off_automatic_price_calculation
          }],
          timer: "",
          priceTableData: {
            nopromo: [],
            year: [],
            large: [],
            rule1: [],
            rule2: []
          },
          professionalFunc: ["seniorConfig", "marketingPush", "InvoiceContract", "Oauth"],
          zero: "-",
          zjmf_cw_license_type: 1,
          zjmfApitypeShow: ""
        };
      },
