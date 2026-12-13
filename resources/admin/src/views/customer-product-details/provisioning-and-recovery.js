      reinstallHandleClick: function () {
        var e = this;
        100 !== this.progress ? this.$confirm(this.$lang.execut_reload_system, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel,
          type: "warning"
        }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                e.isReloadSystem = !0;
              case 1:
              case "end":
                return t.stop();
            }
          }, t);
        }))).catch(function () {}) : this.isReloadSystem = !0;
      },
      onClosed: function () {
        this.$refs.reloadSystemDataRef.resetFields();
      },
      reloadSystemPopup: function () {
        var e = this;
        this.showSubType = !0, this.reloadSystemData.subareaType = "0", this.reloadSystemData.ID = this.reInstallOsInfo.host_data.serverid, this.reloadSystemData.advIp = this.reInstallOsInfo.host_data.dedicatedip, this.reloadSystemData.sum = this.reInstallOsInfo.host_data.ip_num, this.reloadSystemData.rootPass = this.reInstallOsInfo.host_data.password, (this.configArray || []).forEach(function (t) {
          5 === t.option_type && (e.systemArray = t.sub, t.sub.length && (e.reloadSystemData.systemVal = t.sub[0].value, e.systemChang()));
        }), this.reloadSystemData.rootPass = this.systemPwd(Number(this.passwordRules.len_num), Number(this.passwordRules.num), Number(this.passwordRules.upper), Number(this.passwordRules.lower), Number(this.passwordRules.special)), this.getDiskList();
      },
      subTypeFunc: function () {
        var e = this;
        (this.versionsArray || []).forEach(function (t) {
          e.reloadSystemData.versionsVal === t.value && -1 === e.reInstallOsInfo.host_data.os.toLowerCase().indexOf("windows") && -1 !== t.label.toLowerCase().indexOf("windows") && (e.showSubType = !0, e.hintStr = "".concat(e.$lang.such_from).concat(e.reInstallOsInfo.host_data.os, ",").concat(e.$lang.reshipment_for).concat(t.label, "，").concat(e.$lang.select_first_partition));
        });
      },
      systemChang: function () {
        var e = this;
        this.reloadSystemData.subareaType = "0", "Windows" === this.reloadSystemData.systemVal ? (this.showSubType = !0, 0 === this.advanced.length ? this.showDisk = !1 : this.showDisk = !0) : (this.showSubType = !1, this.showDisk = !1), (this.systemArray || []).forEach(function (t) {
          e.reloadSystemData.systemVal === t.value && (e.osSelectedSvg = e.getOsSvg(t.value));
        }), this.getVersionsSelect();
      },
      getVersionsSelect: function () {
        var e = this;
        (this.configArray || []).forEach(function (t) {
          5 === t.option_type && (t.sub || []).forEach(function (t) {
            e.reloadSystemData.systemVal === t.value && (e.versionsArray = t.children, t.children.length && (e.reloadSystemData.versionsVal = t.children[0].value, e.portRandom()));
          });
        });
      },
      versionsChang: function () {
        var e = this;
        (this.versionsArray || []).forEach(function (t) {
          e.reloadSystemData.versionsVal === t.value && -1 === e.reInstallOsInfo.host_data.os.toLowerCase().indexOf("windows") && -1 !== t.label.toLowerCase().indexOf("windows") && (e.showSubType = !0, e.hintStr = "".concat(e.$lang.such_from).concat(e.reInstallOsInfo.host_data.os, ",").concat(e.$lang.reshipment_for).concat(t.label, "，").concat(e.$lang.select_first_partition));
        });
      },
      advancedFunc: function () {
        0 === this.advanced.length ? this.showDisk = !1 : (this.showDisk = !0, this.reloadSystemData.disk = this.diskArray.length ? this.diskArray[0].id : "");
      },
      getDiskList: function () {
        for (var e = [], t = 0; t < Number(this.reInstallOsInfo.host_data.disk_num); t++) e.push({
          id: t,
          name: "disk" + t
        });
        this.diskArray = e;
      },
      portRandom: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                a = Math.floor(1e4 * Math.random()) + 1e4, e.reloadSystemData.port = a;
              case 2:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      saveReloadSystem: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                (e.versionsArray || []).forEach(function (t) {
                  e.reloadSystemData.versionsVal === t.id && (e.reinstallOsName = t.name);
                }), e.operationName = e.$lang.reinstall_the_system, e.progress = 0, a = {
                  id: e.hid,
                  os: e.reloadSystemData.versionsVal,
                  password: e.reloadSystemData.rootPass,
                  action: 0,
                  port: e.reloadSystemData.port,
                  part_type: e.reloadSystemData.subareaType,
                  disk: e.reloadSystemData.disk,
                  check_disk_size: 1
                }, e.$refs.reloadSystemDataRef.validate(function () {
                  var t = Object(s["a"])(regeneratorRuntime.mark(function t(r) {
                    var n, s, i, o;
                    return regeneratorRuntime.wrap(function (t) {
                      while (1) switch (t.prev = t.next) {
                        case 0:
                          if (r) {
                            t.next = 2;
                            break;
                          }
                          return t.abrupt("return", !1);
                        case 2:
                          return e.submitLoading = !0, t.next = 5, Object(l["s"])(a);
                        case 5:
                          if (n = t.sent, s = n.data, 200 !== s.status) {
                            t.next = 13;
                            break;
                          }
                          e.$message.success(s.msg), e.isReloadSystem = !1, e.timerSet(), t.next = 23;
                          break;
                        case 13:
                          if (!s.confirm) {
                            t.next = 22;
                            break;
                          }
                          return a.check_disk_size = 0, t.next = 17, Object(l["s"])(a);
                        case 17:
                          i = t.sent, o = i.innerdata, 200 !== o.status ? e.$message.error(o.msg) : (e.$message.success(o.msg), e.isReloadSystem = !1, e.timerSet()), t.next = 23;
                          break;
                        case 22:
                          e.$message.error(s.msg);
                        case 23:
                          e.submitLoading = !1;
                        case 24:
                        case "end":
                          return t.stop();
                      }
                    }, t);
                  }));
                  return function (e) {
                    return t.apply(this, arguments);
                  };
                }());
              case 6:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      getProgress: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, Object(l["u"])({
                  id: e.hid
                });
              case 2:
                a = t.sent, r = a.data, 200 !== r.status ? (e.$message.error(r.msg), clearInterval(e.timer), e.reinstallOsName = "", e.reInstallOsInfo.host_data.os = "", e.operationStepInfo = "", e.operationName = "", e.progress = 100) : r.data.last_result ? r.data.last_result && "1" === r.data.last_result.status && (e.progress = 100, e.operationName = r.data.last_result.act, clearInterval(e.timer)) : (e.progress = Number(r.data.progress), e.isFinish = !r.data.task_type, e.operationStepInfo = r.data.step, "0" === r.data.task_type ? (e.operationName = e.$lang.reinstall_the_system, e.reinstallOsName = r.data.reinstall_msg) : "1" === r.data.task_type ? e.operationName = e.$lang.rescue_system : "2" === r.data.task_type && (e.operationName = e.$lang.cracking_password), 100 === e.progress && clearInterval(e.timer));
              case 5:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      initPageProgress: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, Object(l["u"])({
                  id: e.hid
                });
              case 2:
                a = t.sent, r = a.data, 200 !== r.status ? (e.$message.error(r.msg), clearInterval(e.timer)) : r.data.task_type ? (e.timerSet(), "0" === r.data.task_type ? e.operationName = e.$lang.reinstall_the_system : "1" === r.data.task_type ? e.operationName = e.$lang.rescue_system : "2" === r.data.task_type && (e.operationName = e.$lang.cracking_password), e.operationStepInfo = r.data.step) : r.data.last_result && "1" === r.data.last_result.status && (e.progress = 100, e.operationName = r.data.last_result.act);
              case 5:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      cancelTask: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, Object(l["c"])({
                  id: e.hid
                });
              case 2:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : clearInterval(e.timer);
              case 5:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      cancelHandleClick: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                e.$confirm(e.$lang.sure_to_terminate, e.$lang.hint, {
                  confirmButtonText: e.$lang.confirm,
                  cancelButtonText: e.$lang.cancel,
                  type: "warning"
                }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
                  var a, r;
                  return regeneratorRuntime.wrap(function (t) {
                    while (1) switch (t.prev = t.next) {
                      case 0:
                        return t.next = 2, Object(l["c"])({
                          id: e.hid
                        });
                      case 2:
                        a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData(), clearInterval(e.timer));
                      case 5:
                      case "end":
                        return t.stop();
                    }
                  }, t);
                }))).catch(function () {});
              case 1:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      rescueHandleClick: function () {
        var e = this;
        100 !== this.progress ? this.$confirm(this.$lang.execute_rescue_system, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel
        }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                e.rescueDialogFormVisible = !0;
              case 1:
              case "end":
                return t.stop();
            }
          }, t);
        }))).catch(function () {}) : this.rescueDialogFormVisible = !0;
      },
      rescueSubmit: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.operationName = e.$lang.rescue_system, e.progress = 0, e.submitLoading = !0, t.next = 5, Object(l["t"])(e.rescueForm);
              case 5:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.rescueDialogFormVisible = !1, e.getData()), e.submitLoading = !1;
              case 9:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      crackPassHandleClick: function () {
        var e = this;
        100 !== this.progress ? this.$confirm(this.$lang.executing_crack_password, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel,
          type: "warning"
        }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                e.isCrack = !0, e.crackPassObj.password = e.systemPwd(Number(e.passwordRules.len_num), Number(e.passwordRules.num), Number(e.passwordRules.upper), Number(e.passwordRules.lower), Number(e.passwordRules.special));
              case 2:
              case "end":
                return t.stop();
            }
          }, t);
        }))).catch(function () {}) : (this.isCrack = !0, this.crackPassObj.password = this.systemPwd(Number(this.passwordRules.len_num), Number(this.passwordRules.num), Number(this.passwordRules.upper), Number(this.passwordRules.lower), Number(this.passwordRules.special)));
      },
      crackSubmitBack: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.operationName = e.$lang.cracking_password, e.progress = 0, e.submitLoading = !0, t.next = 5, Object(l["d"])(e.crackPassObj);
              case 5:
                a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.isCrack = !1, e.getData()), e.submitLoading = !1;
              case 9:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      crackSubmit: function () {
        var e = this;
        this.$refs.crackPassObj.validate(function (t) {
          t && e.crackSubmitBack();
        });
      },
      crackPassFunc: function () {
        this.$refs.crackPassObj.resetFields(), this.crackRest = [], this.crackPassObj.password = "", this.crackPassObj.user = "";
      },
      systemPwd: function (e, t, a, r, n) {
        var s = "0123456789",
          i = "abcdefghijklmnopqrstuvwxyz",
          o = "ABCDEFGHIJKLMNOPQRSTUVWXYZ",
          u = "~@#$%^&*(){}[]|",
          c = "",
          d = "",
          m = "";
        1 == a && (c += o[parseInt(26 * Math.random())], d += o), 1 == r && (c += i[parseInt(26 * Math.random())], d += i), 1 == t && (c += s[parseInt(10 * Math.random())], d += s), 1 == n && (c += u[parseInt(15 * Math.random())], d += u);
        for (var l = 0; l < e - c.length; l++) m += d[parseInt(Math.random() * d.length)];
        return m += c, m;
      },
