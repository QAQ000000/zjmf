        getGroupDialogData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a, n, o, i, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.addGroupForm.id) {
                    t.next = 27;
                    break;
                  }
                  if ("1" != e.createType) {
                    t.next = 14;
                    break;
                  }
                  return t.next = 4, Object(c["w"])(e.addGroupForm.id);
                case 4:
                  if (r = t.sent, a = r.data, 200 === a.status) {
                    t.next = 8;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 8:
                  e.addGroupForm = a.data.productgroup, e.customfields = a.data.productgroup.customfields, e.firstGroups = a.data.firstGroups, e.cart_themes = a.data.cart_themes, t.next = 25;
                  break;
                case 14:
                  return t.next = 16, Object(c["o"])({
                    id: e.addGroupForm.id
                  });
                case 16:
                  if (n = t.sent, o = n.data, 200 === o.status) {
                    t.next = 20;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 20:
                  e.addGroupForm.name = o.data.productfirstgroup.name, e.addGroupForm.hidden = o.data.productfirstgroup.hidden, e.addGroupForm.is_upstream = o.data.productfirstgroup.is_upstream, e.addGroupForm.zjmf_api_id = o.data.productfirstgroup.zjmf_api_id, e.customfields = o.data.productfirstgroup.customfields || [];
                case 25:
                  t.next = 36;
                  break;
                case 27:
                  return t.next = 29, Object(c["w"])();
                case 29:
                  if (i = t.sent, s = i.data, 200 === s.status) {
                    t.next = 33;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 33:
                  e.firstGroups = s.data.firstGroups, e.addGroupForm.gid = s.data.firstGroups.length ? s.data.firstGroups[0].id : void 0, e.cart_themes = s.data.cart_themes;
                case 36:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        editGroupSubmit: function () {
          var e = this;
          this.$refs.addGroupFormRef.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(r) {
              var a, n, i, s, u, l;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (r) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    if ("1" != e.createType) {
                      t.next = 14;
                      break;
                    }
                    return "default" === e.addGroupForm.tpl_type && (e.addGroupForm.order_frm_tpl = "default"), a = Object(o["a"])({}, e.addGroupForm, {
                      customfields: e.customfields
                    }), e.btnLoading = !0, t.next = 8, Object(c["p"])(a);
                  case 8:
                    n = t.sent, i = n.data, 200 !== i.status ? e.$message.error(i.msg) : (e.getData(), e.$message.success(i.msg), e.addGroupVis = !1), e.btnLoading = !1, t.next = 22;
                    break;
                  case 14:
                    return s = Object(o["a"])({}, e.addGroupForm, {
                      customfields: e.customfields
                    }), e.btnLoading = !0, t.next = 18, Object(c["B"])(s);
                  case 18:
                    u = t.sent, l = u.data, 200 !== l.status ? e.$message.error(l.msg) : (e.getData(), e.$message.success(l.msg), e.addGroupVis = !1), e.btnLoading = !1;
                  case 22:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        groupDialogCancel: function () {
          this.addGroupVis = !1;
        },
        addGroupClose: function (e) {
          this.addGroupForm.publication = undefined;
          this.addGroupForm.headline = void 0, this.addGroupForm.tagline = void 0, this.addGroupForm.alias = void 0, this.seniorFlag = !1, this.addGroupForm.alias = "", this.isUsed = null, this.bmVerifyLoding = !1, this.createType = "1", this.addGroupForm.id = void 0, this.customfields = [], this.addGroupForm.name = "", this.$refs["addGroupFormRef"].resetFields(), this.$refs.addGroupFormRef.clearValidate(), this.addGroupForm.is_upstream = "", this.addGroupForm.zjmf_api_id = "";
        },
