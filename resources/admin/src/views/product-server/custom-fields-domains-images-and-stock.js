        addCustomFields: function () {
          this.customfields.push({
            name: "",
            value: ""
          });
        },
        removeCustomFields: function (e) {
          this.customfields = this.customfields.filter(function (t, r) {
            return r != e;
          });
        },
        bmVerify: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.addGroupForm.alias) {
                    t.next = 10;
                    break;
                  }
                  return e.bmVerifyLoding = !0, r = {}, r = "1" == e.createType ? {
                    alias: e.addGroupForm.alias,
                    id: e.addGroupForm.id
                  } : {
                    alias: e.addGroupForm.alias
                  }, t.next = 6, Object(u["a"])(r);
                case 6:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.isUsed = n.data, e.bmVerifyLoding = !1), e.bmVerifyLoding = !1;
                case 10:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        copySuc: function () {
          this.$message.success(this.$lang.copu_success);
        },
        calcUrl: function (e, t) {
          var r = this.baseAdd + "/cart?",
            a = "";
          return e && (a += "gid=" + e), t && (a += a ? "&first_gid=" + t : "first_gid=" + t), r + a;
        },
        photoListFunc: function () {
          var e = this,
            t = this.photos.concat(),
            r = t.findIndex(function (t) {
              return t === e.now;
            });
          if (r > -1) {
            var a = t.slice(0, r),
              n = t.slice(r);
            t = [].concat(Object(i["a"])(n), Object(i["a"])(a));
          }
          return t;
        },
        saveClickPicSrc: function (e) {
          this.now = e;
        },
        editStockHandleClick: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return e.loading = !0, r.next = 3, Object(c["r"])({
                    id: e.id,
                    qty: e.newQty
                  });
                case 3:
                  a = r.sent, n = a.data, e.loading = !1, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), e.editStock = !1);
                case 7:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
