      showOrderDetail: function () {
        this.$router.push({
          path: "/order-detail",
          query: {
            id: this.formData.orderid
          }
        });
      },
      renewHandleClick: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                e.renewDialogVis = !0;
              case 1:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      renewSubmit: function () {
        var e = this;
        this.btnLoading || (1 === this.renewUseCredit && parseFloat(this.pageData.credit) < parseFloat(this.pageData.host_data.amount) ? this.$confirm(this.$lang.balance_less_than_total_amount, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel,
          type: "warning"
        }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                e.createBill();
              case 1:
              case "end":
                return t.stop();
            }
          }, t);
        }))).catch(function () {}) : this.createBill());
      },
      createBill: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.btnLoading = !0, t.next = 3, Object(m["f"])({
                  hostid: e.hid,
                  billingcycles: e.formData.billingcycle
                });
              case 3:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.renewDialogVis = !1, 1 === e.renewUseCredit ? (e.useCredit(r.data.invoice_id), parseFloat(e.pageData.credit) < parseFloat(e.pageData.host_data.amount) && e.markPaid(r.data.invoice_id)) : 2 === e.renewUseCredit ? e.markPaid(r.data.invoice_id) : e.getData()), e.scheduleHostAction(function () {
                  e.btnLoading = !1;
                }, 500);
              case 7:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      useCredit: function (e) {
        var t = this;
        return Object(s["a"])(regeneratorRuntime.mark(function a() {
          var r, n;
          return regeneratorRuntime.wrap(function (a) {
            while (1) switch (a.prev = a.next) {
              case 0:
                return a.next = 2, Object(g["e"])({
                  invoiceid: e,
                  uid: t.id
                });
              case 2:
                r = a.sent, n = r.data, 200 !== n.status && 1001 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData());
              case 5:
              case "end":
                return a.stop();
            }
          }, a);
        }))();
      },
      markPaid: function (e) {
        var t = this;
        return Object(s["a"])(regeneratorRuntime.mark(function a() {
          var r, n;
          return regeneratorRuntime.wrap(function (a) {
            while (1) switch (a.prev = a.next) {
              case 0:
                return a.next = 2, Object(g["x"])({
                  ids: e
                });
              case 2:
                r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData());
              case 5:
              case "end":
                return a.stop();
            }
          }, a);
        }))();
      },
      cycleChange: function (e) {
        "onetime" == e || "free" == e ? (this.formData.initiative_renew = !1, this.autoXfDis = !0) : this.autoXfDis = !1, "ontrial" === this.cycleInit ? this.renewShow = "ontrial" !== e : this.renewShow = "ontrial" !== e && "onetime" !== e && "free" !== e;
      },
      defaultHandleClick: function (e) {
        var t = this;
        return Object(s["a"])(regeneratorRuntime.mark(function a() {
          var r, n;
          return regeneratorRuntime.wrap(function (a) {
            while (1) switch (a.prev = a.next) {
              case 0:
                return "create" === e ? t.createLoading = !0 : "unsuspend" === e ? t.unsuspendLoading = !0 : "terminate" === e && (t.terminateLoading = !0), a.next = 3, Object(l["i"])({
                  id: t.hid,
                  func: e
                });
              case 3:
                r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData()), t.createLoading = !1, t.unsuspendLoading = !1, t.terminateLoading = !1;
              case 9:
              case "end":
                return a.stop();
            }
          }, a);
        }))();
      },
