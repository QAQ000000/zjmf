    _ = __adminRender2,
    g = __adminStaticRenderFns2,
    b = {
      props: {
        plugInList: {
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
          formInfo: {
            notice_i_expired: {
              is_display_senior: 1,
              is_open: 0,
              template: "",
              qq: !1,
              wx: !1
            },
            notice_i_renew: {
              is_display_senior: 1,
              is_open: 0,
              template: "",
              qq: !1,
              wx: !1
            }
          },
          templateList: []
        };
      },
      created: function () {
        this.getNoticeSet(), this.getTemplateList();
      },
      mounted: function () {},
      methods: {
        getTemplateList: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, c["c"].getTemplateParamsReq();
                case 2:
                  a = t.sent, 200 === a.data.status ? e.templateList = a.data.data : e.templateList = [];
                case 4:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getNoticeSet: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, t.next = 3, c["c"].getSettingReq({
                    active: 1
                  });
                case 3:
                  if (a = t.sent, n = a.data, n.data) for (o in r = function (t) {
                    e.formInfo[t] = Object(l["a"])({}, n.data[t], {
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
                  return a.active = 1, t.next = 6, c["c"].setSettingReq(Object(l["a"])({}, a));
                case 6:
                  r = t.sent, 200 === r.data.status ? (e.$message.success(r.data.msg), e.getNoticeSet()) : e.$message.error(r.data.msg), t.next = 12;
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
    v = b,
    h = (a("39c1"), Object(f["a"])(v, _, g, !1, null, "950064bc", null)),
    w = h.exports,
