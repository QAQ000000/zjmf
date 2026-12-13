      syncInfoClick: async function () {
        const { data } = await Object(l["i"])({ id: this.hid, func: "sync" });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.getData();
        }
        this.createLoading = false;
        this.unsuspendLoading = false;
        this.terminateLoading = false;
      },
      domainStatusChange: function (e) {
        "Suspended" === e && (this.pauseDialogVisible = !0);
      },
      pausePage: async function () {
        const { data } = await Object(l["k"])({ hostid: this.hid });
        if (data.status !== 200) this.$message.error(data.msg);
        else this.reasonTypeOpitons = data.data.reason;
      },
      pauseSubmit: async function () {
        this.suspendLoading = true;
        const { data } = await Object(m["g"])({
          id: this.hid,
          reason_type: this.pauseForm.reason_type_custom || this.pauseForm.reason_type,
          reason: this.pauseForm.reason,
          func: "suspend"
        });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.pauseDialogVisible = false;
          this.getData();
        }
        this.suspendLoading = false;
      },
      onHandleClick: async function () {
        this.onLoading = true;
        const { data } = await Object(l["p"])({ id: this.hid });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.getData();
        }
        this.onLoading = false;
      },
      offHandleClick: async function () {
        this.offLoading = true;
        const { data } = await Object(l["o"])({ id: this.hid });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.getData();
        }
        this.offLoading = false;
      },
      rebootHandleClick: async function () {
        this.rebootLoading = true;
        const { data } = await Object(l["q"])({ id: this.hid });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.getData();
        }
        this.rebootLoading = false;
      },
      bmcHandleClick: async function () {
        this.bmcLoading = true;
        const { data } = await Object(l["b"])({ id: this.hid });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.getData();
        }
        this.bmcLoading = false;
      },
      kvmHandleClick: async function () {
        this.kvmLoading = true;
        const { data } = await Object(l["m"])({ id: this.hid });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.getData();
          this.downloadFiles(data.name);
        }
        this.kvmLoading = false;
      },
      ikvmHandleClick: async function () {
        this.ikvmLoading = true;
        const { data } = await Object(l["l"])({ id: this.hid });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.getData();
          this.downloadFiles(data.name);
        }
        this.ikvmLoading = false;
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
      vncHandleClick: async function () {
        const { data } = await Object(l["n"])({ id: this.hid });
        if (data.status !== 200) {
          this.$message.error(data.msg);
          return;
        }

        const url = "dcim/novnc?password=".concat(data.data.password, "&url=")
          .concat(data.data.url, "&host_token=", encodeURIComponent(data.data.host_token || ""));
        const width = 1100;
        const height = 550;
        const top = (window.screen.availHeight - 30 - height) / 2;
        const left = (window.screen.availWidth - 10 - width) / 2;
        window.open(url, "QRcodeWin" + this.hid, "height=" + height + ", width=" + width + ", top=" + top + ", left=" + left + ",toolbar=no, menubar=no,  scrollbars=yes,resizable=yes,location=no, status=no");
      },
