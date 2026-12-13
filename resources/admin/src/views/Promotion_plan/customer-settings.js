        editRow02: async function (row) {
          this.isLadderEdit = true;
          this.isAdd = false;
          this.ladderVis = true;
          const {data} = await (0, i.d)(row.id);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.ladderFormData = data.data.ladder;
        },
        deleteRow02: function (e) {
          var t = this;
          this.$confirm(this.$lang.ladder_will_delete, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(i["b"])(e.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.ladder_delete), t.getLadder());
            });
          }).catch(function () {});
        },
        submitUseraffi: function () {
          this.$refs.tab1elForm.validate(async valid => {
            if (!valid) return;
            this.btnLoading = true;
            const {data} = await (0, l.j)(this.dataFormData);
            this.btnLoading = false;
            if (data.status !== 200) {
              this.$message.error(data.msg);
              return;
            }
            this.$message.success(data.msg);
            this.getData();
          });
        },
        editMoney: function () {
          this.$refs.tab1elForm2.validate(async valid => {
            if (!valid) return;
            const {data} = await (0, l.i)(this.dataUserFormData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
              return;
            }
            this.$message.success(data.msg);
            this.getData();
          });
        },
