      getDcimServerList: async function () {
        this.search.id = this.hid;
        const { data } = await Object(l["h"])(this.search);
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.dcimTableData = data.data.list;
          this.total = data.data.count;
          this.server_groupOptions = data.data.server_group;
        }
      },
      handleSizeChange: async function (_size) {
        this.search.page = 1;
        this.getDcimServerList();
      },
      handleCurrentChange: async function (_page) {
        this.getDcimServerList();
      },
      toInnerPage: function (e, t) {
        this.preWindow && this.preWindow.close();
        this.preWindow = window.open("#/customer-view/product-innerpage?id=" + encodeURIComponent(e) + "&hid=" + encodeURIComponent(t));
      },
      assignHandleClick: async function (dcimId) {
        const { data } = await Object(l["f"])({ id: this.hid, dcimid: Number(dcimId) });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.dcimAssignDialog = false;
          this.getData();
        }
      },
      setFree: function () {
        this.$confirm(this.$lang.executing_idle, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel,
          type: "warning"
        }).then(async () => {
          const { data } = await Object(l["g"])({ id: this.hid });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
            this.getData();
          }
        }).catch(() => {});
      },
      dcimDialogClosed: function () {
        this.search.page = 1, this.search.limit = 50;
      },
      creatOrderHandleClick: function () {
        this.$router.push({
          path: "/add-order",
          query: {
            uid: this.id
          }
        });
      },
      getPowerStatus: async function () {
        this.powerLoading = true;
        const { data } = await Object(l["r"])({ id: this.hid });
        if (data.status !== 200) {
          this.$message.error(data.msg);
          this.powerStatus = "unknown";
          this.powerInfo.msg = data.msg;
        } else {
          this.powerStatus = data.data.power;
          this.powerInfo = data.data;
        }
        this.powerLoading = false;
      },
      timerSet: function () {
        if (!this.hostTaskActive()) return;
        clearInterval(this.timer);
        var e = this;
        this.timer = setInterval(function () {
          e.getProgress();
        }, 4e3);
      },
