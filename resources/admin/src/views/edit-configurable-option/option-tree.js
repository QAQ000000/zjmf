        add_group: function (e) {
          this.$valIsNull(this.group_list[e].id) && (this.$set(this.group_list[e], "sub_son", []), this.$set(this.group_list[e], "option_name", this.group_list[e].option_name), this.$set(this.group_list[e], "id", 2 * new Date().getTime() + "addNull"));
          var t = {
            option_name: "",
            id: new Date().getTime() + "addNull",
            disabled: !0
          };
          this.domUpdate = !1, this.group_list[e].sub_son.push(t), this.group_list[e].addShow = !1, this.domUpdate = !0;
        },
        async del_list(level, subId) {
          if (subId.toString().indexOf("addNull") != -1) {
            this.group_list[level].sub_son.map((item, index) => {
              if (item.id == subId) this.group_list[level].sub_son.splice(index, 1);
            });
            return;
          }

          this.$confirm("此操作将删除该级内容及其下级数据, 是否继续?", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(async () => {
            const { data } = await Object(l["n"])({ sub_id: subId });
            this.domUpdate = false;
            this.group_list[level].addShow = true;
            this.domUpdate = true;
            if (data.status === 200) this.editConfigPage();
            else this.$message.error(data.msg);
          });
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
        async inputBlur(level, name, optionId, itemId, parentSubId) {
          this.getFocus = false;
          const payload = level == 0 ? {
            gid: Number(this.groupId),
            option_name: this.optionFormData.option_name,
            option_type: this.optionFormData.option_type,
            linkage_pid: 0,
            is_discount: 0,
            unit: this.optionFormData.unit,
            option_id: -1 == this.group_list[level].id.toString().indexOf("addNull") ? this.group_list[level].id : 0,
            notes: this.optionFormData.notes,
            senior: this.optionFormData.senior,
            option_sub_name: name,
            sub_linkage_pid: 0,
            hidden: 0,
            sub_option_id: this.updateSubId ? this.updateSubId : 0
          } : {
            gid: Number(this.groupId),
            option_name: this.group_list[level].option_name,
            option_type: this.optionFormData.option_type,
            linkage_pid: this.group_list[level - 1].id,
            is_discount: 0,
            unit: this.optionFormData.unit,
            senior: this.optionFormData.senior,
            option_id: -1 == optionId.toString().indexOf("addNull") ? optionId : 0,
            notes: this.optionFormData.notes,
            option_sub_name: name,
            sub_linkage_pid: parentSubId,
            hidden: 0,
            sub_option_id: this.updateSubId ? this.updateSubId : 0
          };
          const { data } = await Object(l["q"])(payload);
          if (data.status != 200) {
            this.$message.error(data.msg);
            return;
          }

          this.domUpdate = false;
          if (!this.$route.query.optionId) {
            this.optionId = data.option_id;
            this.$router.push({
              path: "/edit-configurable-option1",
              query: { groupId: this.groupId, optionId: data.option_id, pid: this.pid }
            }).catch(() => {});
          }
          if (!this.$valIsNull(this.group_list[level]) && this.group_list[level].sub_pid == parentSubId) {
            this.group_list[level].sub_son.map(item => {
              if (item.id != itemId) return;
              this.$set(item, "option_name", name);
              this.$set(item, "disabled", false);
              if (typeof itemId !== "number") {
                this.$set(item, "id", data.sub_option_id);
                this.$set(this.group_list[level], "id", data.option_id);
              }
            });
          }
          this.domUpdate = true;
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
