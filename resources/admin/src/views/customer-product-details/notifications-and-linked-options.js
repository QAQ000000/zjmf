      pushMsg: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, Object(l["i"])({
                  id: e.hid,
                  func: "pushHostInfo"
                });
              case 2:
                if (a = t.sent, r = a.data, 200 === r.status) {
                  t.next = 6;
                  break;
                }
                return t.abrupt("return", e.$message.error(r.msg));
              case 6:
                e.$message.success(r.msg), e.pushMsgDialogVisible = !1;
              case 8:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      getLinkAgeList: function (e) {
        var t = this;
        return Object(s["a"])(regeneratorRuntime.mark(function a() {
          var r, n, s;
          return regeneratorRuntime.wrap(function (a) {
            while (1) switch (a.prev = a.next) {
              case 0:
                return r = {
                  uid: t.$route.query.id,
                  pid: t.product.id,
                  cid: e.id,
                  sub_id: e.option_value
                }, a.next = 3, Object(m["a"])(r);
              case 3:
                if (n = a.sent, 200 == n.data.status) {
                  a.next = 6;
                  break;
                }
                return a.abrupt("return", t.$message.error(n.data.msg));
              case 6:
                s = n.data.data[0].son.map(function (e) {
                  return e.option_value = Number(e.checkSubId), e;
                }), t.configArray.forEach(function (e) {
                  20 == e.option_type && (e.son = s);
                });
              case 8:
              case "end":
                return a.stop();
            }
          }, a);
        }))();
      },
      getLinkAgeListTwo: function (e) {
        var t = this;
        return Object(s["a"])(regeneratorRuntime.mark(function a() {
          var r, n, s;
          return regeneratorRuntime.wrap(function (a) {
            while (1) switch (a.prev = a.next) {
              case 0:
                return r = {
                  uid: t.$route.query.id,
                  pid: t.product.id,
                  cid: e.id,
                  sub_id: e.option_value
                }, a.next = 3, Object(m["a"])(r);
              case 3:
                if (n = a.sent, 200 == n.data.status) {
                  a.next = 6;
                  break;
                }
                return a.abrupt("return", t.$message.error(n.data.msg));
              case 6:
                s = n.data.data[0].son.map(function (e) {
                  return e.option_value = Number(e.checkSubId), e;
                }), t.configArray.forEach(function (e) {
                  20 == e.option_type && (e.son = s);
                });
              case 8:
              case "end":
                return a.stop();
            }
          }, a);
        }))();
      },
