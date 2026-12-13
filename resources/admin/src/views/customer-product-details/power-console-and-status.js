      syncInfoClick: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, Object(l["i"])({
                  id: e.hid,
                  func: "sync"
                });
              case 2:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData()), e.createLoading = !1, e.unsuspendLoading = !1, e.terminateLoading = !1;
              case 8:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      domainStatusChange: function (e) {
        "Suspended" === e && (this.pauseDialogVisible = !0);
      },
      pausePage: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, Object(l["k"])({
                  hostid: e.hid
                });
              case 2:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : e.reasonTypeOpitons = r.data.reason;
              case 5:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      pauseSubmit: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.suspendLoading = !0, t.next = 3, Object(m["g"])({
                  id: e.hid,
                  reason_type: e.pauseForm.reason_type_custom || e.pauseForm.reason_type,
                  reason: e.pauseForm.reason,
                  func: "suspend"
                });
              case 3:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.pauseDialogVisible = !1, e.getData()), e.suspendLoading = !1;
              case 7:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      onHandleClick: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.onLoading = !0, t.next = 3, Object(l["p"])({
                  id: e.hid
                });
              case 3:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData()), e.onLoading = !1;
              case 7:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      offHandleClick: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.offLoading = !0, t.next = 3, Object(l["o"])({
                  id: e.hid
                });
              case 3:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData()), e.offLoading = !1;
              case 7:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      rebootHandleClick: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.rebootLoading = !0, t.next = 3, Object(l["q"])({
                  id: e.hid
                });
              case 3:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData()), e.rebootLoading = !1;
              case 7:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      bmcHandleClick: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.bmcLoading = !0, t.next = 3, Object(l["b"])({
                  id: e.hid
                });
              case 3:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData()), e.bmcLoading = !1;
              case 7:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      kvmHandleClick: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.kvmLoading = !0, t.next = 3, Object(l["m"])({
                  id: e.hid
                });
              case 3:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.getData(), e.downloadFiles(r.name)), e.kvmLoading = !1;
              case 7:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      ikvmHandleClick: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.ikvmLoading = !0, t.next = 3, Object(l["l"])({
                  id: e.hid
                });
              case 3:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.getData(), e.downloadFiles(r.name)), e.ikvmLoading = !1;
              case 7:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      downloadFiles: async function (name) {
        try {
          const { data } = await request({
            url: "dcim/download",
            method: "post",
            data: { name },
            responseType: "blob"
          });
          const url = URL.createObjectURL(data);
          const link = document.createElement("a");
          link.download = name + ".jnlp";
          link.href = url;
          link.click();
          setTimeout(() => URL.revokeObjectURL(url), 1000);
        } catch (error) {
          this.$message.error(this.$lang.request_failed);
        }
      },
      vncHandleClick: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r, n, s, i, o, u;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, Object(l["n"])({
                  id: e.hid
                });
              case 2:
                a = t.sent, r = a.data, 200 === r.status ? (n = "dcim/novnc?password=".concat(r.data.password, "&url=").concat(r.data.url).concat("&host_token=", encodeURIComponent(r.data.host_token || "")), s = 1100, i = 550, o = (window.screen.availHeight - 30 - i) / 2, u = (window.screen.availWidth - 10 - s) / 2, window.open(n, "QRcodeWin" + e.hid, "height=" + i + ", width=" + s + ", top=" + o + ", left=" + u + ",toolbar=no, menubar=no,  scrollbars=yes,resizable=yes,location=no, status=no")) : e.$message.error(r.msg);
              case 5:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
