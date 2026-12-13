// Baseline module f4f4 in js/AutomaticTasks~3dfaf398.8ffdff17.js:1:180
export default function (e, t, i) {
  "use strict";

  i.r(t);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    _ = (i("a9e3"), i("96cf"), i("1da1")),
    n = i("b85c"),
    o = i("1185"),
    l = i("684a"),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.timed_task
      },
      components: {
        timingResults: o["default"]
      },
      data: function () {
        var e = function (e, t, i) {
          /^[1-9]\d*(\.\d+)?$/.test(t) ? i() : i(new Error("请输入0以上的数字"));
        };
        return {
          val1: "",
          val2: "",
          val3: "",
          val4: "",
          val5: "",
          switcha: "0",
          activeName: "first",
          labelWidth: window.document.body.clientWidth > 768 ? "150px" : null,
          alertText: "",
          alertStatus: "",
          diffRunTime: 0,
          lastRunTimeOver: "",
          formData: {
            marking_cron_command: "",
            cron_command: void 0,
            cron_day_start_time: void 0,
            cron_host_suspend: "0",
            cron_host_suspend_time: void 0,
            cron_host_suspend_send: "0",
            cron_host_unsuspend: "0",
            cron_host_unsuspend_send: "0",
            cron_host_terminate: "0",
            cron_host_terminate_time: void 0,
            cron_invoice_create_default_days: "",
            cron_invoice_recharge_delete: "0",
            cron_invoice_recharge_delete1: "",
            advancedSettings: "0",
            cron_invoice_create_hour: void 0,
            cron_invoice_create_day: void 0,
            cron_invoice_create_monthly: void 0,
            cron_invoice_create_quarterly: void 0,
            cron_invoice_create_semiannually: void 0,
            cron_invoice_create_annually: void 0,
            cron_invoice_create_biennially: void 0,
            cron_invoice_create_triennially: void 0,
            cron_invoice_create_fourly: void 0,
            cron_invoice_create_fively: void 0,
            cron_invoice_create_sixly: void 0,
            cron_invoice_create_sevenly: void 0,
            cron_invoice_create_eightly: void 0,
            cron_invoice_create_ninely: void 0,
            cron_invoice_create_tenly: void 0,
            cron_invoice_pay_email: "0",
            cron_invoice_unpaid_email: void 0,
            cron_invoice_first_overdue_email: "",
            cron_invoice_second_overdue_email: "",
            cron_invoice_third_overdue_email: "",
            cron_ticket_close_time: "",
            cron_client_delete: "0",
            cron_client_delete_time: void 0,
            cron_other_cancel_request: "0",
            cron_other_client_update: 2,
            cron_order_unpaid_time: 0,
            cron_order_unpaid_action: "Cancelled",
            cron_host_terminate_high: "0",
            cron_host_terminate_time_hostingaccount: 0,
            cron_host_terminate_time_server: 0,
            cron_host_terminate_time_cloud: 0,
            cron_host_terminate_time_dcimcloud: 0,
            cron_host_terminate_time_dcim: 0,
            cron_host_terminate_time_software: 0,
            cron_host_terminate_time_cdn: 0,
            cron_host_terminate_time_other: 0,
            cron_credit_limit_suspend_time: void 0,
            cron_credit_limit_invoice_unpaid_email: void 0,
            cron_credit_limit_invoice_first_overdue_email: void 0,
            cron_credit_limit_invoice_second_overdue_email: void 0,
            cron_credit_limit_invoice_third_overdue_email: void 0,
            cron_order_unpaid_time_high: "0",
            cron_invoice_recharge_delete_time: 0
          },
          rules: {
            cron_order_unpaid_time: [{
              required: !0,
              message: this.$lang.please_enter_del_cancel_order,
              trigger: "blur"
            },, {
              pattern: /^[1-9]\d{0,9}$/,
              message: this.$lang.must_greater_than_zero,
              trigger: "blur"
            }],
            cron_command: [{
              required: !1,
              message: this.$lang.please_enter,
              trigger: "blur"
            }],
            cron_day_start_time: [],
            cron_host_suspend: [],
            cron_host_suspend_time: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }],
            cron_host_suspend_send: [],
            cron_host_unsuspend: [],
            cron_host_unsuspend_send: [],
            cron_host_terminate: [],
            cron_host_terminate_time: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }],
            cron_invoice_create_default_days: [{
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_number_tips_text,
              trigger: "blur"
            }],
            cron_invoice_create_hour: [],
            cron_invoice_create_day: [],
            cron_invoice_create_monthly: [],
            cron_invoice_create_quarterly: [],
            cron_invoice_create_semiannually: [],
            cron_invoice_create_annually: [],
            cron_invoice_create_biennially: [],
            cron_invoice_create_triennially: [],
            cron_invoice_create_fourly: [],
            cron_invoice_create_fively: [],
            cron_invoice_create_sixly: [],
            cron_invoice_create_sevenly: [],
            cron_invoice_create_eightly: [],
            cron_invoice_create_ninely: [],
            cron_invoice_create_tenly: [],
            cron_invoice_pay_email: [],
            cron_invoice_unpaid_email: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }],
            cron_invoice_first_overdue_email: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }],
            cron_invoice_second_overdue_email: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }],
            cron_invoice_third_overdue_email: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }],
            cron_ticket_close_time: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }],
            cron_invoice_recharge_delete_time: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }],
            cron_client_delete_time: [{
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_number_six_tips_text,
              trigger: "blur"
            }],
            cron_credit_limit_suspend_time: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }, {
              validator: e,
              trigger: "blur"
            }],
            cron_credit_limit_invoice_unpaid_email: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }, {
              validator: e,
              trigger: "blur"
            }],
            cron_credit_limit_invoice_first_overdue_email: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }, {
              validator: e,
              trigger: "blur"
            }],
            cron_credit_limit_invoice_second_overdue_email: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }, {
              validator: e,
              trigger: "blur"
            }],
            cron_credit_limit_invoice_third_overdue_email: [{
              required: !0,
              pattern: /^(0|[1-9]\d{0,9})$/,
              message: this.$lang.please_enter_integer,
              trigger: "blur"
            }, {
              validator: e,
              trigger: "blur"
            }],
            cron_other_cancel_request: [],
            cron_other_client_update: []
          },
          cron_day_start_timeOptions: [{
            label: "0:00",
            value: 0
          }, {
            label: "1:00",
            value: 1
          }, {
            label: "2:00",
            value: 2
          }, {
            label: "3:00",
            value: 3
          }, {
            label: "4:00",
            value: 4
          }, {
            label: "5:00",
            value: 5
          }, {
            label: "6:00",
            value: 6
          }, {
            label: "7:00",
            value: 7
          }, {
            label: "8:00",
            value: 8
          }, {
            label: "9:00",
            value: 9
          }, {
            label: "10:00",
            value: 10
          }, {
            label: "11:00",
            value: 11
          }, {
            label: "12:00",
            value: 12
          }, {
            label: "13:00",
            value: 13
          }, {
            label: "14:00",
            value: 14
          }, {
            label: "15:00",
            value: 15
          }, {
            label: "16:00",
            value: 16
          }, {
            label: "17:00",
            value: 17
          }, {
            label: "18:00",
            value: 18
          }, {
            label: "19:00",
            value: 19
          }, {
            label: "20:00",
            value: 20
          }, {
            label: "21:00",
            value: 21
          }, {
            label: "22:00",
            value: 22
          }, {
            label: "23:00",
            value: 23
          }],
          cron_other_cancel_requestOptions: [{
            label: this.$lang.check_box_del_id
          }],
          cron_other_client_updateOptions: [{
            label: this.$lang.disabled_forever_not_update,
            value: 0
          }, {
            label: this.$lang.update_kh_product,
            value: 1
          }, {
            label: this.$lang.update_kh_product_three_month,
            value: 2
          }],
          btnLoading: !1,
          tableData: [""],
          unpaidTimeShow: !0,
          cron_invoice_first_overdue_email_switch: "0",
          cron_invoice_second_overdue_email_switch: "0",
          cron_invoice_third_overdue_email_switch: "0",
          cron_ticket_close_time_switch: "0",
          cron_credit_limit_suspend_time_switch: "0",
          cron_credit_limit_invoice_unpaid_email_switch: "0",
          cron_credit_limit_invoice_first_overdue_email_switch: "0",
          cron_credit_limit_invoice_second_overdue_email_switch: "0",
          cron_credit_limit_invoice_third_overdue_email_switch: "0"
        };
      },
      methods: {
        clearValidation: function (e) {
          var t,
            i = this.$refs.elForm.fields,
            a = Object(n["a"])(i);
          try {
            for (a.s(); !(t = a.n()).done;) {
              var r = t.value;
              if (r.prop == e) {
                r.clearValidate();
                break;
              }
            }
          } catch (_) {
            a.e(_);
          } finally {
            a.f();
          }
        },
        cron_switchChange: function (e, t) {
          "0" == this.formData[e] && (this.clearValidation(t), this.$set(this.formData, t, "0"));
        },
        inputBlur: function (e, t) {
          "0" == this.formData[e] && this.$set(this.formData, t, "0");
        },
        cron_switchChangeTwo: function (e, t) {
          "0" == this[e] && (this.clearValidation(t), this.$set(this.formData, t, "0"));
        },
        inputBlurTwo: function (e, t) {
          "0" == this.formData[e] ? this.$set(this, t, "0") : this.$set(this, t, "1");
        },
        cron_invoice_recharge_deleteChange: function (e) {
          e || (this.formData.cron_invoice_recharge_delete_time = "0", this.clearValidation("cron_invoice_recharge_delete_time"));
        },
        cron_invoice_recharge_delete_timeBlur: function () {
          "0" == this.formData.cron_invoice_recharge_delete_time && (this.formData.cron_invoice_recharge_delete1 = !1);
        },
        switchChange: function () {
          "1" == this.formData.cron_order_unpaid_time_high ? (this.formData.cron_order_unpaid_time = 30, this.unpaidTimeShow = !0) : (this.formData.cron_order_unpaid_time = 0, this.unpaidTimeShow = !1, this.$refs.elForm.clearValidate("cron_order_unpaid_time"));
        },
        autoTasksInit: function () {
          var e = this;
          return Object(_["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["b"])();
                case 2:
                  i = t.sent, a = i.data.data, a.cron_day_start_time = Number(a.cron_day_start_time), a.cron_invoice_recharge_delete1 = "1" == a.cron_invoice_recharge_delete, 0 == a.cron_credit_limit_suspend_time ? e.val1 = "0" : e.val1 = "1", 0 == a.cron_credit_limit_invoice_unpaid_email ? e.val2 = "0" : e.val2 = "1", 0 == a.cron_credit_limit_invoice_first_overdue_email ? e.val3 = "0" : e.val3 = "1", 0 == a.cron_credit_limit_invoice_second_overdue_email ? e.val4 = "0" : e.val4 = "1", 0 == a.cron_credit_limit_invoice_third_overdue_email ? e.val5 = "0" : e.val5 = "1", e.formData = a, a.cron_last_run_time_over ? (e.lastRunTimeOver = e.$lang.last_mission_end_time + "：" + e.$moment(1e3 * Number(a.cron_last_run_time_over)).format("YYYY-MM-DD HH:mm:ss"), a.diff_run_time <= 300 && a.diff_run_time >= 0 ? (e.alertText = e.$lang.auto_rw_status_zc, e.alertStatus = "success") : (e.alertText = e.$lang.auto_rw_status_yc, e.alertStatus = "error")) : (e.alertText = e.$lang.auto_rw_not_zx, e.alertStatus = "error"), "" !== a.cron_client_delete_time && (e.formData.cron_client_delete = !0), (e.formData.cron_invoice_create_hour || e.formData.cron_invoice_create_day || e.formData.cron_invoice_create_monthly || e.formData.cron_invoice_create_quarterly || e.formData.cron_invoice_create_semiannually || e.formData.cron_invoice_create_annually || e.formData.cron_invoice_create_biennially || e.formData.cron_invoice_create_triennially || e.formData.cron_invoice_create_fourly || e.formData.cron_invoice_create_fively || e.formData.cron_invoice_create_sixly || e.formData.cron_invoice_create_sevenly || e.formData.cron_invoice_create_eightly || e.formData.cron_invoice_create_ninely || e.formData.cron_invoice_create_tenly) && (e.formData.advancedSettings = !0), e.inputBlurTwo("cron_invoice_first_overdue_email", "cron_invoice_first_overdue_email_switch"), e.inputBlurTwo("cron_invoice_second_overdue_email", "cron_invoice_second_overdue_email_switch"), e.inputBlurTwo("cron_invoice_third_overdue_email", "cron_invoice_third_overdue_email_switch"), e.inputBlurTwo("cron_ticket_close_time", "cron_ticket_close_time_switch"), e.inputBlurTwo("cron_credit_limit_suspend_time", "cron_credit_limit_suspend_time_switch"), e.inputBlurTwo("cron_credit_limit_invoice_unpaid_email", "cron_credit_limit_invoice_unpaid_email_switch"), e.inputBlurTwo("cron_credit_limit_invoice_first_overdue_email", "cron_credit_limit_invoice_first_overdue_email_switch"), e.inputBlurTwo("cron_credit_limit_invoice_second_overdue_email", "cron_credit_limit_invoice_second_overdue_email_switch"), e.inputBlurTwo("cron_credit_limit_invoice_third_overdue_email", "cron_credit_limit_invoice_third_overdue_email_switch");
                case 24:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(_["a"])(regeneratorRuntime.mark(function t(i) {
              var a;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (i) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return e.formData.cron_invoice_recharge_delete = e.formData.cron_invoice_recharge_delete1 ? 1 : 0, 0 == e.val1 && (e.formData.cron_credit_limit_suspend_time = 0), 0 == e.val2 && (e.formData.cron_credit_limit_invoice_unpaid_email = 0), 0 == e.val3 && (e.formData.cron_credit_limit_invoice_first_overdue_email = 0), 0 == e.val4 && (e.formData.cron_credit_limit_invoice_second_overdue_email = 0), 0 == e.val5 && (e.formData.cron_credit_limit_invoice_third_overdue_email = 0), e.btnLoading = !0, t.next = 11, Object(l["a"])(e.formData);
                  case 11:
                    a = t.sent, 200 !== a.data.status ? e.$message.error(a.data.msg) : (e.$message.success(a.data.msg), e.autoTasksInit()), e.btnLoading = !1;
                  case 14:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        }
      },
      created: function () {
        this.autoTasksInit();
      }
    },
    c = s,
    m = (i("c6c7"), i("2877")),
    d = Object(m["a"])(c, a, r, !1, null, "c1f88282", null);
  t["default"] = d.exports;
}
