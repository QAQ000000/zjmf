      getDcimServerList: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.search.id = e.hid, t.next = 3, Object(l["h"])(e.search);
              case 3:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.dcimTableData = r.data.list, e.total = r.data.count, e.server_groupOptions = r.data.server_group);
              case 6:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      handleSizeChange: function (e) {
        var t = this;
        return Object(s["a"])(regeneratorRuntime.mark(function e() {
          return regeneratorRuntime.wrap(function (e) {
            while (1) switch (e.prev = e.next) {
              case 0:
                t.search.page = 1, t.getDcimServerList();
              case 2:
              case "end":
                return e.stop();
            }
          }, e);
        }))();
      },
      handleCurrentChange: function (e) {
        var t = this;
        return Object(s["a"])(regeneratorRuntime.mark(function e() {
          return regeneratorRuntime.wrap(function (e) {
            while (1) switch (e.prev = e.next) {
              case 0:
                t.getDcimServerList();
              case 1:
              case "end":
                return e.stop();
            }
          }, e);
        }))();
      },
      toInnerPage: function (e, t) {
        this.preWindow && this.preWindow.close();
        this.preWindow = window.open("#/customer-view/product-innerpage?id=" + encodeURIComponent(e) + "&hid=" + encodeURIComponent(t));
      },
      assignHandleClick: function (e) {
        var t = this;
        return Object(s["a"])(regeneratorRuntime.mark(function a() {
          var r, n;
          return regeneratorRuntime.wrap(function (a) {
            while (1) switch (a.prev = a.next) {
              case 0:
                return a.next = 2, Object(l["f"])({
                  id: t.hid,
                  dcimid: Number(e)
                });
              case 2:
                r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.dcimAssignDialog = !1, t.getData());
              case 5:
              case "end":
                return a.stop();
            }
          }, a);
        }))();
      },
      setFree: function () {
        var e = this;
        this.$confirm(this.$lang.executing_idle, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel,
          type: "warning"
        }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, Object(l["g"])({
                  id: e.hid
                });
              case 2:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData());
              case 5:
              case "end":
                return t.stop();
            }
          }, t);
        }))).catch(function () {});
      },
      dcimDialogClosed: function () {
        this.search.page = 1, this.search.limit = 50;
      },
      creatOrderHandleClick: function () {
        this.$router.push({
          path: "/add-order",
          query: {
            uid: this.id
          }
        });
      },
      getPowerStatus: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.powerLoading = !0, t.next = 3, Object(l["r"])({
                  id: e.hid
                });
              case 3:
                a = t.sent, r = a.data, 200 !== r.status ? (e.$message.error(r.msg), e.powerStatus = "unknown", e.powerInfo.msg = r.msg) : (e.powerStatus = r.data.power, e.powerInfo = r.data), e.powerLoading = !1;
              case 7:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      timerSet: function () {
        if (!this.hostTaskActive()) return;
        clearInterval(this.timer);
        var e = this;
        this.timer = setInterval(function () {
          e.getProgress();
        }, 4e3);
      },
