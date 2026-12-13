        groupSelectChange: function (e, t) {
          var r = this;
          this.defaultTableData = [], this.globalConfig = [], this.globalPid = [], this.globalGroup = [], this.globalTableData = [], (e || []).forEach(function () {
            var e = Object(n["a"])(regeneratorRuntime.mark(function e(c) {
              var n, i;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    return r.tableLoading = !0, e.next = 3, Object(u["l"])(c, 1);
                  case 3:
                    n = e.sent, i = n.data, 200 === i.status ? (r.edition = i.edition, i.group.global ? (r.globalPid = i.pid, r.globalGroup.push(i.group), r.globalTableData = [].concat(Object(a["a"])(i.options), Object(a["a"])(r.globalTableData)), r.globalConfig.push({
                      group: i.group,
                      pid: i.pid,
                      data: i.options
                    })) : (r.defaultPid = i.pid, r.defaultGroup = i.group, r.defaultTableData = [].concat(Object(a["a"])(i.options), Object(a["a"])(r.defaultTableData)), r.defaultTableData.length ? r.hasDefault = !0 : r.hasDefault = !1, !r.defaultTableData.length && t && r.deleteDefaultGroup())) : r.$message.error(i.msg), r.tableLoading = !1;
                  case 7:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        confirmHandleClick: function () {
          var e = this;
          this.$refs.groupForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(r) {
              var c, a;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (r) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return e.btnLoading = !0, t.next = 5, Object(u["c"])(e.groupFormData);
                  case 5:
                    c = t.sent, a = c.data, 200 === a.status ? (e.$message.success(a.msg), e.getData(), e.groupDialog = !1) : e.$message.error(a.msg), e.btnLoading = !1;
                  case 9:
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
        cancelHandleClick: function () {
          this.groupDialog = !1;
        },
        groupDialogClose: function () {
          this.$refs.groupForm.resetFields(), this.$refs.groupForm.clearValidate();
        },
        addOptionHandlePre: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, c;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (e.defaultTableData.length) {
                    t.next = 12;
                    break;
                  }
                  return e.btnLoading = !0, e.groupFormData.name = e.editProductFormData.name, e.groupFormData.description = e.editProductFormData.name, t.next = 6, Object(u["c"])(e.groupFormData);
                case 6:
                  r = t.sent, c = r.data, 200 === c.status ? (e.$message.success(c.msg), e.getData(), e.addOptionHandleClick(c.groupid)) : e.$message.error(c.msg), e.btnLoading = !1, t.next = 13;
                  break;
                case 12:
                  e.addOptionHandleClick(e.defaultGroup.id);
                case 13:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        toSenior: function () {
          var e = this,
            t = this.$baseUrl + "/#/senior-config?id=" + this.productId;
          this.preWindow = window.open(t, "newwindow", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=no, status=no");
          var r = setInterval(function () {
            e.preWindow.closed && (clearInterval(r), e.activeName = "configuration");
          }, 500);
        },
        addOptionHandleClick: function (e) {
          var t = this,
            r = this.$baseUrl + "/#/edit-configurable-option1?groupId=" + e + "&pid=" + this.productId + "&optType=" + this.optType;
          this.preWindow = window.open(r, "newwindow", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=no, status=no");
          var c = setInterval(function () {
            t.preWindow.closed && (clearInterval(c), t.groupSelectChange(t.editProductFormData.configoptionlinks), t.activeName = "configuration");
          }, 500);
        },
        editOptionHanleClick: function (e) {
          var t = this,
            r = this.$baseUrl + "/#/edit-configurable-option1?groupId=" + e.gid + "&optionId=" + e.id + "&pid=" + this.productId + "&optType=" + this.optType + "&prePage=" + this.prePage + "&optionType=" + e.option_type;
          this.preWindow && this.preWindow.close(), this.preWindow = window.open(r, "newwindow", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=no, status=no");
          var c = setInterval(function () {
            t.preWindow.closed && (clearInterval(c), t.groupSelectChange(t.editProductFormData.configoptionlinks), t.activeName = "configuration");
          }, 500);
        },
        deleteOptionHandleClick: function (e) {
          var t = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(u["e"])(e).then(function (e) {
              200 === e.data.status ? (t.$message.success(e.data.msg), t.groupSelectChange(t.editProductFormData.configoptionlinks, "delete")) : t.$message.error(e.data.msg);
            });
          }).catch(function () {});
        },
        deleteDefaultGroup: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, c;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(u["d"])(e.defaultGroup.id);
                case 2:
                  r = t.sent, c = r.data, 200 !== c.status ? e.$message.error(c.msg) : e.getData();
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        saveConfig: function (e, t, r, c) {
          var a = this;
          return Object(n["a"])(regeneratorRuntime.mark(function n() {
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  Array.isArray(e) ? (c || []).forEach(function (e) {
                    a.saveConfigAPi(e.group, e.pid, e.data);
                  }) : a.saveConfigAPi(e, t, r);
                case 1:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        saveConfigAPi: function (e, t, r) {
          var c = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var n, i, o;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return n = {}, n.gid = e.id, n.name = e.name, n.description = e.description, n.productlinks = [], (t || []).forEach(function (e) {
                    n.productlinks.push(e.pid);
                  }), n.order = [], n.hidden = [], n.upgrade = [], n.is_discount = [], n.is_rebate = [], (r || []).forEach(function (e) {
                    n.order[e.id] = e.order, n.hidden[e.id] = e.hidden, n.upgrade[e.id] = e.upgrade, n.is_discount[e.id] = e.is_discount, n.is_rebate[e.id] = e.is_rebate;
                  }), a.next = 14, Object(u["k"])(c.$qs.stringify(n));
                case 14:
                  i = a.sent, o = i.data, 200 === o.status ? (c.$message.success(o.msg), c.groupSelectChange(c.editProductFormData.configoptionlinks)) : c.$message.error(o.msg);
                case 17:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
