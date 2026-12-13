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
    }), Object(n["a"])(r, "getDcimProgress", async function () {
      const {data: result} = await Object(c["q"])({id: this.pageData.host_data.upper_reaches_res});
      if (result.status !== 200) {
        this.$message.error(result.msg);
        return false;
      }
      if (result.data.progress) this.reinstallProgress = true;
      this.reinstallObj = result.data;
      if (result.data.length === 0) {
        this.reinstallObj.progress = 100;
        this.reinstallProgress = false;
        clearInterval(this.reinstallTimer);
        return true;
      }
    }), Object(n["a"])(r, "randomPort", function () {
      var e = parseInt(65535 * Math.random() + 100);
      e >= 100 && e <= 65535 && (this.osReinstallFrom.port = e);
    }), Object(n["a"])(r, "osChange", function () {
      -1 !== this.osReinstallFrom.osSelected[0].indexOf("Win") ? this.osReinstallFrom.port = 3389 : this.osReinstallFrom.port = 22;
    }), Object(n["a"])(r, "saveReinstall", function () {
      this.$refs.osReinstall.validate(async valid => {
        if (!valid) return false;

        this.submitLoading = true;
        const {data} = await Object(l["i"])({
          id: this.hid,
          func: "reinstall",
          os: this.osReinstallFrom.osSelected[1],
          port: this.osReinstallFrom.port
        });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.getData();
          if (this.pageData.module_power_status) this.getPowerStatusCycle();
        }
        this.reinstallDialog = false;
        this.submitLoading = false;
      });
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
      this.$refs.crackPassword.validate(async valid => {
        if (!valid) return false;

        this.submitLoading = true;
        const {data} = await Object(l["i"])({
          id: this.hid,
          func: "crack_pass",
          password: this.crackFrom.password
        });
        if (data.status !== 200) {
          this.errorMsg = data.msg;
        } else {
          this.crackDialog = false;
          this.$message.success(data.msg);
          this.getData();
          this.scheduleHostAction(() => {
            this.getStatus();
          }, 2000);
        }
        this.submitLoading = false;
      });
    }), Object(n["a"])(r, "saveSuspend", function () {
      this.$refs.suspendRef.validate(async valid => {
        if (!valid) return false;

        this.submitLoading = true;
        const {data} = await Object(l["i"])({
          id: this.hid,
          func: "suspend",
          reason: this.suspendFrom.reason,
          reason_type: this.suspendFrom.reason_type
        });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.suspendDialog = false;
          this.$message.success(data.msg);
          this.getData();
          if (this.pageData.module_power_status) this.getPowerStatusCycle();
        }
        this.submitLoading = false;
      });
    }), Object(n["a"])(r, "applyToInterface", function () {
      this.$confirm(this.$lang.confirm_modify_configuration, this.$lang.hint, {
        confirmButtonText: this.$lang.confirm,
        cancelButtonText: this.$lang.cancel,
        type: "warning"
      }).then(async () => {
        const payload = {hid: this.hid, configoption: []};
        this.configArray.forEach(option => {
          if (option.option_type === 5 || option.option_type === 12) {
            payload.configoption[option.id] = option.option_value[1];
          } else {
            payload.configoption[option.id] = option.option_value;
            if (option.option_type == 20) {
              option.son.forEach(child => {
                payload.configoption[child.id] = child.option_value;
              });
            }
          }
        });
        this.submitLoading = true;
        const {data} = await Object(m["j"])(this.$qs.stringify(payload));
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.getData();
        }
        this.submitLoading = false;
      }).catch(() => {});
