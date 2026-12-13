    _ = __adminRender2,
    g = __adminStaticRenderFns2,
    b = {
      props: {
        plugInList: {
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
          formInfo: {
            notice_i_expired: {
              is_display_senior: 1,
              is_open: 0,
              template: "",
              qq: !1,
              wx: !1
            },
            notice_i_renew: {
              is_display_senior: 1,
              is_open: 0,
              template: "",
              qq: !1,
              wx: !1
            }
          },
          templateList: []
        };
      },
      created: function () {
        this.getNoticeSet(), this.getTemplateList();
      },
      mounted: function () {},
      methods: {
        getTemplateList: async function () {
          var a = await c["c"].getTemplateParamsReq();
          this.templateList = 200 === a.data.status ? a.data.data : [];
        },
        getNoticeSet: async function () {
          try {
            var a = await c["c"].getSettingReq({active: 1}), n = a.data;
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
            a.active = 1;
            var r = await c["c"].setSettingReq(Object(l["a"])({}, a));
            if (200 === r.data.status) { this.$message.success(r.data.msg); this.getNoticeSet(); }
            else this.$message.error(r.data.msg);
          } catch (error) {}
        }
      },
      computed: {},
      watch: {}
    },
    v = b,
    h = (a("39c1"), Object(f["a"])(v, _, g, !1, null, "950064bc", null)),
    w = h.exports,
