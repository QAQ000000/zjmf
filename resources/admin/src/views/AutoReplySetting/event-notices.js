    y = __adminRender3,
    x = __adminStaticRenderFns3,
    k = {
      props: {
        plugInList: {
          required: !0,
          default: function () {
            return {
              isQQopen: !1,
              isWXopen: !1
            };
          }
        }
      },
      data: function () {
        return {
          advanced: !1,
          formInfo: {
            i_reboot: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_boot_up: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_break_password: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_place_order: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_query_traffic: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_reload: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_renew: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_replace_port: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_request_refund: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_shut_down: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_bandwidth: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            }
          }
        };
      },
      created: function () {
        this.getFormInfo();
      },
      mounted: function () {},
      methods: {
        getFormInfo: async function () {
          try {
            var a = await c["c"].getSettingReq({active: 0}), n = a.data;
            if (n.data) for (var key in n.data) {
              this.formInfo[key] = Object(l["a"])({}, n.data[key], {qq: !1, wx: !1});
              n.data[key].senior_i_type.forEach(function (type) {
                if (type === "qq") this.formInfo[key].qq = !0;
                if (type === "wx") this.formInfo[key].wx = !0;
              }, this);
            }
          } catch (error) {}
        },
        changeSwitch: async function () {
          try {
            var a = {config: Object(l["a"])({}, this.formInfo)};
            for (var key in a.config) {
              a.config[key].senior_i_type = [];
              if (this.formInfo[key].qq) a.config[key].senior_i_type.push("qq");
              if (this.formInfo[key].wx) a.config[key].senior_i_type.push("wx");
              delete a.config[key].qq;
              delete a.config[key].wx;
            }
            a.active = 0;
            var r = await c["c"].setSettingReq(Object(l["a"])({}, a));
            if (200 === r.data.status) { this.$message.success(r.data.msg); this.getFormInfo(); }
            else this.$message.error(r.data.msg);
          } catch (error) {}
        }
      },
      computed: {},
      watch: {}
    },
    $ = k,
    I = Object(f["a"])($, y, x, !1, null, "11c13db9", null),
    q = I.exports,
