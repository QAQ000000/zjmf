        rowDrag() {
          const body = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(() => {
            l["a"].create(body, {
              animation: 500,
              handle: ".el-icon-rank",
              onStart: () => { this.clearBatchSelection(); },
              onMove: () => !this.batchBusy,
              onEnd: async ({ oldIndex, newIndex }) => {
                const rows = [];
                (this.tableData || []).forEach(firstGroup => {
                  rows.push(firstGroup);
                  (firstGroup.children || []).forEach(group => {
                    rows.push(group);
                    (group.children || []).forEach(product => rows.push(product));
                  });
                });
                if (newIndex === oldIndex) return false;

                const row = rows[oldIndex];
                const movingDown = newIndex > oldIndex;
                if (!movingDown && !(newIndex < oldIndex)) return;

                const rejectDrag = () => {
                  this.$message.warning(this.$lang.please_drag_correct_group);
                  this.getData();
                  return false;
                };
                if (!movingDown && newIndex === 0) {
                  if (!row.groups) return rejectDrag();
                  this.firstGroupSortApi(row.id, 0);
                  return;
                }

                const previous = rows[movingDown ? newIndex : newIndex - 1];
                const parentGroupId = () => {
                  let id = 0;
                  (this.tableData || []).forEach(firstGroup => {
                    (firstGroup.groups || []).forEach(group => {
                      if (previous.gid === group.id) id = group.gid;
                    });
                  });
                  return id;
                };
                if (row.groups) {
                  const previousId = previous.groups ? previous.id : previous.products ? previous.gid : parentGroupId();
                  if (movingDown && !previous.groups && row.id === previousId) {
                    this.getData();
                    return false;
                  }
                  this.firstGroupSortApi(row.id, previousId);
                } else if (row.products) {
                  if (previous.groups) {
                    this.proGroupSortApi(row.id, row.gid, 0, previous.id);
                  } else if (previous.products) {
                    this.proGroupSortApi(row.id, row.gid, previous.id, previous.gid);
                  } else {
                    if (movingDown && row.id === previous.gid) {
                      this.getData();
                      return false;
                    }
                    this.proGroupSortApi(row.id, row.gid, previous.gid, parentGroupId());
                  }
                } else {
                  if (previous.groups) return rejectDrag();
                  if (previous.products) {
                    this.proSortApi(row.id, row.gid, 0, previous.id);
                  } else {
                    this.proSortApi(row.id, row.gid, previous.id, previous.gid);
                  }
                }
              }
            });
          }, 500);
        },
        async proSortApi(pid, gid, pre_pid, current_gid) {
          const { data } = await Object(c["F"])({ pid, gid, pre_pid, current_gid });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
            this.getData(gid);
          }
        },
        async proGroupSortApi(pid, gid, pre_pid, current_gid) {
          const { data } = await Object(c["E"])({ pid, gid, pre_pid, current_gid });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
            this.getData();
          }
        },
        async firstGroupSortApi(gid, pre_gid) {
          const { data } = await Object(c["D"])({ gid, pre_gid });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
            this.getData();
          }
        },
