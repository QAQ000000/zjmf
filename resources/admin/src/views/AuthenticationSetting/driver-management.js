        getData: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(m["a"])(t.moduleName);
                case 3:
                  a = e.sent, i = a.data, 200 === i.status ? t.tableData = i.data : t.$message.error(i.msg), t.tableLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plInstallHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.sure_install_text, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(r["a"])(regeneratorRuntime.mark(function a() {
            var i, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(m["c"])({
                    name: t,
                    module: "certification"
                  });
                case 2:
                  i = a.sent, n = i.data, 200 === n.status ? (e.getData(), e.$message.success(n.msg)) : e.$message.warning(n.msg);
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        applyApi: function (t) {
          window.open(t.help_url);
        },
        plUnInstallHandleClick: function (t) {
          this.uninstallDialogVisible = !0, this.plid = t, this.pltitle = this.$lang.uninstall;
        },
        plUnInstallApi: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, e.next = 3, Object(m["h"])({
                    id: t.plid,
                    default: t.plModel.newGatewayId
                  });
                case 3:
                  a = e.sent, i = a.data, 200 === i.status ? (t.getData(), t.$message.success(i.msg), t.uninstallDialogVisible = !1) : t.$message.warning(i.msg), t.btnLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plToggleHandleClick: function (t, e) {
          var a = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            var n, r;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return a.toggleparam.id = t, a.toggleparam.disable = void 0, a.toggleparam.enable = void 0, a.toggleparam[e] = e, i.next = 6, Object(m["g"])(a.toggleparam);
                case 6:
                  n = i.sent, r = n.data, 200 === r.status ? (a.getData(), a.$message.success(r.msg), a.uninstallDialogVisible = !1) : a.$message.warning(r.msg);
                case 9:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        plToggleApi: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, t.toggleparam.default = t.plModel.newGatewayId, e.next = 4, Object(m["g"])(t.toggleparam);
                case 4:
                  a = e.sent, i = a.data, 200 === i.status ? (t.getData(), t.$message.success(i.msg), t.uninstallDialogVisible = !1) : t.$message.warning(i.msg), t.btnLoading = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plSettingHandleClick: function (t) {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function a() {
            var i, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(m["e"])(t);
                case 2:
                  i = a.sent, n = i.data, 200 === n.status ? e.plInfo = n.data.data : e.$message.error(n.msg), e.dialogVisible = !0;
                case 6:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        plCopyHandleClick: function (t) {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function a() {
            var i, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(m["b"])({
                    name: t.name
                  });
                case 2:
                  i = a.sent, n = i.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getData());
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        saveHandleClick: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i, n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  for (i in a = {
                    id: t.plInfo.id,
                    module: "certification",
                    config: []
                  }, t.plInfo.config) a.config[i] = t.plInfo.config[i].value;
                  return t.btnLoading = !0, e.next = 5, Object(m["d"])(t.$qs.stringify(a));
                case 5:
                  n = e.sent, r = n.data, 200 !== r.status ? t.$message.error(r.msg) : (t.$message.success(r.msg), t.dialogVisible = !1, t.getData()), t.btnLoading = !1;
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getGetways: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(b["d"])();
                case 2:
                  if (a = e.sent, i = a.data, 200 === i.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.gateway = i.gateway;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        sure: function () {
          this.plUnInstallApi();
        },
        plDialogClose: function () {},
        rowDrag: function () {
          var t = this,
            e = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(function () {
            g["a"].create(e, {
              animation: 500,
              handle: ".el-icon-rank",
              onEnd: function () {
                var e = Object(r["a"])(regeneratorRuntime.mark(function e(a) {
                  var i, n, r, s, o;
                  return regeneratorRuntime.wrap(function (e) {
                    while (1) switch (e.prev = e.next) {
                      case 0:
                        if (i = t.tableData[a.oldIndex], n = t.tableData[a.newIndex], a.newIndex !== a.oldIndex) {
                          e.next = 4;
                          break;
                        }
                        return e.abrupt("return", !1);
                      case 4:
                        return a.newIndex > a.oldIndex && (n = t.tableData[a.newIndex]), a.newIndex < a.oldIndex && (n = 0 === a.newIndex ? {
                          id: 0
                        } : t.tableData[a.newIndex - 1]), r = {
                          id: i.id,
                          moduleName: i.module,
                          pre_id: n.id
                        }, e.next = 9, Object(m["f"])(r);
                      case 9:
                        s = e.sent, o = s.data, 200 !== o.status ? t.$message.error(o.msg) : (t.$message.success(o.msg), t.getData());
                      case 12:
                      case "end":
                        return e.stop();
                    }
                  }, e);
                }));
                function a(t) {
                  return e.apply(this, arguments);
                }
                return a;
              }()
            });
          }, 500);
        }
