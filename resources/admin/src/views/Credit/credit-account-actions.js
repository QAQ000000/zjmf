        showDialogOrderVisible: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            var a, n, r, s;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return t.orderDetail = "", t.orderDetailLoading = !0, t.dialogOrderVisible = !0, t.invoicedetail.invoice_id = e, a = [], n = [], t.invoicedetail.create_time && (a = t.invoicedetail.create_time.map(function (e) {
                    return e / 1e3;
                  })), t.invoicedetail.due_time && (n = t.invoicedetail.due_time.map(function (e) {
                    return e / 1e3;
                  })), i.next = 10, Object(l["h"])({
                    invoice_id: t.invoicedetail.invoice_id,
                    page: t.orderpage,
                    limit: t.ordersize,
                    sort: t.invoicedetail.sort,
                    order: t.invoicedetail.order,
                    payment: t.invoicedetail.payment,
                    status: t.invoicedetail.status,
                    create_time: a,
                    due_time: n
                  });
                case 10:
                  r = i.sent, s = r.data, s.invoices.length <= 0 && (t.orderDetailLoading = !1), s.invoices.map(function (e) {
                    e.create_time = t.formatDate(1e3 * e.create_time);
                  }), t.orderDetail = s;
                case 15:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        creditLimitLog: function (e, t) {
          var i = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var t, a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return i.limitLogLoading = !0, t = [], t.push(i.logSearch.type), e.next = 5, Object(l["d"])({
                    uid: i.$parent.uid,
                    page: i.logpage,
                    size: i.logsize,
                    type: t,
                    keywords: i.logSearch.keywords,
                    start_time: i.logSearch.start_time ? i.logSearch.start_time : "",
                    end_time: i.logSearch.end_time ? i.logSearch.end_time : ""
                  });
                case 5:
                  a = e.sent, n = a.data, 200 !== n.status ? i.limitLogLoading = !1 : i.limitLogLoading = !0, n.data.length <= 1 && (i.limitLogLoading = !1), n.data.map(function (e) {
                    e.create_time = i.formatDate(1e3 * e.create_time);
                  }), i.limitLogData = n, i.$emit("childClik");
                case 12:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        putCreditLimit: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return t.dialogFormVisible = !1, t.dialogTime = !1, a = {}, a = "time" === e ? {
                    uid: t.$parent.uid,
                    bill_generation_date: t.creditForm.bill_generation_date,
                    bill_repayment_period: t.creditForm.bill_repayment_period
                  } : {
                    uid: t.$parent.uid,
                    credit_limit: t.creditForm.credit_limit
                  }, i.next = 6, Object(l["f"])(a);
                case 6:
                  n = i.sent, r = n.data, 200 === r.status ? t.$message({
                    message: r.msg,
                    type: "success"
                  }) : t.$message({
                    message: r.msg,
                    type: "error"
                  }), t.creditLimitLog(1, 10);
                case 10:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        deleteCreditLimit: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["e"])(e.$parent.uid);
                case 2:
                  i = t.sent, a = i.data, 200 === a.status ? e.$message({
                    message: a.msg,
                    type: "success"
                  }) : e.$message.error(a.msg), e.$emit("childClik");
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
