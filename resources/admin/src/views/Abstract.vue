<template>
<!-- @include ./Abstract/summary.html -->
</template>

<legacy-template index="1">
<div class="echartsWrap">
  <div class="myChart" :id="keyword"></div>
</div>
</legacy-template>

<script>
// Baseline module cc92 in js/CustomerAbstract~31ecd969.19267574.js:8:2586
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var i = __adminRender0,
    s = __adminStaticRenderFns0,
    a = (n("99af"), n("4160"), n("b0c0"), n("a9e3"), n("ac1f"), n("5319"), n("159b"), n("96cf"), n("1da1")),
    r = n("a78e"),
    o = n.n(r),
    c = n("c600"),
    l = n("f6b0"),
    u = n("78e3"),
    d = n("7ded"),
    m = __adminRender1,
    p = __adminStaticRenderFns1,
    f = {
      name: "echerts",
      props: {
        datas: {
          type: Object
        },
        keyword: {
          type: String
        }
      },
      data: function () {
        return {
          otherNum: void 0,
          rollColor: void 0
        };
      },
      methods: {
        rollColorSelect: function () {
          switch (this.keyword) {
            case "server":
              this.rollColor = "#316eea";
              break;
            case "hostingaccount":
              this.rollColor = "#8950fc";
              break;
            case "other":
              this.rollColor = "#7dd43c";
              break;
            case "dcimcloud":
              this.rollColor = "#ffa800";
              break;
            case "cdn":
              this.rollColor = "#f64e60";
              break;
            case "dcim":
              this.rollColor = "#46c9ff";
              break;
            case "software":
              this.rollColor = "#47997b";
              break;
            case "cloud":
              this.rollColor = "#e16abb";
              break;
            default:
              this.rollColor = "";
              break;
          }
        },
        drawLine: function () {
          var t = Number(this.datas.total.substr(4));
          this.otherNum = t - this.datas.active, this.rollColorSelect(), 0 === t && (this.rollColor = "#f3f3f3");
          var e = this.$echarts.init(document.getElementById(this.keyword));
          e.setOption({
            series: [{
              cursor: "default",
              hoverAnimation: !1,
              type: "pie",
              radius: ["80%", "100%"],
              avoidLabelOverlap: !1,
              label: {
                show: !0,
                position: "center",
                fontSize: "12px",
                formatter: "".concat(this.datas.active, "  /  ").concat(t),
                color: "#333333"
              },
              labelLine: {
                show: !1
              },
              data: [{
                value: this.datas.active,
                name: "",
                itemStyle: {
                  normal: {
                    color: this.rollColor
                  },
                  emphasis: {
                    color: this.rollColor
                  }
                }
              }, {
                value: this.otherNum,
                name: "",
                itemStyle: {
                  normal: {
                    color: "#f3f3f3"
                  },
                  emphasis: {
                    color: "#f3f3f3"
                  }
                }
              }]
            }]
          });
        }
      },
      mounted: function () {
        this.drawLine();
      }
    },
    _ = f,
    g = (n("4ffb"), n("2877")),
    v = Object(g["a"])(_, m, p, !1, null, "c27e5de2", null),
    h = v.exports,
    b = {
      data: function () {
        return {
          currentDomain: window.location.protocol + "//" + window.location.host.replace("8888", "9999") + "/clientarea",
          personInfo: {
            summary: {},
            customfields: [],
            plugins_oauth: []
          },
          accounts_count: void 0,
          sms_countryOptions: [],
          cwBackBg: {
            totalIn: !0,
            totalOut: !1,
            noPay: !1,
            upcomingPro: !1,
            alredyPro: !1,
            balance: !1,
            Credit: !1
          },
          sale_idOptions: [],
          client_groupsOptions: [],
          client_statusOptions: [],
          customerForm: {
            password: "",
            sale_id: void 0,
            initiative_renew: 0
          },
          labelWidth: window.document.body.clientWidth > 768 ? "130px" : null,
          customerFormRules: {
            username: [{
              required: !0,
              message: this.$lang.enter_customer_name,
              trigger: "blur"
            }],
            password: [{
              required: !1,
              message: this.$lang.enter_password,
              trigger: "blur"
            }],
            email: [{
              required: !1,
              message: this.$lang.enter_email,
              trigger: "blur"
            }, {
              required: !1,
              pattern: /^([0-9a-zA-Z]([-.\w]*[0-9a-zA-Z])*@(([0-9a-zA-Z])+([-\w]*[0-9a-zA-Z])*\.)+[a-zA-Z]{2,9})$/,
              message: this.$lang.enter_correct_email,
              trigger: "blur"
            }],
            postcode: [{
              required: !1,
              pattern: /^[0-9]{3,10}$/,
              message: this.$lang.enter_postcode,
              trigger: "blur"
            }],
            phonenumber: [{
              required: !1,
              message: this.$lang.enter_phone,
              trigger: "blur"
            }, {
              required: !1,
              pattern: /^[0-9]{5,13}$/,
              message: this.$lang.enter_correct_phone,
              trigger: "blur"
            }]
          },
          productUseNum: 0,
          productTotalNum: 0,
          unpaid: {
            total: void 0,
            num: void 0
          },
          statusSwitch: void 0,
          duliServerData: {
            color: "#316eea",
            title: this.$lang.standalone_server,
            useNum: 5,
            totalNum: 7
          },
          otherServerData: {
            color: "#7dd43c",
            title: this.$lang.other_server,
            useNum: 5,
            totalNum: 6
          },
          virtualServerData: {
            color: "#8950fc",
            title: this.$lang.virtual_host,
            useNum: 5,
            totalNum: 6
          },
          cubeCloudData: {
            color: "#ffa800",
            title: this.$lang.cube_cloud,
            useNum: 5,
            totalNum: 5
          },
          personInfoInput: {
            companyName: {
              icon: !1,
              input: !1,
              text: this.$lang.shun_dai_firm
            },
            businessLicense: {
              icon: !1,
              input: !1,
              text: this.$lang.tel_phone1
            },
            submitPeopleName: {
              icon: !1,
              input: !1,
              text: this.$lang.username
            },
            cardNumber: {
              icon: !1,
              input: !1,
              text: this.$lang.codeid1
            },
            companyCopyName: {
              icon: !1,
              input: !1,
              text: this.$lang.shun_dai_firm
            },
            QQ: {
              icon: !1,
              input: !1,
              text: this.$lang.codeid2
            },
            phone: {
              icon: !1,
              input: !1,
              text: this.$lang.tel_phone2
            },
            email: {
              icon: !1,
              input: !1,
              text: this.$lang.emailcode
            },
            status: {
              value: !0
            },
            group: {
              icon: !1,
              input: !1,
              text: this.$lang.vip
            },
            sale: {
              icon: !1,
              input: !1,
              text: this.$lang.saleA
            },
            createTime: {
              icon: !1,
              input: !1,
              text: this.$lang.create_time1
            },
            gitterTime: {
              icon: !1,
              input: !1,
              text: this.$lang.gitter_time
            },
            lastLoginTime: {
              icon: !1,
              input: !1,
              text: this.$lang.lastlogintime
            },
            lastLoginIp: {
              icon: !1,
              input: !1,
              text: this.$lang.lastLoginIp
            }
          },
          isShowCompanySureSelect: !1,
          companySure: void 0,
          companySureOptions: [{
            id: 1,
            name: this.$lang.certified
          }, {
            id: 2,
            name: this.$lang.not_pass
          }],
          id: this.$route.query.id,
          summary: {},
          invoices: {},
          intotal: "",
          outtotal: "",
          income: "",
          credit: "",
          host_server: {},
          other_info: {},
          ticket: {},
          hosts: [],
          certificationInfo: {},
          hasCertificationInfo: !1,
          dialogVisible: !1,
          rechargeAmount: 0,
          statusClassName: null,
          basicStatusname: void 0,
          activePopover: null,
          editNotes: !1,
          creditLimitData: "",
          clApiStatus: 200
        };
      },
      filters: {
        statusFilter: function (t) {
          switch (t) {
            case 1:
              return "已认证";
            case 2:
              return "未通过";
            case 3:
              return "待审核";
            case 4:
              return "已提交资料";
          }
        }
      },
      components: {
        Echarts: h
      },
      computed: {
        statusName: function () {
          var t;
          if (this.hasCertificationInfo && 0 !== this.certificationInfo.status && 1 === this.certificationInfo.type) t = this.$lang.personal;else if (this.hasCertificationInfo && 0 !== this.certificationInfo.status && 1 !== this.certificationInfo.type) t = this.$lang.enterprise;else {
            if (this.hasCertificationInfo && 0 === this.certificationInfo.status) return this.statusClassName = "nosure", this.$lang.unverified;
            if (4 === this.certificationInfo.status || 3 === this.certificationInfo.status) return this.$lang.submitted_information;
          }
          return this.basicStatusname = t, 2 === this.certificationInfo.status ? (this.statusClassName = "noPass", t + this.$lang.not_pass) : 1 === this.certificationInfo.status ? (this.statusClassName = "sure", t + this.$lang.certification) : 4 === this.certificationInfo.status || 3 === this.certificationInfo.status ? (this.statusClassName = "sumbit", t + this.$lang.submitted_information) : null;
        }
      },
      methods: {
        toAddRecords: function () {
          this.$router.push({
            path: "/add-records",
            query: {
              uid: this.$route.query.id
            }
          });
        },
        goOrderView: function () {
          this.$router.push({
            path: "/order-list",
            query: {
              uid: this.$route.query.id,
              username: this.summary.username
            }
          });
        },
        formatDate: function (t) {
          if ("undefined" === typeof t) return "";
          var e = new Date(parseInt(t)),
            n = e.getFullYear(),
            i = e.getMonth() + 1;
          i = i < 10 ? "0" + i : i;
          var s = e.getDate();
          return s = s < 10 ? "0" + s : s, n + "-" + i + "-" + s;
        },
        creditLimit: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(c["c"])(t.id);
                case 2:
                  n = e.sent, i = n.data, t.clApiStatus = i.status, i.user.this_month_bill && (i.user.this_month_bill.due_time = t.formatDate(1e3 * i.user.this_month_bill.due_time), i.user.this_month_bill.create_time = t.formatDate(1e3 * i.user.this_month_bill.create_time)), t.creditLimitData = i.user;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        notesChangeSubmit: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.editNotes = !1, e.next = 3, Object(l["y"])({
                    uid: t.id,
                    notes: t.personInfo.summary.notes
                  });
                case 3:
                  n = e.sent, i = n.data, 200 !== i.status ? t.$message.error(i.msg) : t.editNotes = !1;
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        goAddOrder: function () {
          var t = {
            name: this.summary.username,
            uid: this.$route.query.id
          };
          this.$store.commit("setAddOrderInfo", t), this.$router.push({
            path: "/add-order",
            query: {
              uid: this.$route.query.id,
              username: this.summary.username
            }
          });
        },
        getMsgData: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i, s, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["s"])(t.id);
                case 2:
                  for (s in n = e.sent, i = n.data, t.currencyOptions = i.currencies, t.gatewayOptions = i.gateway, t.client_groupsOptions = i.client_groups, t.client_statusOptions = i.client_status, t.languageOptins = [], i.language) a = {
                    value: s,
                    label: i.language[s]
                  }, t.languageOptins.push(a);
                  "" === i.profile.language && (i.profile.language = t.languageOptins.length ? t.languageOptins[0].value : ""), t.countryOptions = i.country, t.sms_countryOptions = i.sms_country, t.selectedOptions = [i.profile.province, i.profile.city, i.profile.region], t.customerForm = i.profile, t.customerForm.client_id = t.id, t.customerForm.phone_code = Number(t.customerForm.phone_code), t.customerForm.defaultgateway = i.profile.defaultgateway, t.customerForm.status = Number(t.customerForm.status), t.customList = i.custom, t.customForm = t.getCustomData(i.custom_value), t.imageUrl = i.profile.avatar, t.sale_idOptions = i.sale;
                case 23:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getCustomData: function (t) {
          if (t === []) return {};
          var e = {};
          return t.forEach(function (t) {
            e[t.id] = t.value;
          }), e;
        },
        // @include ./Abstract/customer-profile.js
        rightHandleClick: function (t) {
          t && 2 === t.button && this.getJwt();
        },
        getCommon: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(d["b"])();
                case 2:
                  n = e.sent, i = n.data, 200 !== i.status ? t.$message.error(i.msg) : localStorage.setItem("common", JSON.stringify(i.data));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        personDetail: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["z"])(t.$route.query.id);
                case 2:
                  n = e.sent, i = n.data, 200 !== i.status ? (t.$message.error(i.msg), t.hasCertificationInfo = !1) : (t.certificationInfo = i.certifi_message, t.certificationInfo && t.certificationInfo.status && (t.activePopover = t.certificationInfo.status), t.hasCertificationInfo = !0, 2 === t.certificationInfo.status ? t.companySure = 2 : 1 === t.certificationInfo.status ? t.companySure = 1 : 4 === t.certificationInfo.status && (t.companySure = 4));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        // @include ./Abstract/customer-billing.js
        toBalance: function () {
          var t = this.$baseUrl + "/#/balance-details1?id=" + this.id;
          window.open(t, "balance", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=yes, status=no");
        },
        goToProduct: function (t) {
          this.$router.push({
            name: "productInnerpage",
            query: {
              id: this.id,
              hid: t
            }
          });
        },
        // @include ./Abstract/customer-closure.js
      },
      created: function () {
        this.creditLimit(), this.getData(), this.personDetail();
      }
    },
    w = b,
    y = (n("06444"), Object(g["a"])(w, i, s, !1, null, "1e1dde92", null));
  e["default"] = y.exports;
}
</script>

<style scoped data-scope="data-v-c27e5de2" src="./Abstract/product-chart.css"></style>

<style scoped data-scope="data-v-1e1dde92" src="./Abstract/customer-summary.css"></style>
