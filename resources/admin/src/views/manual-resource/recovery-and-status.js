        reinstallDcim: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.$eventBus.$emit("reinstall", e), t.reinstallVis = !0;
                case 2:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        reinstallDcimSuc: function (e) {
          e && (this.reinstallVis = !1, this.getData());
        },
        crackpassDcimSuc: function (e) {
          e && (this.crackPassVis = !1, this.getData());
        },
        crackPassDcim: function (e) {
          this.$eventBus.$emit("crackPass", e), this.crackPassVis = !0;
        },
        refreshStatus: function (e) {
          "dcim_client" === e.control_mode ? this.dcimRefreshRow(e) : "ipmi" === e.control_mode && this.refreshRow(e);
        },
        refreshRow: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return e.loading = !0, r.next = 3, Object(c["A"])(e.id);
                case 3:
                  if (a = r.sent, n = a.data, 200 === n.status) {
                    r.next = 10;
                    break;
                  }
                  return t.$message.error(n.msg), e.power_status = n.power_status ? n.power_status : "", e.loading = !1, r.abrupt("return");
                case 10:
                  e.power_status = n.power_status ? n.power_status : "", e.loading = !1;
                case 12:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        dcimRefreshRow: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return e.loading = !0, r.next = 3, Object(c["i"])(e.id);
                case 3:
                  if (a = r.sent, n = a.data, 200 === n.status) {
                    r.next = 10;
                    break;
                  }
                  return t.$message.error(n.msg), e.power_status = n.power_status ? n.power_status : "", e.loading = !1, r.abrupt("return");
                case 10:
                  e.power_status = n.power_status ? n.power_status : "", e.loading = !1;
                case 12:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        onCopy: Object(o["b"])(function (e) {
          this.$message({
            message: this.$lang.copy_IP_success,
            type: "success"
          });
        }),
        onError: Object(o["b"])(function () {
          this.$message({
            message: this.$lang.copy_IP_fail,
            type: "error"
          });
        }),
