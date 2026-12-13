        addBillHandleClick: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["c"])({
                    uid: t.id
                  });
                case 2:
                  n = e.sent, i = n.data, 200 !== i.status ? t.$message.error(i.msg) : (t.$message.success(i.msg), setTimeout(function () {
                    t.$router.push({
                      path: "/bill-detail",
                      query: {
                        id: i.invoice_id,
                        uid: t.id
                      }
                    });
                  }, 500));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        creatBillHandleClick: function () {
          var t = this;
          return Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["b"])({
                    uid: Number(t.id),
                    amount: t.rechargeAmount
                  });
                case 2:
                  n = e.sent, i = n.data, 200 !== i.status ? t.$message.error(i.msg) : (t.$message.success(i.msg), t.dialogVisible = !1, t.$router.push({
                    path: "/customer-view/bill",
                    query: {
                      id: t.id
                    }
                  }));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
