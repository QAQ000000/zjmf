      data: function () {
        return {
          prePage: this.$route.query.prePage,
          optionType: Number(this.$route.query.optionType),
          optType: this.$route.query.optType,
          groupId: this.$route.query.groupId,
          optionId: this.$route.query.optionId,
          pid: this.$route.query.pid,
          optionFormData: {
            option_name: "",
            option_type: 1,
            addoptionname: "",
            addsortorder: 0,
            addhidden: !1,
            notes: "",
            qty_maximum: void 0,
            qty_minimum: void 0,
            qty_stage: 1,
            unit: "",
            senior: 0
          },
          optionRules: {
            option_name: [{
              required: !0,
              message: this.$lang.please_input_configuration_item_name,
              trigger: "blur"
            }],
            option_type: [{
              required: !0,
              message: this.$lang.please_input_configuration_item_type,
              trigger: "change"
            }],
            addoptionname: [{
              required: !0,
              message: this.$lang.please_input_subitem_name,
              trigger: "blur"
            }],
            qty_stage: [{
              required: !0,
              message: this.$lang.please_input_number_ladder,
              trigger: "blur"
            }],
            addsortorder: [],
            addhidden: []
          },
          option_typeOptions: [],
          payTypeTitleList: [{
            label: this.$lang.onetime,
            value: "onetime"
          }, {
            label: this.$lang.hour,
            value: "hour"
          }, {
            label: this.$lang.day,
            value: "day"
          }, {
            label: this.$lang.on_trial,
            value: "ontrial"
          }, {
            label: this.$lang.monthly_payment,
            value: "monthly"
          }, {
            label: this.$lang.quarterly_payment,
            value: "quarterly"
          }, {
            label: this.$lang.half_a_year,
            value: "semiannually"
          }, {
            label: this.$lang.annual_payment,
            value: "annually"
          }, {
            label: this.$lang.two_year,
            value: "biennially"
          }, {
            label: this.$lang.three_year,
            value: "triennially"
          }, {
            label: this.$lang.four_year,
            value: "fourly"
          }, {
            label: this.$lang.five_year,
            value: "fively"
          }, {
            label: this.$lang.six_year,
            value: "sixly"
          }, {
            label: this.$lang.seven_year,
            value: "sevenly"
          }, {
            label: this.$lang.eight_year,
            value: "eightly"
          }, {
            label: this.$lang.nine_year,
            value: "ninely"
          }, {
            label: this.$lang.ten_year,
            value: "tenly"
          }],
          setupPriceCodeArr: ["osetupfee", "hsetupfee", "dsetupfee", "ontrialfee", "msetupfee", "qsetupfee", "ssetupfee", "asetupfee", "bsetupfee", "tsetupfee", "foursetupfee", "fivesetupfee", "sixsetupfee", "sevensetupfee", "eightsetupfee", "ninesetupfee", "tensetupfee"],
          priceCodeArr: ["onetime", "hour", "day", "ontrial", "monthly", "quarterly", "semiannually", "annually", "biennially", "triennially", "fourly", "fively", "sixly", "sevenly", "eightly", "ninely", "tenly"],
          subOptionList: [],
          moneyTypeList: ["RMB", "$"],
          payTypeValueList: [{
            payTypeValue: "onetime",
            payValue: ""
          }, {
            payTypeValue: "hour",
            payValue: ""
          }, {
            payTypeValue: "day",
            payValue: ""
          }, {
            payTypeValue: "ontrial",
            payValue: ""
          }, {
            payTypeValue: "monthly",
            payValue: ""
          }, {
            payTypeValue: "quarterly",
            payValue: ""
          }, {
            payTypeValue: "semiannually",
            payValue: ""
          }, {
            payTypeValue: "annually",
            payValue: ""
          }, {
            payTypeValue: "biennially",
            payValue: ""
          }, {
            payTypeValue: "triennially",
            payValue: ""
          }, {
            payTypeValue: "fourly",
            payValue: ""
          }, {
            payTypeValue: "fively",
            payValue: ""
          }, {
            payTypeValue: "sixly",
            payValue: ""
          }, {
            payTypeValue: "sevenly",
            payValue: ""
          }, {
            payTypeValue: "eightly",
            payValue: ""
          }, {
            payTypeValue: "ninely",
            payValue: ""
          }, {
            payTypeValue: "tenly",
            payValue: ""
          }],
          btnLoading: !1,
          demoStr: "",
          demoNum: 0,
          demoGroup: "",
          osArr: [],
          osVersionArr: [],
          dataCenterArr: [],
          otherSubOptions: [],
          priceTypeArr: [],
          asyncBtnLoading: !1,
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
          calcTimer: null,
          priceSubOptionList: {
            nopromo: [],
            year: [],
            large: [],
            rule1: [],
            rule2: []
          },
          group_list: [],
          updateSubId: void 0,
          updateSubIndex: void 0,
          getFocus: !1,
          domUpdate: !0,
          addPushIndex: 0,
          saveDown: !1,
          dialogVisible: !1,
          diaUrl: "",
          titleHide: Boolean(this.$route.query.titleHide),
          updateIDom: !1,
          pageLoading: !0,
          iLoading: !0,
          showIDom: !1,
          updatePirce: void 0
        };
      },
