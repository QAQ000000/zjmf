        add_group: function (e) {
          this.$valIsNull(this.group_list[e].id) && (this.$set(this.group_list[e], "sub_son", []), this.$set(this.group_list[e], "option_name", this.group_list[e].option_name), this.$set(this.group_list[e], "id", 2 * new Date().getTime() + "addNull"));
          var t = {
            option_name: "",
            id: new Date().getTime() + "addNull",
            disabled: !0
          };
          this.domUpdate = !1, this.group_list[e].sub_son.push(t), this.group_list[e].addShow = !1, this.domUpdate = !0;
        },
        del_list: function (e, t) {
          var i = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  -1 != t.toString().indexOf("addNull") ? i.group_list[e].sub_son.map(function (a, o) {
                    a.id == t && i.group_list[e].sub_son.splice(o, 1);
                  }) : i.$confirm("此操作将删除该级内容及其下级数据, 是否继续?", "提示", {
                    confirmButtonText: "确定",
                    cancelButtonText: "取消",
                    type: "warning"
                  }).then(Object(n["a"])(regeneratorRuntime.mark(function a() {
                    var o, n;
                    return regeneratorRuntime.wrap(function (a) {
                      while (1) switch (a.prev = a.next) {
                        case 0:
                          return a.next = 2, Object(l["n"])({
                            sub_id: t
                          });
                        case 2:
                          o = a.sent, n = o.data, i.domUpdate = !1, i.group_list[e].addShow = !0, i.domUpdate = !0, 200 !== n.status ? i.$message.error(n.msg) : i.editConfigPage();
                        case 8:
                        case "end":
                          return a.stop();
                      }
                    }, a);
                  })));
                case 1:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        moduleDrag: function () {
          const targets = [0, 1, 2, 3, 4].map(index =>
            document.querySelector("#group_center" + index)
          );
          targets.forEach((target, index) => {
            if (!target) return;

            setTimeout(() => {
              r["a"].create(target, {
                animation: 500,
                handle: ".el-icon-sort",
                onEnd: async ({ oldIndex, newIndex }) => {
                  const items = this.group_list[index].sub_son;
                  const moved = items[oldIndex];
                  items.splice(oldIndex, 1);
                  items.splice(newIndex, 0, moved);

                  const ids = [];
                  items.forEach(item => ids.push(item.id));
                  Object(l["r"])({ sub_ids: ids });
                }
              });
            }, 500);
          });
        },
        inputBlur: function (e, t, i, a, o) {
          var r = this;
          return Object(n["a"])(regeneratorRuntime.mark(function n() {
            var s, u, c;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return r.getFocus = !1, s = 0 == e ? {
                    gid: Number(r.groupId),
                    option_name: r.optionFormData.option_name,
                    option_type: r.optionFormData.option_type,
                    linkage_pid: 0,
                    is_discount: 0,
                    unit: r.optionFormData.unit,
                    option_id: -1 == r.group_list[e].id.toString().indexOf("addNull") ? r.group_list[e].id : 0,
                    notes: r.optionFormData.notes,
                    senior: r.optionFormData.senior,
                    option_sub_name: t,
                    sub_linkage_pid: 0,
                    hidden: 0,
                    sub_option_id: r.updateSubId ? r.updateSubId : 0
                  } : {
                    gid: Number(r.groupId),
                    option_name: r.group_list[e].option_name,
                    option_type: r.optionFormData.option_type,
                    linkage_pid: r.group_list[e - 1].id,
                    is_discount: 0,
                    unit: r.optionFormData.unit,
                    senior: r.optionFormData.senior,
                    option_id: -1 == i.toString().indexOf("addNull") ? i : 0,
                    notes: r.optionFormData.notes,
                    option_sub_name: t,
                    sub_linkage_pid: o,
                    hidden: 0,
                    sub_option_id: r.updateSubId ? r.updateSubId : 0
                  }, n.next = 4, Object(l["q"])(s);
                case 4:
                  if (u = n.sent, c = u.data, 200 == c.status) {
                    n.next = 9;
                    break;
                  }
                  return r.$message.error(c.msg), n.abrupt("return");
                case 9:
                  r.domUpdate = !1, r.$route.query.optionId || (r.optionId = c.option_id, r.$router.push({
                    path: "/edit-configurable-option1",
                    query: {
                      groupId: r.groupId,
                      optionId: c.option_id,
                      pid: r.pid
                    }
                  }).catch(function (e) {})), r.$valIsNull(r.group_list[e]) || r.group_list[e].sub_pid != o || r.group_list[e].sub_son.map(function (i) {
                    i.id == a && (r.$set(i, "option_name", t), r.$set(i, "disabled", !1), "number" !== typeof a && (r.$set(i, "id", c.sub_option_id), r.$set(r.group_list[e], "id", c.option_id)));
                  }), r.domUpdate = !0;
                case 13:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        inputFocus: function (e) {
          this.getFocus = !0, -1 == e.toString().indexOf("addNull") ? this.updateSubId = e : this.updateSubId = void 0;
        },
        edit_this: function (e, t, i) {
          var a = this;
          this.updateSubIndex && this.group_list[this.updateSubIndex].sub_son.map(function (e) {
            a.$set(e, "disabled", !1);
          }), this.updateSubId = t, this.updateSubIndex = e, this.group_list[e].sub_son.map(function (e) {
            e.id == t && a.$set(e, "disabled", !0);
          });
        },
        sub_input_click: function (e, t) {
          var i = this;
          e < 4 && (this.addPushIndex = e + 1), this.group_list[e].sub_son.map(function (e) {
            e.id == t ? i.$set(e, "checkSub", !0) : i.$set(e, "checkSub", !1);
          }), this.updateSubId = t, this.group_list.splice(e + 1, this.group_list.length - 1), Object(l["o"])({
            id: t
          }).then(function (e) {
            i.$valIsNull(e.data.data) ? i.group_list.push({}) : i.group_list.push(e.data.data), setTimeout(function () {
              i.moduleDrag();
            }, 500);
          });
        },
        edit_group: function (e) {
          var t = this;
          this.iLoading = !0, this.showIDom = !1;
          var i = location.href.split("?")[0],
            a = this.$route.query;
          this.$set(a, "groupId", e.gid), this.$set(a, "optionId", e.id), this.$set(a, "titleHide", !0), this.$set(a, "updatePirce", 1), i += "?" + this.setQueryConfig(a), this.diaUrl = i, this.dialogVisible = !0, this.updateIDom = !0, setTimeout(function () {
            t.iLoading = !1, t.showIDom = !0;
          }, 2e3);
        },
