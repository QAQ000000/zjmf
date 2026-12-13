        onIpmi: async function (e) {
          this.$confirm(this.$lang.sure_turn_on, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(c["w"])(e);
            if (200 !== data.status) {
              this.$message.error(data.msg);
              return;
            }
            this.$message.success(data.msg);
            this.getData();
          });
        },
        onDcim: async function (e) {
          this.$confirm(this.$lang.sure_turn_on, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(c["g"])(e);
            if (200 !== data.status) {
              this.$message.error(data.msg);
              return;
            }
            this.$message.success(data.msg);
            this.getData();
          });
        },
        offIpmi: async function (e) {
          this.$confirm(this.$lang.sure_turn_off, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(c["v"])(e);
            if (200 !== data.status) {
              this.$message.error(data.msg);
              return;
            }
            this.$message.success(data.msg);
            this.getData();
          });
        },
        offDcim: async function (e) {
          this.$confirm(this.$lang.sure_turn_off, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(c["f"])(e);
            if (200 !== data.status) {
              this.$message.error(data.msg);
              return;
            }
            this.$message.success(data.msg);
            this.getData();
          });
        },
        rebootIpmi: async function (e) {
          this.$confirm(this.$lang.sure_want_restart, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(c["x"])(e);
            if (200 !== data.status) {
              this.$message.error(data.msg);
              return;
            }
            this.$message.success(data.msg);
            this.getData();
          });
        },
        rebootDcim: async function (e) {
          this.$confirm(this.$lang.sure_want_restart, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(c["h"])(e);
            if (200 !== data.status) {
              this.$message.error(data.msg);
              return;
            }
            this.$message.success(data.msg);
            this.getData();
          });
        },
        vncIpmi: async function (e) {
          this.$confirm(this.$lang.sure_want_open_VNC, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(c["y"])(e);
            if (200 !== data.status) {
              this.$message.error(data.msg);
              return;
            }
            open(data.vnc_url);
          });
        },
        vncDcim: async function (e) {
          this.$confirm(this.$lang.sure_want_open_VNC, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(c["j"])(e);
            if (200 !== data.status) {
              this.$message.error(data.msg);
              return;
            }
            this.vncDcim02({
              password: data.data.password,
              url: data.data.url
            });
          });
        },
        vncDcim02: async function (e) {
          open("upper/dcim_client/vnc?password=".concat(e.password, "&url=").concat(e.url));
        },
