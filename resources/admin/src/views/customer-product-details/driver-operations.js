    }), Object(n["a"])(r, "distributionDcimFunc", function (e) {
      "reinstall" === e.func ? this.dcimReinstall() : "crack_pass" === e.func && this.dcimCrackPass();
    }), Object(n["a"])(r, "dcimReinstall", function () {
      this.$eventBus.$emit("reinstall", this.pageData.host_data.upper_reaches_res), this.reinstallVis = !0;
    }), Object(n["a"])(r, "reinstallDcimSuc", function (e) {
      e && (this.reinstallVis = !1, this.getData(), this.getDcimProgress(), this.loopStatus());
    }), Object(n["a"])(r, "dcimCrackPass", function () {
      this.$eventBus.$emit("crackPass", this.pageData.host_data.upper_reaches_res), this.crackPassVis = !0;
    }), Object(n["a"])(r, "crackpassDcimSuc", function (e) {
      e && (this.crackPassVis = !1, this.getData(), this.getDcimProgress(), this.loopStatus());
    }), Object(n["a"])(r, "getDcimProgress", function () {
      var e = this;
      return Object(s["a"])(regeneratorRuntime.mark(function t() {
        var a, r, n;
        return regeneratorRuntime.wrap(function (t) {
          while (1) switch (t.prev = t.next) {
            case 0:
              return a = {
                id: e.pageData.host_data.upper_reaches_res
              }, t.next = 3, Object(c["q"])(a);
            case 3:
              if (r = t.sent, n = r.data, 200 === n.status) {
                t.next = 8;
                break;
              }
              return e.$message.error(n.msg), t.abrupt("return", !1);
            case 8:
              if (n.data.progress && (e.reinstallProgress = !0), e.reinstallObj = n.data, 0 !== n.data.length) {
                t.next = 15;
                break;
              }
              return e.reinstallObj.progress = 100, e.reinstallProgress = !1, clearInterval(e.reinstallTimer), t.abrupt("return", !0);
            case 15:
            case "end":
              return t.stop();
          }
        }, t);
      }))();
    }), Object(n["a"])(r, "randomPort", function () {
      var e = parseInt(65535 * Math.random() + 100);
      e >= 100 && e <= 65535 && (this.osReinstallFrom.port = e);
    }), Object(n["a"])(r, "osChange", function () {
      -1 !== this.osReinstallFrom.osSelected[0].indexOf("Win") ? this.osReinstallFrom.port = 3389 : this.osReinstallFrom.port = 22;
    }), Object(n["a"])(r, "saveReinstall", function () {
      var e = this;
      this.$refs.osReinstall.validate(function () {
        var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
          var r, n;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                if (a) {
                  t.next = 4;
                  break;
                }
                return t.abrupt("return", !1);
              case 4:
                return e.submitLoading = !0, t.next = 7, Object(l["i"])({
                  id: e.hid,
                  func: "reinstall",
                  os: e.osReinstallFrom.osSelected[1],
                  port: e.osReinstallFrom.port
                });
              case 7:
                r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getData(), e.pageData.module_power_status && e.getPowerStatusCycle()), e.reinstallDialog = !1, e.submitLoading = !1;
              case 12:
              case "end":
                return t.stop();
            }
          }, t);
        }));
        return function (e) {
          return t.apply(this, arguments);
        };
      }());
    }), Object(n["a"])(r, "getPowerStatusCycle", function () {
      if (!this.hostTaskActive()) return;
      clearInterval(this.PowerStatusTimer);
      const hid = this.hid;
      const generation = this._powerStatusGeneration = (this._powerStatusGeneration || 0) + 1;
      let pending = false;
      this.powerLoading = true;
      this.PowerStatusTimer = setInterval(async () => {
        if (pending || (!this.hostTaskActive(hid) || generation !== this._powerStatusGeneration)) return;
        pending = true;
        try {
          const {data} = await Object(l["i"])({id: hid, func: "status"});
          if ((!this.hostTaskActive(hid) || generation !== this._powerStatusGeneration)) return;
          if (data.status !== 200) {
            this.$message.error(data.msg);
            clearInterval(this.PowerStatusTimer);
          } else if (data.data) {
            this.powerStatus = data.data.status;
            if (["unknown", ""].includes(data.data.status)) data.data.des = this.$lang.unknown;
            if (data.data.status !== "process") {
              this.powerLoading = false;
              clearInterval(this.PowerStatusTimer);
            }
            this.powerInfo = data.data;
          } else this.powerInfo.des = this.$lang.unknown;
        } catch (error) {
          if (this.hostTaskActive(hid) && generation === this._powerStatusGeneration && !error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
        } finally { pending = false; }
      }, 2000);
    }), Object(n["a"])(r, "getStatus", async function () {
      if (!this.hostTaskActive()) return;
      const hid = this.hid;
      this.powerLoading = true;
      try {
        const {data} = await Object(l["i"])({id: hid, func: "status"});
        if (!this.hostTaskActive(hid)) return;
        if (data.status !== 200) {
          this.$message.error(data.msg);
          this.powerInfo = {des: data.msg || this.$lang.unknown, status: ""};
          this.powerStatus = "";
        } else if (data.data) {
          this.powerStatus = data.data.status;
          if (["unknown", ""].includes(data.data.status)) data.data.des = this.$lang.unknown;
          if (data.data.status === "on") clearInterval(this.PowerStatusTimer);
          this.powerInfo = data.data;
        } else this.powerInfo.des = this.$lang.unknown;
      } catch (error) {
        if (this.hostTaskActive(hid) && !error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
      } finally { if (this.hostTaskActive(hid)) this.powerLoading = false; }
    }), Object(n["a"])(r, "creatCode", function (e) {
      for (var t = "", a = parseInt(e), r = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, "a", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m", "n", "o", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z", "A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z"], n = 0; n < a; n++) {
        var s = Math.floor(62 * Math.random());
        t += r[s];
      }
      var i = /^(?=.*?[a-z])(?=.*?[A-Z])(?=.*?\d).*$/,
        o = new RegExp(i);
      o.test(t) ? (this.crackFrom.password = t, this.rescueCloudForm.temp_pass = t) : this.creatCode(12);
    }), Object(n["a"])(r, "saveCrack", function () {
      var e = this;
      this.$refs.crackPassword.validate(function () {
        var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
          var r, n;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                if (a) {
                  t.next = 4;
                  break;
                }
                return t.abrupt("return", !1);
              case 4:
                return e.submitLoading = !0, t.next = 7, Object(l["i"])({
                  id: e.hid,
                  func: "crack_pass",
                  password: e.crackFrom.password
                });
              case 7:
                r = t.sent, n = r.data, 200 !== n.status ? e.errorMsg = n.msg : (e.crackDialog = !1, e.$message.success(n.msg), e.getData(), e.scheduleHostAction(function () {
                  e.getStatus();
                }, 2e3)), e.submitLoading = !1;
              case 11:
              case "end":
                return t.stop();
            }
          }, t);
        }));
        return function (e) {
          return t.apply(this, arguments);
        };
      }());
    }), Object(n["a"])(r, "saveSuspend", function () {
      var e = this;
      this.$refs.suspendRef.validate(function () {
        var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
          var r, n;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                if (a) {
                  t.next = 4;
                  break;
                }
                return t.abrupt("return", !1);
              case 4:
                return e.submitLoading = !0, t.next = 7, Object(l["i"])({
                  id: e.hid,
                  func: "suspend",
                  reason: e.suspendFrom.reason,
                  reason_type: e.suspendFrom.reason_type
                });
              case 7:
                r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.suspendDialog = !1, e.$message.success(n.msg), e.getData(), e.pageData.module_power_status && e.getPowerStatusCycle()), e.submitLoading = !1;
              case 11:
              case "end":
                return t.stop();
            }
          }, t);
        }));
        return function (e) {
          return t.apply(this, arguments);
        };
      }());
    }), Object(n["a"])(r, "applyToInterface", function () {
      var e = this;
      this.$confirm(this.$lang.confirm_modify_configuration, this.$lang.hint, {
        confirmButtonText: this.$lang.confirm,
        cancelButtonText: this.$lang.cancel,
        type: "warning"
      }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
        var a, r, n;
        return regeneratorRuntime.wrap(function (t) {
          while (1) switch (t.prev = t.next) {
            case 0:
              return a = {
                hid: e.hid,
                configoption: []
              }, e.configArray.forEach(function (e) {
                5 === e.option_type || 12 === e.option_type ? a.configoption[e.id] = e.option_value[1] : 20 == e.option_type ? (a.configoption[e.id] = e.option_value, e.son.forEach(function (e) {
                  a.configoption[e.id] = e.option_value;
                })) : a.configoption[e.id] = e.option_value;
              }), e.submitLoading = !0, t.next = 5, Object(m["j"])(e.$qs.stringify(a));
            case 5:
              r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getData()), e.submitLoading = !1;
            case 9:
            case "end":
              return t.stop();
          }
        }, t);
      }))).catch(function () {});
