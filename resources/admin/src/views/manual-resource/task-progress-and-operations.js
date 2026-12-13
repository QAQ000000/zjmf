        cancelTask: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var a, n, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return t.$message.success(t.$lang.cancellation_request_made), a = {
                    id: e.id
                  }, r.next = 4, Object(c["d"])(a);
                case 4:
                  if (n = r.sent, s = n.data, 200 === s.status) {
                    r.next = 9;
                    break;
                  }
                  return t.$message.error(s.msg), r.abrupt("return");
                case 9:
                  e.result = null, t.$message.success(s.msg);
                case 11:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        getProgress: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var a, n, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return a = {
                    id: e.id
                  }, r.next = 3, Object(c["q"])(a);
                case 3:
                  if (n = r.sent, s = n.data, 200 === s.status) {
                    r.next = 8;
                    break;
                  }
                  return t.$message.error(s.msg), r.abrupt("return", !1);
                case 8:
                  if (e.reinstallObj = s.data, 0 !== s.data.length) {
                    r.next = 12;
                    break;
                  }
                  return e.reinstallObj.progress = 100, r.abrupt("return", !0);
                case 12:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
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
