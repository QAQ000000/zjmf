    y = __adminRender3,
    x = __adminStaticRenderFns3,
    k = {
      props: {
        plugInList: {
          required: !0,
          default: function () {
            return {
              isQQopen: !1,
              isWXopen: !1
            };
          }
        }
      },
      data: function () {
        return {
          advanced: !1,
          formInfo: {
            i_reboot: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_boot_up: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_break_password: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_place_order: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_query_traffic: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_reload: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_renew: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_replace_port: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_request_refund: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_shut_down: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_bandwidth: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            }
          }
        };
      },
      created: function () {
        this.getFormInfo();
      },
      mounted: function () {},
      methods: {
        getFormInfo: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, t.next = 3, c["c"].getSettingReq({
                    active: 0
                  });
                case 3:
                  if (a = t.sent, n = a.data, n.data) for (o in r = function (t) {
                    e.formInfo[t] = {}, e.formInfo[t] = Object(l["a"])({}, n.data[t], {
                      qq: !1,
                      wx: !1
                    }), n.data[t].senior_i_type.forEach(function (a) {
                      "qq" === a && (e.formInfo[t].qq = !0), "wx" === a && (e.formInfo[t].wx = !0);
                    });
                  }, n.data) r(o);
                  t.next = 10;
                  break;
                case 8:
                  t.prev = 8, t.t0 = t["catch"](0);
                case 10:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 8]]);
          }))();
        },
        changeSwitch: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  for (n in t.prev = 0, a = {
                    config: Object(l["a"])({}, e.formInfo)
                  }, a.config) a.config[n].senior_i_type = [], e.formInfo[n].qq && a.config[n].senior_i_type.push("qq"), e.formInfo[n].wx && a.config[n].senior_i_type.push("wx"), delete a.config[n].qq, delete a.config[n].wx;
                  return a.active = 0, t.next = 6, c["c"].setSettingReq(Object(l["a"])({}, a));
                case 6:
                  r = t.sent, 200 === r.data.status ? (e.$message.success(r.data.msg), e.getFormInfo()) : e.$message.error(r.data.msg), t.next = 12;
                  break;
                case 10:
                  t.prev = 10, t.t0 = t["catch"](0);
                case 12:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 10]]);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    $ = k,
    I = Object(f["a"])($, y, x, !1, null, "11c13db9", null),
    q = I.exports,
