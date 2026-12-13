        cancelTask: async function (row) {
          this.$message.success(this.$lang.cancellation_request_made);
          const { data } = await Object(c["d"])({ id: row.id });
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          row.result = null;
          this.$message.success(data.msg);
        },
        getProgress: async function (row) {
          const { data } = await Object(c["q"])({ id: row.id });
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return false;
          }
          row.reinstallObj = data.data;
          if (data.data.length === 0) {
            row.reinstallObj.progress = 100;
            return true;
          }
        },
        goProduct: function (e) {
          var t = e.hostid;
          this.$router.push({
            path: "/customer-view/product-innerpage",
            query: {
              hid: t,
              id: e.uid
            }
          });
        },
        operation: function (e, t) {
          "dcim_client" === t.control_mode ? this.dcimOperation(e, t) : this.ipmiOperation(e, t);
        },
        dcimOperation: function (e, t) {
          switch (e) {
            case "on":
              this.onDcim(t.id);
              break;
            case "off":
              this.offDcim(t.id);
              break;
            case "reboot":
              this.rebootDcim(t.id);
              break;
            case "vnc":
              this.vncDcim(t.id);
              break;
            case "reinstall":
              this.reinstallDcim(t.id);
              break;
            case "crackPass":
              this.crackPassDcim(t.id);
              break;
            default:
              break;
          }
        },
        ipmiOperation: function (e, t) {
          switch (e) {
            case "on":
              this.onIpmi(t.id);
              break;
            case "off":
              this.offIpmi(t.id);
              break;
            case "reboot":
              this.rebootIpmi(t.id);
              break;
            case "vnc":
              this.vncIpmi(t.id);
              break;
            default:
              break;
          }
        },
