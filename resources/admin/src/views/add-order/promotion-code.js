        promoCodePage: function () {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function t() {
            var r, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["r"])();
                case 2:
                  r = t.sent, o = r.data, 200 !== o.status ? e.$message.error(o.msg) : e.typeOptions = o.type;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        randomPromo: function (e) {
          for (var t = "", r = parseInt(e), o = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, "a", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m", "n", "o", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z", "A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z"], n = 0; n < r; n++) {
            var a = Math.floor(62 * Math.random());
            t += o[a];
          }
          var i = /^(?=.*?[a-z])(?=.*?[A-Z])(?=.*?\d).*$/,
            s = new RegExp(i);
          s.test(t) ? this.promo_codeFormData.code = t : this.randomPromo(e);
        },
        getPromo: function () {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function t() {
            var r, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(c["g"])();
                case 2:
                  r = t.sent, o = r.data, e.promo_codeFormData.code = o.rand;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        sureHandleClick: function () {
          var e = this;
          this.$refs.promo_codeForm.validate(function () {
            var t = Object(a["a"])(regeneratorRuntime.mark(function t(r) {
              var o, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (r) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return e.promo_codeFormData.recurring = Boolean(e.promo_codeFormData.recurring), e.promoLoading = !0, t.next = 6, Object(i["d"])(e.promo_codeFormData);
                  case 6:
                    o = t.sent, n = o.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getOrderCreatePageInfo(), e.promo_codeDialogVisiable = !1, e.formData.promo_code = e.promo_codeFormData.code, e.orderGetTotal()), e.promoLoading = !1;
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
        },
        resetForm: function () {
          this.$refs.promo_codeForm.resetFields();
        },
