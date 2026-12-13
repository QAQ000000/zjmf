      data: function () {
        return {
          tableData: [],
          dialog: {
            title: "",
            type: "",
            dialogVisible: !1
          },
          addBotForm: {
            account: "",
            description: ""
          },
          imgSrc: "",
          addBotDialogVisible: !1,
          imageDialogVisible: !1,
          rowInfo: {},
          dialogForm: {
            type: "self",
            bot_serve_url: "",
            bot_client_url: "",
            sign_key: "",
            app_id: "",
            app_key: "",
            botList: []
          },
          timer: void 0
        };
      },
      created: function () {
        this.getTableData();
      },
      mounted: function () {},
      methods: {
        closeLoginDialog: function () {
          clearTimeout(this.timer);
        },
        loginOutBot: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.prev = 0, a.next = 3, c["c"].botLoginOutReq({
                    id: e.id
                  });
                case 3:
                  n = a.sent, 200 === n.data.status ? (t.$message.success(n.data.msg), t.getAccountList()) : t.$message.error(n.data.msg), a.next = 9;
                  break;
                case 7:
                  a.prev = 7, a.t0 = a["catch"](0);
                case 9:
                case "end":
                  return a.stop();
              }
            }, a, null, [[0, 7]]);
          }))();
        },
        getLoginStatus: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, c["c"].checkBotStatusReq({
                    id: e
                  });
                case 2:
                  n = a.sent, 200 === n.data.status && "online" === n.data.data.state && (clearTimeout(t.timer), t.getAccountList(), t.imageDialogVisible = !1);
                case 4:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        loginBot: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.prev = 0, a.next = 3, c["c"].botLoginReq({
                    id: e.id
                  });
                case 3:
                  n = a.sent, 200 === n.data.status ? (t.imgSrc = n.data.data.qrcode, t.imageDialogVisible = !0, clearTimeout(t.timer), t.timer = setInterval(function () {
                    t.getLoginStatus(e.id);
                  }, 3e3)) : t.$message.error(n.data.msg), a.next = 9;
                  break;
                case 7:
                  a.prev = 7, a.t0 = a["catch"](0);
                case 9:
                case "end":
                  return a.stop();
              }
            }, a, null, [[0, 7]]);
          }))();
        },
        delBot: function (e) {
          var t = this;
          this.$confirm(this.$lang.del_qq_num, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, c["c"].delBotReq({
                    id: e.id
                  });
                case 2:
                  n = a.sent, 200 === n.data.status ? (t.$message.success(n.data.msg), t.getAccountList()) : t.$message.error(n.data.msg);
                case 4:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        addBotSubmit: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return a = Object(l["a"])({
                    i_type: e.rowInfo.name
                  }, e.addBotForm), t.next = 3, c["c"].addBotReq(a);
                case 3:
                  n = t.sent, 200 === n.data.status ? (e.$message.success(n.data.msg), e.addBotDialogVisible = !1, e.getAccountList()) : e.$message.error(n.data.msg);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        toggle: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return n = {
                    id: e.id
                  }, 1 === e.status ? n.disable = 1 : 0 === e.status && (n.enable = 1), a.next = 4, c["c"].managementToggleReq(n);
                case 4:
                  r = a.sent, 200 === r.data.status ? t.$message.success(r.data.msg) : t.$message.error(r.data.msg), t.getTableData();
                case 7:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        closeBotDialog: function () {
          this.addBotForm = {
            account: "",
            description: ""
          };
        },
        closeDialog: function () {
          this.dialogForm = {
            type: "self",
            bot_serve_url: "",
            bot_client_url: "",
            sign_key: "",
            app_id: "",
            app_key: "",
            botList: []
          }, this.$refs.dialogForm.resetFields();
        },
        submit: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (a = {
                    config: {}
                  }, a.module = "automatic", a.name = e.rowInfo.name, a.config.type = e.dialogForm.type, "self" === e.dialogForm.type ? (a.config.bot_serve_url = e.dialogForm.bot_serve_url, a.config.sign_key = e.dialogForm.sign_key) : (a.config.app_id = e.dialogForm.app_id, a.config.app_key = e.dialogForm.app_key, a.config.bot_client_url = e.dialogForm.bot_client_url), t.prev = 5, n = {}, "install" !== e.dialog.type) {
                    t.next = 13;
                    break;
                  }
                  return t.next = 10, c["c"].installManagementReq(a);
                case 10:
                  n = t.sent, t.next = 18;
                  break;
                case 13:
                  if ("setting" !== e.dialog.type) {
                    t.next = 18;
                    break;
                  }
                  return a.id = e.rowInfo.id, t.next = 17, c["c"].managementSettingReq(a);
                case 17:
                  n = t.sent;
                case 18:
                  200 === n.data.status ? (e.$message.success(n.data.msg), e.dialog.dialogVisible = !1, e.getTableData()) : e.$message.error(n.data.msg), t.next = 23;
                  break;
                case 21:
                  t.prev = 21, t.t0 = t["catch"](5);
                case 23:
                case "end":
                  return t.stop();
              }
            }, t, null, [[5, 21]]);
          }))();
        },
        openDialog: function (e, t) {
          "toggle" === t ? this.toggle(e) : "setting" === t || "install" === t || "account" === t ? (this.dialog.title = this.$lang.hint, this.dialog.dialogVisible = !0, this.dialog.type = t, this.rowInfo = e, "setting" === t ? (this.rowInfo.config = e.config, this.dialogForm = Object(l["a"])({}, this.rowInfo.config)) : "account" === t && this.getAccountList()) : "uninstall" === t && this.uninstall(e);
        },
        getAccountList: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, a = {
                    i_type: e.rowInfo.name
                  }, t.next = 4, c["c"].botListReq(Object(l["a"])({}, a));
                case 4:
                  n = t.sent, 200 === n.data.status ? e.dialogForm.botList = n.data.data : e.$message.error(n.data.msg), t.next = 10;
                  break;
                case 8:
                  t.prev = 8, t.t0 = t["catch"](0);
                case 10:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 8]]);
          }))();
        },
        uninstall: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return n = {
                    module: e.module,
                    id: e.id
                  }, a.prev = 1, a.next = 4, c["c"].managementUninstallReq(n);
                case 4:
                  r = a.sent, 200 === r.data.status ? (t.$message.success(r.data.msg), t.getTableData()) : t.$message.error(r.data.msg), a.next = 10;
                  break;
                case 8:
                  a.prev = 8, a.t0 = a["catch"](1);
                case 10:
                case "end":
                  return a.stop();
              }
            }, a, null, [[1, 8]]);
          }))();
        },
        getTableData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, t.next = 3, c["c"].managementListReq();
                case 3:
                  a = t.sent, e.tableData = a.data.data, e.tableData.forEach(function (e) {
                    e.config = JSON.parse(e.config);
                  }), t.next = 10;
                  break;
                case 8:
                  t.prev = 8, t.t0 = t["catch"](0);
                case 10:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 8]]);
          }))();
        }
      },
      computed: {},
      beforeDestroy: function () {
        clearTimeout(this.timer);
      },
      watch: {}
    },
    p = u,
    f = (a("c2df"), a("2877")),
    d = Object(f["a"])(p, s, i, !1, null, "6dd4b52c", null),
    m = d.exports,
