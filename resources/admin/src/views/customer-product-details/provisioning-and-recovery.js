      reinstallHandleClick: function () {
        if (this.progress === 100) {
          this.isReloadSystem = true;
          return;
        }
        this.$confirm(this.$lang.execut_reload_system, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel,
          type: "warning"
        }).then(async () => {
          this.isReloadSystem = true;
        }).catch(() => {});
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
      async portRandom() {
        this.reloadSystemData.port = Math.floor(1e4 * Math.random()) + 1e4;
      },
      async saveReloadSystem() {
        (this.versionsArray || []).forEach(version => {
          if (this.reloadSystemData.versionsVal === version.id) this.reinstallOsName = version.name;
        });
        this.operationName = this.$lang.reinstall_the_system;
        this.progress = 0;
        const payload = {
          id: this.hid,
          os: this.reloadSystemData.versionsVal,
          password: this.reloadSystemData.rootPass,
          action: 0,
          port: this.reloadSystemData.port,
          part_type: this.reloadSystemData.subareaType,
          disk: this.reloadSystemData.disk,
          check_disk_size: 1
        };
        this.$refs.reloadSystemDataRef.validate(async valid => {
          if (!valid) return false;

          this.submitLoading = true;
          let {data} = await Object(l["s"])(payload);
          let success = data.status === 200;
          if (!success && data.confirm) {
            payload.check_disk_size = 0;
            ({innerdata: data} = await Object(l["s"])(payload));
            success = data.status === 200;
          }
          if (success) {
            this.$message.success(data.msg);
            this.isReloadSystem = false;
            this.timerSet();
          } else {
            this.$message.error(data.msg);
          }
          this.submitLoading = false;
        });
      },
      async getProgress() {
        const {data: result} = await Object(l["u"])({id: this.hid});
        if (result.status !== 200) {
          this.$message.error(result.msg);
          clearInterval(this.timer);
          this.reinstallOsName = "";
          this.reInstallOsInfo.host_data.os = "";
          this.operationStepInfo = "";
          this.operationName = "";
          this.progress = 100;
          return;
        }
        const {data} = result;
        if (data.last_result) {
          if (data.last_result.status === "1") {
            this.progress = 100;
            this.operationName = data.last_result.act;
            clearInterval(this.timer);
          }
          return;
        }
        this.progress = Number(data.progress);
        this.isFinish = !data.task_type;
        this.operationStepInfo = data.step;
        if (data.task_type === "0") {
          this.operationName = this.$lang.reinstall_the_system;
          this.reinstallOsName = data.reinstall_msg;
        } else if (data.task_type === "1") {
          this.operationName = this.$lang.rescue_system;
        } else if (data.task_type === "2") {
          this.operationName = this.$lang.cracking_password;
        }
        if (this.progress === 100) clearInterval(this.timer);
      },
      async initPageProgress() {
        const {data: result} = await Object(l["u"])({id: this.hid});
        if (result.status !== 200) {
          this.$message.error(result.msg);
          clearInterval(this.timer);
          return;
        }
        const {data} = result;
        if (data.task_type) {
          this.timerSet();
          if (data.task_type === "0") this.operationName = this.$lang.reinstall_the_system;
          else if (data.task_type === "1") this.operationName = this.$lang.rescue_system;
          else if (data.task_type === "2") this.operationName = this.$lang.cracking_password;
          this.operationStepInfo = data.step;
        } else if (data.last_result && data.last_result.status === "1") {
          this.progress = 100;
          this.operationName = data.last_result.act;
        }
      },
      async cancelTask() {
        const {data} = await Object(l["c"])({id: this.hid});
        if (data.status !== 200) this.$message.error(data.msg);
        else clearInterval(this.timer);
      },
      async cancelHandleClick() {
        this.$confirm(this.$lang.sure_to_terminate, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel,
          type: "warning"
        }).then(async () => {
          const {data} = await Object(l["c"])({id: this.hid});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          this.getData();
          clearInterval(this.timer);
        }).catch(() => {});
      },
      rescueHandleClick: function () {
        if (this.progress === 100) {
          this.rescueDialogFormVisible = true;
          return;
        }
        this.$confirm(this.$lang.execute_rescue_system, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel
        }).then(async () => {
          this.rescueDialogFormVisible = true;
        }).catch(() => {});
      },
      async rescueSubmit() {
        this.operationName = this.$lang.rescue_system;
        this.progress = 0;
        this.submitLoading = true;
        const {data} = await Object(l["t"])(this.rescueForm);
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.rescueDialogFormVisible = false;
          this.getData();
        }
        this.submitLoading = false;
      },
      crackPassHandleClick: function () {
        const openDialog = () => {
          this.isCrack = true;
          this.crackPassObj.password = this.systemPwd(
            Number(this.passwordRules.len_num), Number(this.passwordRules.num), Number(this.passwordRules.upper),
            Number(this.passwordRules.lower), Number(this.passwordRules.special)
          );
        };
        if (this.progress === 100) {
          openDialog();
          return;
        }
        this.$confirm(this.$lang.executing_crack_password, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel,
          type: "warning"
        }).then(async () => {
          openDialog();
        }).catch(() => {});
      },
      async crackSubmitBack() {
        this.operationName = this.$lang.cracking_password;
        this.progress = 0;
        this.submitLoading = true;
        const {data} = await Object(l["d"])(this.crackPassObj);
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.isCrack = false;
          this.getData();
        }
        this.submitLoading = false;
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
