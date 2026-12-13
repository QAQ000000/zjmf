    }), Object(n["a"])(r, "getMessageTemplate", function () {
      var e = this;
      return Object(s["a"])(regeneratorRuntime.mark(function t() {
        var a, r;
        return regeneratorRuntime.wrap(function (t) {
          while (1) switch (t.prev = t.next) {
            case 0:
              return t.next = 2, Object(h["g"])({
                hid: e.hid
              });
            case 2:
              a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.msgOptions = r.templates, e.sendMsgformData.msgid = r.default.id);
            case 5:
            case "end":
              return t.stop();
          }
        }, t);
      }))();
    }), Object(n["a"])(r, "getEmailTemplate", function () {
      var e = this;
      return Object(s["a"])(regeneratorRuntime.mark(function t() {
        var a, r;
        return regeneratorRuntime.wrap(function (t) {
          while (1) switch (t.prev = t.next) {
            case 0:
              return t.next = 2, Object(h["e"])({
                hid: e.hid
              });
            case 2:
              a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : e.sendMsgformData.emaid = r.default.id;
            case 5:
            case "end":
              return t.stop();
          }
        }, t);
      }))();
    }), Object(n["a"])(r, "getEmail", function () {
      var e = this;
      return Object(s["a"])(regeneratorRuntime.mark(function t() {
        var a, r;
        return regeneratorRuntime.wrap(function (t) {
          while (1) switch (t.prev = t.next) {
            case 0:
              return t.next = 2, Object(f["c"])("product");
            case 2:
              if (a = t.sent, r = a.data, 200 === r.status) {
                t.next = 7;
                break;
              }
              return e.$message.error(r.msg), t.abrupt("return");
            case 7:
              e.emailOptions = r.email;
            case 8:
            case "end":
              return t.stop();
          }
        }, t);
      }))();
    }), Object(n["a"])(r, "sendDialogOpen", function () {
      this.getMessageTemplate(), this.getEmailTemplate(), this.getEmail();
    }), Object(n["a"])(r, "msgSelectChange", function () {
      this.sendMsgformData.msgid || (this.sendMsgformData.msgtype = 0);
    }), Object(n["a"])(r, "msgCheckChange", function () {
      0 === this.sendMsgformData.msgtype && (this.sendMsgformData.msgid = void 0);
    }), Object(n["a"])(r, "emailSelectChange", function () {
      this.sendMsgformData.emaid || (this.sendMsgformData.ematype = 0);
    }), Object(n["a"])(r, "emailCheckChange", function () {
      0 === this.sendMsgformData.ematype && (this.sendMsgformData.emaid = void 0);
    }), Object(n["a"])(r, "sendMsgHandleClick", function () {
      var e = this;
      this.$refs.sendMsgForm.validate(function () {
        var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
          var r, n;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                if (a) {
                  t.next = 2;
                  break;
                }
                return t.abrupt("return", !1);
              case 2:
                return e.sendMsgformData.hid = e.$route.query.hid ? Number(e.$route.query.hid) : "", e.submitLoading = !0, t.next = 6, Object(h["h"])(e.sendMsgformData);
              case 6:
                r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.sendMsgVisible = !1), e.submitLoading = !1;
              case 10:
              case "end":
                return t.stop();
            }
          }, t);
        }));
        return function (e) {
          return t.apply(this, arguments);
        };
      }());
