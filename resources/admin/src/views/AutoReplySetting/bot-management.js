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
        loginOutBot: async function (bot) {
          try {
            const {data} = await c["c"].botLoginOutReq({id: bot.id});
            if (data.status === 200) {
              this.$message.success(data.msg);
              this.getAccountList();
            } else {
              this.$message.error(data.msg);
            }
          } catch {}
        },
        getLoginStatus: async function (id) {
          const {data} = await c["c"].checkBotStatusReq({id});
          if (data.status === 200 && data.data.state === "online") {
            clearTimeout(this.timer);
            this.getAccountList();
            this.imageDialogVisible = false;
          }
        },
        loginBot: async function (bot) {
          try {
            const {data} = await c["c"].botLoginReq({id: bot.id});
            if (data.status === 200) {
              this.imgSrc = data.data.qrcode;
              this.imageDialogVisible = true;
              clearTimeout(this.timer);
              this.timer = setInterval(() => {
                this.getLoginStatus(bot.id);
              }, 3000);
            } else {
              this.$message.error(data.msg);
            }
          } catch {}
        },
        delBot: function (bot) {
          this.$confirm(this.$lang.del_qq_num, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await c["c"].delBotReq({id: bot.id});
            if (data.status === 200) {
              this.$message.success(data.msg);
              this.getAccountList();
            } else {
              this.$message.error(data.msg);
            }
          }).catch(function () {});
        },
        addBotSubmit: async function () {
          const payload = Object(l["a"])({i_type: this.rowInfo.name}, this.addBotForm);
          const {data} = await c["c"].addBotReq(payload);
          if (data.status === 200) {
            this.$message.success(data.msg);
            this.addBotDialogVisible = false;
            this.getAccountList();
          } else {
            this.$message.error(data.msg);
          }
        },
        toggle: async function (row) {
          const payload = {id: row.id};
          if (row.status === 1) payload.disable = 1;
          else if (row.status === 0) payload.enable = 1;
          const {data} = await c["c"].managementToggleReq(payload);
          if (data.status === 200) this.$message.success(data.msg);
          else this.$message.error(data.msg);
          this.getTableData();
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
        submit: async function () {
          const payload = {config: {}, module: "automatic", name: this.rowInfo.name};
          payload.config.type = this.dialogForm.type;
          if (this.dialogForm.type === "self") {
            payload.config.bot_serve_url = this.dialogForm.bot_serve_url;
            payload.config.sign_key = this.dialogForm.sign_key;
          } else {
            payload.config.app_id = this.dialogForm.app_id;
            payload.config.app_key = this.dialogForm.app_key;
            payload.config.bot_client_url = this.dialogForm.bot_client_url;
          }
          try {
            let response;
            if (this.dialog.type === "install") {
              response = await c["c"].installManagementReq(payload);
            } else if (this.dialog.type === "setting") {
              payload.id = this.rowInfo.id;
              response = await c["c"].managementSettingReq(payload);
            } else {
              return;
            }
            const {data} = response;
            if (data.status === 200) {
              this.$message.success(data.msg);
              this.dialog.dialogVisible = false;
              this.getTableData();
            } else {
              this.$message.error(data.msg);
            }
          } catch {}
        },
        openDialog: function (e, t) {
          "toggle" === t ? this.toggle(e) : "setting" === t || "install" === t || "account" === t ? (this.dialog.title = this.$lang.hint, this.dialog.dialogVisible = !0, this.dialog.type = t, this.rowInfo = e, "setting" === t ? (this.rowInfo.config = e.config, this.dialogForm = Object(l["a"])({}, this.rowInfo.config)) : "account" === t && this.getAccountList()) : "uninstall" === t && this.uninstall(e);
        },
        getAccountList: async function () {
          try {
            const payload = {i_type: this.rowInfo.name};
            const {data} = await c["c"].botListReq(Object(l["a"])({}, payload));
            if (data.status === 200) this.dialogForm.botList = data.data;
            else this.$message.error(data.msg);
          } catch {}
        },
        uninstall: async function (row) {
          const payload = {module: row.module, id: row.id};
          try {
            const {data} = await c["c"].managementUninstallReq(payload);
            if (data.status === 200) {
              this.$message.success(data.msg);
              this.getTableData();
            } else {
              this.$message.error(data.msg);
            }
          } catch {}
        },
        getTableData: async function () {
          try {
            const {data} = await c["c"].managementListReq();
            this.tableData = data.data;
            this.tableData.forEach(row => {
              row.config = JSON.parse(row.config);
            });
          } catch {}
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
